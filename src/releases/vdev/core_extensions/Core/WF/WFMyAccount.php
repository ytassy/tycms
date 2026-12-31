<?php

namespace YTassy\Tycms\CoreExts\Core\WF;

use YTassy\Tycms\CoreExts\Core\Helper\TraitAllHelpers;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\EventAudience;
use YTassy\Tycms\CoreExts\Core\Security\LocalPasswordPolicy;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\WF\BaseWF;

class WFMyAccount extends BaseWF
{
    use TraitAllHelpers;
    use TraitWF;

    public function requireAccount(bool $lock = false): object
    {
        // Aucun ID provenant du client : toutes les opérations visent le propriétaire de la session.
        $id = $this->session->getUserId();
        $user = $id === null ? null : $this->coreMyAccountHelper->getAccount($id, $lock);

        // Un compte de service n'ouvre pas de session interactive : le refuser
        // ici couvre aussi la liaison SSO explicite et les intégrations OAuth.
        if ($user !== null && ($user->type ?? 'user') === 'service') {
            $user = null;
        }

        if ($user === null || (bool) $user->blocked) {
            ExceptionResponse::throwWarning('Connectez-vous pour accéder à votre compte.');
        }

        return $user;
    }

    public function read(): array
    {
        $user = $this->requireAccount();
        $links = $this->coreMyAccountHelper->getLinks((int) $user->id);
        $providers = $this->coreSsoProviderHelper->getLoginProviders($this->coreSpaceHelper->getCurrentSpace());

        // Projeter explicitement les seuls champs publics, jamais le modèle ou ses secrets.
        return [
            'first_name' => $user->first_name, 'last_name' => $user->last_name,
            'email' => $user->email, 'timezone' => $user->timezone,
            'email_verified' => (bool) ($user->email_verified ?? true),
            'email_change_pending' => $this->wfEmailChange->pending((int) $user->id),
            'reauth' => $this->wfMfa->reauthStatus((int) $user->id),
            'has_local_password' => self::hasLocalPassword($user, $links),
            'password_change_allowed' => $this->passwordChangeAllowed($user, $links),
            'sso_links' => array_map(static fn ($link) => [
                'id' => (int) $link->id, 'provider_id' => (int) $link->provider_id, 'name' => $link->name,
            ], $links),
            'sso_providers' => array_map(static fn ($provider) => [
                'id' => $provider->id, 'name' => $provider->name,
            ], $providers),
            'integrations' => $this->wfOAuthIntegration->listForUser(),
        ];
    }

    public function save(mixed $data): array
    {
        $user = $this->requireAccount(true);
        $allowed = ['first_name', 'last_name', 'email', 'timezone'];
        if (!is_object($data) || array_diff(array_keys((array) $data), $allowed) !== []) {
            ExceptionResponse::throwWarning('Les informations du compte sont invalides.');
        }

        $before = [
            'first_name' => (string) $user->first_name,
            'last_name' => (string) $user->last_name,
            'email' => (string) $user->email,
            'timezone' => (string) $user->timezone,
        ];

        // Les réglages du composant sont seulement visuels ; les champs personnels restent accessibles.
        foreach ($allowed as $field) {
            if (property_exists($data, $field)) {
                if (!is_string($data->{$field})) {
                    ExceptionResponse::throwWarning('Les informations du compte sont invalides.');
                }
                $user->{$field} = trim($data->{$field});
            }
        }
        $user->email = mb_strtolower($user->email);
        if ((property_exists($data, 'first_name') && $user->first_name === '') || mb_strlen($user->first_name) > 100
            || (property_exists($data, 'last_name') && $user->last_name === '') || mb_strlen($user->last_name) > 100
            || strlen($user->email) > 100 || filter_var($user->email, FILTER_VALIDATE_EMAIL) === false
            || !in_array($user->timezone, timezone_identifiers_list(), true)) {
            ExceptionResponse::throwWarning('Les informations du compte sont invalides.');
        }
        if ($this->coreUserAdminHelper->emailExists($user->email, (int) $user->id)) {
            ExceptionResponse::throwWarning('Cette adresse e-mail est déjà utilisée.');
        }

        // L'adresse ne change qu'après confirmation ; la preuve récente est
        // exigée avant même l'envoi du lien.
        $emailChanged = $user->email !== $before['email'];
        if ($emailChanged) {
            $this->wfMfa->requireRecentReauth((int) $user->id);
            $this->wfEmailChange->request((int) $user->id, (string) $user->email);
            $user->email = $before['email'];
        }

        $this->coreMyAccountHelper->updateProfile(
            (int) $user->id, $user->first_name, $user->last_name, $user->email, $user->timezone,
        );

        $fields = [];
        foreach ($allowed as $field) {
            if ((string) $user->{$field} !== $before[$field]) {
                $fields[] = $field;
            }
        }
        if ($emailChanged) {
            $fields[] = 'email_pending';
        }

        if ($fields !== []) {
            $this->coreEventEmitter->emit(
                type: 'core.account.updated',
                spaceId: (int) $user->space_id,
                data: [
                    'user' => ['id' => (int) $user->id, 'name' => $this->displayName($user)],
                    'fields' => $fields,
                ],
                audience: null,
                actorId: (int) $user->id,
                subjectType: 'user',
                subjectId: (int) $user->id,
            );
        }

        return $this->read();
    }

    public function changePassword(string $current, string $password, string $confirmation): array
    {
        $user = $this->requireAccount(true);
        $links = $this->coreMyAccountHelper->getLinks((int) $user->id);
        if (!$this->passwordChangeAllowed($user, $links)) {
            ExceptionResponse::throwWarning('Le mot de passe local est désactivé par votre espace principal.');
        }
        if ($current === '' || strlen($current) > 4096 || !password_verify($current, $user->password)) {
            ExceptionResponse::throwWarning('Le mot de passe actuel est incorrect.');
        }
        if ($password !== $confirmation || !LocalPasswordPolicy::acceptsNewPassword($password)) {
            ExceptionResponse::throwWarning(LocalPasswordPolicy::MESSAGE . ' Les deux saisies doivent être identiques.');
        }
        if (in_array('mfa', $this->wfMfa->reauthStatus((int) $user->id)['methods'], true)) {
            $this->wfMfa->requireRecentReauth((int) $user->id);
        }

        $url = $this->coreUserHelper->getLoginUrl();
        $this->coreUserHelper->updatePassword((int) $user->id, $password);
        $this->sessionManager->deleteUserSessions((int) $user->id);

        $this->coreEventEmitter->emit(
            type: 'core.user.password.updated',
            spaceId: (int) $user->space_id,
            data: ['user' => ['id' => (int) $user->id, 'name' => $this->displayName($user)]],
            audience: EventAudience::users([(int) $user->id]),
            actorId: (int) $user->id,
            subjectType: 'user',
            subjectId: (int) $user->id,
        );

        return ['url' => $url];
    }

    public function unlink(int $linkId): array
    {
        $user = $this->requireAccount(true);
        $this->wfMfa->requireRecentReauth((int) $user->id);
        $links = $this->coreMyAccountHelper->getLinks((int) $user->id);
        $owned = array_filter($links, static fn ($link) => (int) $link->id === $linkId);
        if ($owned === []) ExceptionResponse::throwWarning('Connexion SSO introuvable.');

        // Ne compter que les moyens encore utilisables dans l'espace courant.
        $providers = $this->coreSsoProviderHelper->getLoginProviders($this->coreSpaceHelper->getCurrentSpace());
        $available = array_map(static fn ($provider) => $provider->id, $providers);
        $remaining = array_filter($links, static fn ($link) => (int) $link->id !== $linkId
            && in_array((int) $link->provider_id, $available, true));
        if (!self::hasLocalPassword($user, $links) && $remaining === []) {
            ExceptionResponse::throwWarning('Conservez un moyen de connexion : ajoutez un autre lien SSO ou définissez un mot de passe local.');
        }

        $this->coreUserAdminHelper->removeSsoLink((int) $user->id, $linkId);

        $this->coreEventEmitter->emit(
            type: 'core.user.sso.unlinked',
            spaceId: (int) $user->space_id,
            data: ['user' => ['id' => (int) $user->id, 'name' => $this->displayName($user)]],
            audience: EventAudience::users([(int) $user->id]),
            actorId: (int) $user->id,
            subjectType: 'user',
            subjectId: (int) $user->id,
        );

        return $this->read();
    }

    /** Appelé après vérification OIDC, dans la transaction du retour SSO. */
    public function linkIdentity(int $expectedUserId, int $providerId, string $subject, array $data): void
    {
        $user = $this->requireAccount(true);
        if ((int) $user->id !== $expectedUserId) ExceptionResponse::throwWarning('La session utilisateur a changé.');

        // Recontrôler le fournisseur après l'échange réseau OIDC, avant toute écriture.
        $this->coreSpaceHelper->load();
        $provider = $this->coreSsoProviderHelper->getLoginProvider($this->coreSpaceHelper->getCurrentSpace(), $providerId);
        if ($provider === null || $subject === '' || strlen($subject) > 255) {
            ExceptionResponse::throwWarning('Connexion SSO indisponible.');
        }

        $identity = $this->coreMyAccountHelper->findIdentity($providerId, $subject);
        if ($identity !== null) {
            if ((int) $identity->user_id !== $expectedUserId) {
                ExceptionResponse::throwWarning('Ce compte SSO est déjà associé à un autre utilisateur.');
            }
            return;
        }

        // Une liaison explicite préserve le mot de passe existant, contrairement au rattachement automatique.
        $this->coreMyAccountHelper->markLocalPassword($expectedUserId,
            self::hasLocalPassword($user, $this->coreMyAccountHelper->getLinks($expectedUserId)));
        $this->coreMyAccountHelper->addIdentity($expectedUserId, $providerId, $subject,
            $this->coreCryptHelper->encrypt(json_encode($data, JSON_THROW_ON_ERROR), 'link:v1'));

        $this->coreEventEmitter->emit(
            type: 'core.user.sso.linked',
            spaceId: (int) $user->space_id,
            data: [
                'user' => ['id' => $expectedUserId, 'name' => $this->displayName($user)],
                'provider' => ['id' => $providerId, 'name' => (string) $provider->name],
            ],
            audience: EventAudience::users([$expectedUserId]),
            actorId: $expectedUserId,
            subjectType: 'user',
            subjectId: $expectedUserId,
        );
    }

    public static function hasLocalPassword(object $user, array $links): bool
    {
        // Un marqueur ne rend pas utilisable un hash absent ou invalide.
        if (!is_string($user->password ?? null) || password_get_info($user->password)['algo'] === null) {
            return false;
        }

        $params = is_string($user->params) ? json_decode($user->params, true) : (array) $user->params;

        // Sans marqueur, un ancien compte lié au SSO est traité prudemment comme SSO seul.
        return isset($params['local_password_enabled'])
            ? in_array($params['local_password_enabled'], [true, 1], true) : $links === [];
    }

    private function passwordChangeAllowed(object $user, array $links): bool
    {
        if ($links === []) return true;
        $owner = $this->coreSpaceHelper->getSpace((int) $user->space_id);

        return in_array(((array) ($owner->params ?? []))['sso_allow_reset_local_password'] ?? false, [true, 1], true);
    }

    /** Libellé court d'un compte pour les événements métier. */
    private function displayName(object $user): string
    {
        $name = trim(((string) ($user->first_name ?? '')) . ' ' . ((string) ($user->last_name ?? '')));

        return $name !== '' ? $name : sprintf('Compte %d', (int) $user->id);
    }
}
