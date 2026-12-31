<?php

namespace YTassy\Tycms\CoreExts\Core\WF;

use YTassy\Tycms\Logging\LogEventException;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\EventActorType;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\EventAudience;
use YTassy\Tycms\CoreExts\Core\Helper\TraitAllHelpers;
use YTassy\Tycms\CoreExts\Core\Helper\AccountReturnPath;
use YTassy\Tycms\CoreExts\Core\Helper\Mail\UserWelcomeMailHelper;
use YTassy\Tycms\CoreExts\Core\Mail\SendWelcomeMailJobHandler;
use YTassy\Tycms\CoreExts\Core\Models\SsoProvider;
use YTassy\Tycms\CoreExts\Core\Models\Space;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\Permissions;
use YTassy\Tycms\CoreExts\Core\Sso\GoogleOidc;
use YTassy\Tycms\CoreExts\Core\Sso\GenericOAuth;
use YTassy\Tycms\CoreExts\Core\Sso\SsoAutoLinkPolicy;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\WF\BaseWF;

final class WFSso extends BaseWF
{
    use TraitAllHelpers;
    use TraitUserEnrollment;
    use TraitWF;

    private const SESSION_KEY = 'sso_login_flows';
    private const FLOW_LIFETIME = 600;

    private ?string $newRegistrationEmail = null;
    private ?string $linkReturnPath = null;
    private bool $mfaPending = false;
    private bool $emailVerificationPending = false;
    private ?string $outcomeUrl = null;

    public function startLogin(int $providerId, string $authorization, bool $acceptedTerms): string
    {
        $space = $this->coreSpaceHelper->getCurrentSpace();
        $this->wfAuthentication->authorize($authorization, 'sso', $acceptedTerms, $space);
        $provider = $this->coreSsoProviderHelper->getLoginProvider($space, $providerId);
        if ($provider === null || $this->session->getUserId() !== null) {
            throw new LogEventException('SSO_PROVIDER_UNAVAILABLE', 'Fournisseur de connexion indisponible.', 'sso');
        }
        $state = bin2hex(random_bytes(32));
        $nonce = bin2hex(random_bytes(32));
        $verifier = rtrim(strtr(base64_encode(random_bytes(64)), '+/', '-_'), '=');
        $client = $this->client($provider);
        $url = $client->authorizationUrl($state, $nonce, $verifier);

        $flows = $this->currentFlows();
        if (count($flows) >= 5) array_shift($flows);
        $flows[$state] = [
            'provider_id' => $providerId,
            'space_id' => $space->id,
            'authorization' => $authorization,
            'accepted_terms' => $acceptedTerms,
            'nonce' => $nonce,
            'verifier' => $verifier,
            'created' => time(),
        ];
        $this->session->set(self::SESSION_KEY, $flows);
        return $url;
    }

    public function startLink(int $providerId, string $returnPath): string
    {
        $user = $this->wfMyAccount->requireAccount();
        $this->wfMfa->requireRecentReauth((int) $user->id);
        $space = $this->coreSpaceHelper->getCurrentSpace();
        $returnPath = AccountReturnPath::validate($returnPath);
        $provider = $this->coreSsoProviderHelper->getLoginProvider($space, $providerId);
        if ($provider === null) throw new LogEventException('SSO_PROVIDER_UNAVAILABLE', 'Fournisseur SSO indisponible.', 'sso');

        // Le flux explicite est lié à l'utilisateur et ne pourra jamais ouvrir une autre session.
        $state = bin2hex(random_bytes(32));
        $nonce = bin2hex(random_bytes(32));
        $verifier = rtrim(strtr(base64_encode(random_bytes(64)), '+/', '-_'), '=');
        $url = $this->client($provider)->authorizationUrl($state, $nonce, $verifier);
        $flows = $this->currentFlows();
        if (count($flows) >= 5) array_shift($flows);
        $flows[$state] = [
            'purpose' => 'link', 'user_id' => (int) $user->id, 'space_id' => $space->id,
            'provider_id' => $providerId, 'return_path' => $returnPath,
            'nonce' => $nonce, 'verifier' => $verifier, 'created' => time(),
        ];
        $this->session->set(self::SESSION_KEY, $flows);
        return $url;
    }

    /** Aller-retour OIDC de réauthentification, lié à une identité déjà associée. */
    public function startReauth(int $providerId, string $returnPath): string
    {
        $user = $this->wfMyAccount->requireAccount();
        $space = $this->coreSpaceHelper->getCurrentSpace();
        $returnPath = AccountReturnPath::validate($returnPath);
        $provider = $this->coreSsoProviderHelper->getLoginProvider($space, $providerId);
        if ($provider === null) {
            throw new LogEventException('SSO_PROVIDER_UNAVAILABLE', 'Fournisseur SSO indisponible.', 'sso');
        }

        $linked = array_filter(
            $this->coreMyAccountHelper->getLinks((int) $user->id),
            static fn (object $link): bool => (int) $link->provider_id === $providerId,
        );
        if ($linked === []) {
            throw new LogEventException('SSO_NOT_LINKED', 'Cette identité n’est pas associée au compte.', 'sso');
        }

        $state = bin2hex(random_bytes(32));
        $nonce = bin2hex(random_bytes(32));
        $verifier = rtrim(strtr(base64_encode(random_bytes(64)), '+/', '-_'), '=');
        $url = $this->client($provider)->authorizationUrl($state, $nonce, $verifier, 'login');

        $flows = $this->currentFlows();
        if (count($flows) >= 5) array_shift($flows);
        $flows[$state] = [
            'purpose' => 'reauth',
            'user_id' => (int) $user->id,
            'space_id' => (int) $space->id,
            'provider_id' => $providerId,
            'return_path' => $returnPath,
            'nonce' => $nonce,
            'verifier' => $verifier,
            'created' => time(),
        ];
        $this->session->set(self::SESSION_KEY, $flows);

        return $url;
    }

    public function getLinkReturnPath(): ?string { return $this->linkReturnPath; }

    public function mfaPending(): bool { return $this->mfaPending; }

    public function emailVerificationPending(): bool { return $this->emailVerificationPending; }

    public function outcomeUrl(): ?string { return $this->outcomeUrl; }

    public function finishLogin(Request $request): int
    {
        $this->newRegistrationEmail = null;
        $this->linkReturnPath = null;
        $state = $request->query('state');
        $flows = $this->currentFlows();
        $flow = is_string($state) ? ($flows[$state] ?? null) : null;
        if (!is_array($flow)) {
            throw new LogEventException('SSO_STATE_EXPIRED', 'État de connexion SSO absent ou expiré.', 'sso');
        }
        unset($flows[$state]);
        $this->session->set(self::SESSION_KEY, $flows);

        $this->logger->setContext(['space_id' => $flow['space_id'] ?? null, 'provider_id' => $flow['provider_id'] ?? null]);

        $linking = ($flow['purpose'] ?? null) === 'link';
        $reauth = ($flow['purpose'] ?? null) === 'reauth';
        if ($linking || $reauth) {
            if ($this->session->getUserId() !== ($flow['user_id'] ?? null)
                || !is_int($flow['user_id'] ?? null)
                || $this->coreSpaceHelper->getCurrentSpace()->id !== ($flow['space_id'] ?? null)) {
                throw new LogEventException('SSO_SESSION_CHANGED', 'La session utilisateur ou l’espace a changé.', 'sso');
            }
            $this->wfMyAccount->requireAccount();
        } elseif ($this->session->getUserId() !== null) {
            throw new LogEventException('SSO_SESSION_EXISTS', 'Une session utilisateur existe déjà.', 'sso');
        }

        if ($request->query('error') !== null || !is_int($flow['space_id'] ?? null)
            || !is_int($flow['provider_id'] ?? null)
            || !is_string($flow['nonce'] ?? null)
            || !is_string($flow['verifier'] ?? null)) {
            throw new LogEventException('SSO_REFUSED', 'Connexion OIDC refusée ou invalide.', 'sso');
        }
        $code = $request->query('code');
        if (!is_string($code) || $code === '') {
            throw new LogEventException('SSO_CODE_MISSING', 'Code de connexion OIDC absent.', 'sso');
        }
        $space = $this->coreSpaceHelper->getSpace($flow['space_id']);
        if ($space === null) throw new LogEventException('SSO_SPACE_UNAVAILABLE', 'Espace SSO introuvable.', 'sso');
        $allowRegistration = false;
        if (!$linking && !$reauth) {
            if (!is_string($flow['authorization'] ?? null) || !is_bool($flow['accepted_terms'] ?? null)) {
                throw new LogEventException('SSO_FORM_MISSING', 'Autorisation du formulaire SSO absente.', 'sso');
            }

            // La configuration et les CGU sont recontrôlées après le retour du fournisseur.
            $scope = $this->wfAuthentication->authorize($flow['authorization'], 'sso', $flow['accepted_terms'], $space);
            $allowRegistration = $scope->kind === 'register';
        }
        $provider = $this->coreSsoProviderHelper->getLoginProvider($space, $flow['provider_id']);
        if ($provider === null) throw new LogEventException('SSO_PROVIDER_DISABLED', 'Fournisseur SSO désactivé.', 'sso');

        $claims = $this->client($provider)->identityFromCode($code, $flow['verifier'], $flow['nonce']);
        $mapping = json_decode($provider->mapping, true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($mapping)) throw new LogEventException('SSO_MAPPING_INVALID', 'Mapping SSO invalide.', 'sso');
        $data = ['claims' => $claims];
        $subject = self::mapped($data, $mapping['subject'] ?? null);
        if (!is_string($subject) || $subject === '' || strlen($subject) > 255) {
            throw new LogEventException('SSO_SUBJECT_INVALID', 'Identifiant SSO externe invalide.', 'sso');
        }

        // Cette route est sans transaction automatique : l'état doit rester consommé même si le fournisseur échoue.
        $this->db->execute('START TRANSACTION');
        try {
            if ($linking) {
                $userId = $flow['user_id'];
                $this->wfMyAccount->linkIdentity($userId, $provider->id, $subject, $data);
            } elseif ($reauth) {
                $link = $this->db->selectOneOrNull(
                    'SELECT id FROM sso_links WHERE user_id = % AND provider_id = % AND external_subject = % FOR UPDATE',
                    [(int) $flow['user_id'], (int) $provider->id, $subject],
                );
                if ($link === null) {
                    throw new LogEventException('SSO_REAUTH_MISMATCH', 'L’identité SSO ne correspond pas au compte.', 'sso');
                }
                $userId = (int) $flow['user_id'];
            } else {
                $userId = $this->resolveUser($provider, $space, $subject, $data, $mapping, $allowRegistration);
            }
            $this->db->execute('COMMIT');
        } catch (\Throwable $error) {
            $this->db->execute('ROLLBACK');
            throw $error;
        }

        if ($reauth) {
            $this->wfMfa->markReauth($userId);
            $this->linkReturnPath = AccountReturnPath::validate($flow['return_path']);
            $this->logger->setContext(['auth_method' => 'sso', 'reauth' => true]);

            return $userId;
        }

        if ($linking) {
            $this->linkReturnPath = AccountReturnPath::validate($flow['return_path']);
            return $userId;
        }

        $result = $this->wfMfa->completePrimaryLogin(
            $userId,
            'sso',
            $space,
            $this->coreAuthenticationHelper->destination(),
        );
        $this->mfaPending = (bool) $result['mfa'];
        $this->emailVerificationPending = (bool) ($result['email_verification'] ?? false);
        $this->outcomeUrl = (string) $result['url'];

        // Seule une première création reçoit le bienvenue SSO, jamais une simple
        // adhésion. L'envoi passe par la file, après le commit.
        if ($this->consumeNewRegistration()) {
            $this->coreJobQueue->enqueue(
                SendWelcomeMailJobHandler::create(
                    UserWelcomeMailHelper::TEMPLATE_SSO,
                    $userId,
                    (int) $space->id,
                    $this->corePublicLocaleHelper->locale(),
                ),
            );
        }

        return $userId;
    }

    /** Indique si une inscription SSO vient d’être créée, puis remet le marqueur à zéro. */
    private function consumeNewRegistration(): bool
    {
        $newRegistration = $this->newRegistrationEmail !== null;
        $this->newRegistrationEmail = null;

        return $newRegistration;
    }

    /** @param array<string,mixed> $data @param array<string,mixed> $mapping */
    private function resolveUser(SsoProvider $provider, Space $space, string $subject, array $data, array $mapping, bool $allowRegistration = false): int
    {
        $link = $this->db->selectOneOrNull(
            'SELECT * FROM sso_links WHERE provider_id = % AND external_subject = % FOR UPDATE',
            [(int) $provider->id, $subject]
        );
        $encryptedData = $this->coreCryptHelper->encrypt(json_encode($data, JSON_THROW_ON_ERROR), 'link:v1');
        $emailVerified = self::mapped($data, $mapping['email_verified'] ?? null);
        if ($link !== null) {
            $user = $this->coreUserRegistrationHelper->getUserForUpdate((int) $link->user_id);
            $this->ensureEligible($user, $space, $allowRegistration);
            $this->db->execute(
                'UPDATE sso_links SET `data` = %, `data_key_version` = 1, `last_used` = current_timestamp() WHERE id = %',
                [$encryptedData, (int) $link->id]
            );
            if ($emailVerified === true) {
                $this->coreMfaHelper->setEmailVerified((int) $user->id, true);
            }

            return (int) $user->id;
        }

        // Un rattachement automatique à un compte existant est un événement
        // distinct de la création d'un compte : la première inscription est
        // déjà couverte par `core.user.created`.
        $autoLinked = false;

        $email = self::mapped($data, $mapping['email'] ?? null);
        if (!is_string($email) || strlen($email) > 100
            || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new LogEventException('SSO_EMAIL_INVALID', 'Adresse e-mail SSO absente ou invalide.', 'sso');
        }
        $user = $this->coreUserRegistrationHelper->getUserByEmailForUpdate($email);

        // Un compte de service ne participe jamais au SSO : ni rattachement
        // automatique par l'adresse, ni création d'un lien d'identité.
        if ($user !== null && ($user->type ?? 'user') === 'service') {
            throw new LogEventException('SSO_SERVICE_ACCOUNT', 'Ce compte ne peut pas utiliser le SSO.', 'sso');
        }

        $params = is_object($space->params) ? (array) $space->params : $space->params;
        $params = is_array($params) ? $params : [];
        $password = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
        if ($user !== null) {
            if ((int) $provider->auto_link_account !== 1
                || !SsoAutoLinkPolicy::allows($params['sso_auto_link_existing_account'] ?? 0, $emailVerified)) {
                throw new LogEventException('SSO_AUTO_LINK_DENIED', 'Ce compte doit être lié explicitement au fournisseur SSO.', 'sso');
            }

            // Un compte encore étranger à l'espace ne peut être rattaché par sa seule adresse
            // que si le fournisseur atteste l'avoir vérifiée, même avec le mode de liaison permissif.
            // L'option de validation par lien permet de rattacher puis d'exiger la preuve locale.
            $principalSpace = $this->coreSpaceHelper->getSpace((int) $user->space_id);
            $unverifiedAllowed = $principalSpace !== null
                && $this->wfEmailVerification->isRequiredForSpace($principalSpace);
            if (!$this->coreAclHelper->userHasGlobalPermission((int) $user->id, Permissions::MEMBER, $space)
                && $emailVerified !== true && !$unverifiedAllowed) {
                throw new LogEventException('SSO_EMAIL_UNVERIFIED', 'Adresse e-mail SSO non vérifiée pour rejoindre cet espace.', 'sso');
            }

            $this->ensureEligible($user, $space, $allowRegistration);
            $this->db->execute("UPDATE users SET password = %, reset_password_token = '', updated = current_timestamp() WHERE id = %",
                [$password, (int) $user->id]);
            $userId = (int) $user->id;
            $autoLinked = true;
            if ($emailVerified === true) {
                $this->coreMfaHelper->setEmailVerified($userId, true);
            }
        } else {
            // Une première inscription exige une adresse attestée, sauf si l'espace
            // principal active la validation par lien : la preuve est alors locale.
            if (!$allowRegistration || !$this->coreAuthenticationHelper->registrationEnabled($space)) {
                throw new LogEventException('SSO_REGISTRATION_DISABLED', 'Inscription SSO désactivée dans cet espace.', 'sso');
            }
            $principalSpace = $this->coreUserRegistrationHelper->getRegistrationTargetSpace($space);
            if ($emailVerified !== true && !$this->wfEmailVerification->isRequiredForSpace($principalSpace)) {
                throw new LogEventException('SSO_EMAIL_UNVERIFIED', 'Adresse e-mail SSO non vérifiée pour l’inscription.', 'sso');
            }
            $firstName = self::name(self::mapped($data, $mapping['first_name'] ?? null));
            $lastName = self::name(self::mapped($data, $mapping['last_name'] ?? null));
            $userId = $this->coreUserRegistrationHelper->createUser(
                $principalSpace, $firstName, $lastName, $email, $password
            );
            $this->enrollUserInSpace($userId, $space);

            // Le claim faux ou absent n'empêche pas la création, mais l'adresse
            // reste à valider si l'espace principal l'exige.
            if ($emailVerified !== true && $this->wfEmailVerification->isRequiredForSpace($principalSpace)) {
                $this->coreMfaHelper->setEmailVerified($userId, false);
            }

            $this->coreEventEmitter->emit(
                type: 'core.user.created',
                spaceId: (int) $principalSpace->id,
                data: [
                    'user' => [
                        'id' => $userId,
                        'name' => $this->displayNameFromParts($userId, $firstName, $lastName),
                    ],
                    'origin' => 'sso',
                    'space' => [
                        'id' => (int) $principalSpace->id,
                        'name' => (string) $principalSpace->title,
                    ],
                    'registered_space_id' => (int) $space->id,
                ],
                audience: EventAudience::globalPermission(Permissions::USERS_READ, (int) $principalSpace->id),
                actorId: null,
                actorType: EventActorType::ANONYMOUS,
                subjectType: 'user',
                subjectId: $userId,
            );

            $this->newRegistrationEmail = $email;
            $this->logger->setContext(['first_name' => $firstName]);
        }

        $this->coreMyAccountHelper->markLocalPassword($userId, false);

        $this->db->execute(<<<SQL
            INSERT INTO sso_links (user_id, provider_id, external_subject, `data`, data_key_version, last_used)
            VALUES (%, %, %, %, 1, current_timestamp())
            SQL, [$userId, (int) $provider->id, $subject, $encryptedData]);

        // Seul un rattachement à un compte existant produit cet événement ;
        // une première inscription est déjà couverte par `core.user.created`.
        if ($autoLinked) {
            $this->coreEventEmitter->emit(
                type: 'core.user.sso.linked',
                spaceId: (int) $user->space_id,
                data: [
                    'user' => ['id' => $userId, 'name' => $this->displayName($user)],
                    'provider' => [
                        'id' => (int) $provider->id,
                        'name' => (string) $provider->name,
                    ],
                ],
                audience: EventAudience::users([$userId]),
                actorId: null,
                actorType: EventActorType::ANONYMOUS,
                subjectType: 'user',
                subjectId: $userId,
            );
        }

        return $userId;
    }

    private function ensureEligible(?object $user, Space $space, bool $allowRegistration): void
    {
        $this->logger->setContext(['space_id' => (int) $space->id, 'user_id' => $user === null ? null : (int) $user->id,
            'first_name' => $user->first_name ?? null]);

        if ($user === null || (int) $user->blocked !== 0) {
            throw new LogEventException('SSO_ACCOUNT_BLOCKED', 'Compte non autorisé dans cet espace.', 'sso');
        }

        // Défense en profondeur : aucun lien SSO ne doit être créé ou réutilisé
        // pour un compte de service, quel que soit le chemin d'entrée.
        if (($user->type ?? 'user') === 'service') {
            throw new LogEventException('SSO_SERVICE_ACCOUNT', 'Ce compte ne peut pas utiliser le SSO.', 'sso');
        }

        if (!$this->coreAclHelper->userHasGlobalPermission((int) $user->id, Permissions::MEMBER, $space)) {
            if (!$allowRegistration || !$this->coreAuthenticationHelper->registrationEnabled($space)) {
                throw new LogEventException('SSO_MEMBER_REQUIRED', 'Compte non autorisé dans cet espace.', 'sso');
            }

            // Un lien SSO déjà connu est une preuve d'identité suffisante pour rejoindre un autre espace.
            $this->enrollUserInSpace((int) $user->id, $space);

            $this->coreEventEmitter->emit(
                type: 'core.user.space.joined',
                spaceId: (int) $space->id,
                data: [
                    'user' => ['id' => (int) $user->id, 'name' => $this->displayName($user)],
                    'space' => ['id' => (int) $space->id, 'name' => (string) $space->title],
                ],
                audience: EventAudience::globalPermission(Permissions::USERS_READ, (int) $space->id),
                actorId: null,
                actorType: EventActorType::ANONYMOUS,
                subjectType: 'user',
                subjectId: (int) $user->id,
            );
        }
    }

    /** @param array<string,mixed> $data */
    public static function mapped(array $data, mixed $path): mixed
    {
        if (!is_string($path) || preg_match('/^claims(?:\.[a-zA-Z_][a-zA-Z_0-9]*)+$/', $path) !== 1) {
            return null;
        }
        $value = $data;
        foreach (explode('.', $path) as $part) {
            if (!is_array($value) || !array_key_exists($part, $value)) return null;
            $value = $value[$part];
        }
        return $value;
    }

    private static function name(mixed $value): string
    {
        return is_string($value) ? mb_substr(trim($value), 0, 100) : '';
    }

    /** @return array<string,array<string,mixed>> */
    private function currentFlows(): array
    {
        $flows = $this->session->get(self::SESSION_KEY, []);
        if (!is_array($flows)) return [];
        return array_filter($flows, static fn ($flow) =>
            is_array($flow) && is_int($flow['created'] ?? null)
            && $flow['created'] >= time() - self::FLOW_LIFETIME);
    }

    private function client(SsoProvider $provider): GoogleOidc|GenericOAuth
    {
        $config = json_decode($provider->config, true, flags: JSON_THROW_ON_ERROR);
        return ($config['driver'] ?? null) === 'google'
            ? new GoogleOidc($provider, $this->coreCryptHelper, $this->request)
            : new GenericOAuth($provider, $this->coreCryptHelper, $this->request);
    }

    /** Libellé court d'un compte pour les événements métier. */
    private function displayName(object $user): string
    {
        return $this->displayNameFromParts(
            (int) $user->id,
            (string) ($user->first_name ?? ''),
            (string) ($user->last_name ?? ''),
        );
    }

    private function displayNameFromParts(int $userId, string $firstName, string $lastName): string
    {
        $name = trim($firstName . ' ' . $lastName);

        return $name !== '' ? $name : sprintf('Compte %d', $userId);
    }
}
