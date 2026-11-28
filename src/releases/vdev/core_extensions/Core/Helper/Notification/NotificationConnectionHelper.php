<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Helper\Notification;

use Throwable;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseHelper;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Notification\NotificationChannelField;
use YTassy\Tycms\CoreExts\Core\Notification\CoreNotificationChannels;
use YTassy\Tycms\CoreExts\Core\Notification\NotificationChannelDefinition;
use YTassy\Tycms\CoreExts\Core\Notification\Transport\DiscordChannel;
use YTassy\Tycms\CoreExts\Core\Notification\Transport\GenericWebhookChannel;
use YTassy\Tycms\CoreExts\Core\Notification\Transport\NotificationException;
use YTassy\Tycms\CoreExts\Core\Notification\Transport\SlackChannel;
use YTassy\Tycms\CoreExts\Core\Notification\Transport\WebhookTemplateRenderer;
use YTassy\Tycms\CoreExts\Core\Notification\Transport\WebhookUrlGuard;
use YTassy\Tycms\Response\ExceptionResponse;

/**
 * Connexions personnelles de notification.
 *
 * Une connexion porte le fournisseur, un libellé libre, une configuration non
 * secrète et un secret chiffré. Deux webhooks Discord d'un même compte sont
 * deux lignes distinctes, réglables séparément.
 *
 * Les canaux globaux fournis par Core (`ui`, `email`) ne passent pas par ce
 * helper : ils sont créés par la migration et ne se modifient ni ne se
 * suppriment depuis l'interface. Telegram, Slack, Discord, ntfy et le webhook
 * générique ont un formulaire Core spécialisé ; un canal d'extension décrit ses
 * champs dans sa définition et utilise le formulaire déclaratif.
 *
 * Le secret n'est jamais renvoyé par les lectures publiques. Il est chiffré
 * avec `CryptHelper` et un usage stable : changer `Configuration.secret` le
 * rend illisible, ce que le handler traduit par `secret_invalid`.
 */
final class NotificationConnectionHelper extends BaseHelper
{
    /** Usage stable de chiffrement ; ne jamais le changer sans migration. */
    public const SECRET_PURPOSE = 'notification:channel:v1';

    public const LABEL_MAX_LENGTH = 100;

    public const TELEGRAM_AUTH_SITE = 'site';
    public const TELEGRAM_AUTH_USER = 'user';

    /** Jeton de bot Telegram : `<bot_id>:<secret>`. */
    private const TOKEN_PATTERN = '/\A[0-9]{5,20}:[A-Za-z0-9_-]{20,100}\z/';

    /** Longueur maximale d'un webhook Slack ou Discord. */
    private const WEBHOOK_MAX_LENGTH = 512;

    /** Longueur maximale de l'URL d'un topic ntfy ou d'un endpoint webhook. */
    private const NTFY_URL_MAX_LENGTH = 1024;
    private const WEBHOOK_ENDPOINT_MAX_LENGTH = WebhookUrlGuard::MAX_URL_LENGTH;

    /** Longueur maximale de l'en-tête d'autorisation du webhook générique. */
    private const WEBHOOK_AUTHORIZATION_MAX_LENGTH = 512;

    /** Un jeton ntfy est un jeton ASCII imprimable. */
    private const NTFY_TOKEN_MAX_LENGTH = 512;
    private const NTFY_TOKEN_PATTERN = '/\A[\x21-\x7e]{1,512}\z/';

    /** Champs publics d'une connexion : le secret en est volontairement absent. */
    private const PUBLIC_COLUMNS = 'id, user_id, provider, label, config, enabled, verified_at,'
        . ' last_error_code, last_error_at, created_at, updated_at';

    /** Canaux globaux fournis par Core, dans l'ordre de leur identifiant. */
    public function globals(): array
    {
        return $this->db->select(
            'SELECT ' . self::PUBLIC_COLUMNS . ' FROM user_notification_channels'
            . ' WHERE user_id IS NULL ORDER BY id',
        );
    }

    /** Connexions personnelles d'un compte, hors canaux globaux. */
    public function listForUser(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }

        return $this->db->select(
            'SELECT ' . self::PUBLIC_COLUMNS . ' FROM user_notification_channels'
            . ' WHERE user_id = % ORDER BY provider, label, id',
            [$userId],
        );
    }

    /** Ligne de canal globale `email`, ou null si la migration n'a pas couru. */
    public function emailChannel(): ?object
    {
        return $this->db->selectOneOrNull(
            'SELECT * FROM user_notification_channels WHERE user_id IS NULL AND provider = % LIMIT 1',
            [CoreNotificationChannels::EMAIL],
        );
    }

    public function find(int $id): ?object
    {
        if ($id <= 0) {
            return null;
        }

        return $this->db->selectOneOrNull(
            'SELECT * FROM user_notification_channels WHERE id = % LIMIT 1',
            [$id],
        );
    }

    /** Une connexion précise d'un compte, jamais celle d'un autre. */
    public function findForUser(int $userId, int $id): ?object
    {
        if ($userId <= 0 || $id <= 0) {
            return null;
        }

        return $this->db->selectOneOrNull(
            'SELECT * FROM user_notification_channels WHERE id = % AND user_id = % LIMIT 1',
            [$id, $userId],
        );
    }

    /**
     * Crée une connexion personnelle et retourne son identifiant.
     *
     * @throws \YTassy\Tycms\Response\ExceptionResponse
     */
    public function create(int $userId, object $data): int
    {
        $provider = (string) ($data->provider ?? '');
        $definition = $this->usableDefinition($userId, $provider);

        [$label, $config, $secret, $enabled] = $this->normalise($userId, $definition, $data, null);

        $this->db->execute(
            'INSERT INTO user_notification_channels
                (user_id, provider, label, config, secret, enabled)
             VALUES (%, %, %, %, %, %)',
            [$userId, $provider, $label, $config, $secret, $enabled],
        );

        return (int) $this->db->getLastInsertId();
    }

    /**
     * Met à jour une connexion du compte. Le fournisseur reste inchangé.
     *
     * @throws \YTassy\Tycms\Response\ExceptionResponse
     */
    public function update(int $userId, int $connectionId, object $data): void
    {
        $existing = $this->findForUser($userId, $connectionId);

        if ($existing === null) {
            ExceptionResponse::throwWarning('Cette connexion de notification est introuvable.');
        }

        $definition = $this->usableDefinition($userId, (string) $existing->provider);

        [$label, $config, $secret, $enabled] = $this->normalise($userId, $definition, $data, $existing);

        $this->db->execute(
            'UPDATE user_notification_channels
                SET label = %, config = %, secret = %, enabled = %, updated_at = now()
              WHERE id = % AND user_id = %',
            [$label, $config, $secret, $enabled, $connectionId, $userId],
        );
    }

    /** Supprime une connexion personnelle ; ses préférences suivent par cascade. */
    public function delete(int $userId, int $connectionId): bool
    {
        if ($userId <= 0 || $connectionId <= 0) {
            return false;
        }

        return $this->db->execute(
            'DELETE FROM user_notification_channels WHERE id = % AND user_id = %',
            [$connectionId, $userId],
        ) > 0;
    }

    /**
     * Configuration non secrète d'une connexion.
     *
     * @return array<string, mixed>
     */
    public function config(object $row): array
    {
        $decoded = json_decode((string) ($row->config ?? '{}'), true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Déchiffre la valeur brute du secret d'une connexion.
     *
     * @throws \RuntimeException Secret absent ou illisible.
     */
    public function decryptSecret(object $row): string
    {
        $encrypted = (string) ($row->secret ?? '');

        if ($encrypted === '') {
            return '';
        }

        return $this->coreCryptHelper->decrypt($encrypted, self::SECRET_PURPOSE);
    }

    /**
     * Déchiffre le secret d'une connexion.
     *
     * Pour Telegram, Slack et Discord, le secret est scalaire. Pour ntfy, le
     * webhook générique et les canaux d'extension, c'est l'objet JSON d'une
     * map de valeurs.
     *
     * @return array<string, string>
     *
     * @throws \RuntimeException Secret illisible.
     */
    public function decryptSecrets(object $row): array
    {
        $decrypted = $this->decryptSecret($row);

        if ($decrypted === '') {
            return [];
        }

        $decoded = json_decode($decrypted, true);

        // Un ancien secret scalaire reste accepté sous la clé `secret` : la
        // colonne a d'abord porté l'URL seule des webhooks Slack et Discord.
        if (!is_array($decoded)) {
            return ['secret' => $decrypted];
        }

        $secrets = [];

        foreach ($decoded as $name => $value) {
            if (is_string($name) && is_string($value)) {
                $secrets[$name] = $value;
            }
        }

        return $secrets;
    }

    /** Marque une connexion comme ayant déjà reçu un envoi réussi. */
    public function markVerified(int $connectionId): void
    {
        if ($connectionId <= 0) {
            return;
        }

        $this->db->execute(
            'UPDATE user_notification_channels
                SET verified_at = now(), last_error_code = NULL, last_error_at = NULL, updated_at = now()
              WHERE id = % AND user_id IS NOT NULL',
            [$connectionId],
        );
    }

    /** Conserve le dernier code d'erreur stable, jamais le message distant. */
    public function markError(int $connectionId, string $code): void
    {
        if ($connectionId <= 0) {
            return;
        }

        $code = preg_match('/\A[a-z][a-z0-9_]{0,49}\z/', $code) === 1 ? $code : 'send_failed';

        $this->db->execute(
            'UPDATE user_notification_channels
                SET last_error_code = %, last_error_at = now(), updated_at = now()
              WHERE id = % AND user_id IS NOT NULL',
            [$code, $connectionId],
        );
    }

    /**
     * Déclaration du canal, contrôlée contre l'accès du compte à son Space
     * principal.
     *
     * @throws \YTassy\Tycms\Response\ExceptionResponse
     */
    private function usableDefinition(int $userId, string $provider): NotificationChannelDefinition
    {
        $definition = $this->coreNotificationChannelRegistry->get($provider);

        if ($definition === null) {
            ExceptionResponse::throwWarning('Ce canal de notification n’est pas disponible.');
        }

        // `ui` et `email` sont des canaux globaux : ils ne se créent pas comme
        // une connexion personnelle.
        if (in_array($provider, NotificationChannelDefinition::BUILT_IN_IDS, true)
            && !in_array($provider, CoreNotificationChannels::USER_PROVIDERS, true)) {
            ExceptionResponse::throwWarning('Ce type de connexion de notification n’est pas disponible.');
        }

        // Un canal d'extension sans classe d'envoi ne pourrait rien livrer.
        if (!in_array($provider, NotificationChannelDefinition::BUILT_IN_IDS, true)
            && $definition->senderClass === null) {
            ExceptionResponse::throwWarning('Ce canal de notification ne peut pas être configuré.');
        }

        if (!$this->coreNotificationChannelAccessHelper->isAllowedForUser($userId, $definition)) {
            // Même contrat que l'enregistrement d'une préférence : une
            // tentative sur un canal interdit laisse une trace stable, sans
            // aucun secret. Le compte reste borné à son Space principal.
            $this->logWarning(
                'Tentative de connexion sur un canal de notification interdit.',
                [
                    'user_id' => $userId,
                    'channel' => $provider,
                ],
                'NOTIFICATION_CHANNEL_FORBIDDEN',
                'notification',
            );

            ExceptionResponse::throwWarning('Vous n’avez pas accès à ce canal de notification.');
        }

        return $definition;
    }

    /**
     * Valide la saisie et prépare les colonnes à écrire.
     *
     * @return array{0:string, 1:array<string, mixed>|object, 2:string, 3:bool}
     *
     * @throws \YTassy\Tycms\Response\ExceptionResponse
     */
    private function normalise(
        int $userId,
        NotificationChannelDefinition $definition,
        object $data,
        ?object $existing,
    ): array {
        $provider = $definition->id;
        $existingConfig = $existing === null ? [] : $this->config($existing);
        $label = $existing === null
            ? trim((string) ($data->label ?? ''))
            : trim((string) ($data->label ?? $existing->label));

        if ($label === '') {
            $label = $definition->label;
        }

        if (mb_strlen($label) > self::LABEL_MAX_LENGTH || preg_match('/[\x00-\x1f\x7f]/', $label) === 1) {
            ExceptionResponse::throwWarning('Le nom de la connexion de notification est invalide.');
        }

        $duplicate = $this->db->selectOneOrNull(
            'SELECT id FROM user_notification_channels
              WHERE user_id = % AND provider = % AND label = %'
            . ($existing === null ? '' : ' AND id <> %')
            . ' LIMIT 1',
            $existing === null ? [$userId, $provider, $label] : [$userId, $provider, $label, (int) $existing->id],
        );

        if ($duplicate !== null) {
            ExceptionResponse::throwWarning('Une connexion de notification porte déjà ce nom.');
        }

        if ($provider === CoreNotificationChannels::TELEGRAM) {
            $config = $this->normaliseTelegram($data, $existingConfig);
            $secret = $this->telegramSecret($data, $existing, (string) $config['auth_mode']);
        } elseif (in_array($provider, [
            CoreNotificationChannels::SLACK,
            CoreNotificationChannels::DISCORD,
        ], true)) {
            // Une configuration vide reste un objet JSON (`{}`) et non un
            // tableau (`[]`) : la colonne décrit une map, comme pour Telegram.
            $config = new \stdClass();
            $secret = $this->chatWebhookSecret($provider, $data, $existing);
        } elseif ($provider === CoreNotificationChannels::NTFY) {
            [$config, $secret] = $this->ntfyConfig($data, $existing);
        } elseif ($provider === CoreNotificationChannels::WEBHOOK) {
            [$config, $secret] = $this->webhookConfig($data, $existing);
        } else {
            [$config, $secret] = $this->extensionConfig($definition, $data, $existing);
        }

        $enabled = $existing === null
            ? (bool) ($data->enabled ?? true)
            : (bool) ($data->enabled ?? $existing->enabled);

        return [$label, $config, $secret, $enabled];
    }

    /**
     * Prépare une connexion d'extension à partir de ses champs déclarés.
     *
     * Les valeurs non secrètes vont dans `config`, les autres dans un objet
     * JSON chiffré dans `secret`. Un champ secret vide conserve la valeur
     * existante ; les autres champs vides sont validés comme tels.
     *
     * @return array{0:array<string, string>|object, 1:string}
     *
     * @throws \YTassy\Tycms\Response\ExceptionResponse
     */
    private function extensionConfig(
        NotificationChannelDefinition $definition,
        object $data,
        ?object $existing,
    ): array {
        $existingConfig = $existing === null ? [] : $this->config($existing);
        $existingSecrets = $this->existingSecrets($existing);
        $config = [];
        $secrets = [];
        $secretChanged = false;

        foreach ($definition->configFields as $field) {
            $hasSubmitted = property_exists($data, $field->name);
            $submitted = $hasSubmitted ? $data->{$field->name} : null;

            if ($field->isSecret()) {
                if ($hasSubmitted && !$this->isEmptyValue($submitted)) {
                    $secrets[$field->name] = $this->fieldValue($field, $submitted);
                    $secretChanged = true;
                } elseif (array_key_exists($field->name, $existingSecrets)) {
                    $secrets[$field->name] = (string) $existingSecrets[$field->name];
                } elseif ($field->required) {
                    ExceptionResponse::throwWarning(sprintf(
                        'Le champ « %s » est requis.',
                        $field->label,
                    ));
                }

                continue;
            }

            if ($hasSubmitted && $submitted !== null) {
                $config[$field->name] = $this->fieldValue($field, $submitted);
            } elseif (array_key_exists($field->name, $existingConfig)) {
                $config[$field->name] = (string) $existingConfig[$field->name];
            } elseif ($field->required) {
                ExceptionResponse::throwWarning(sprintf(
                    'Le champ « %s » est requis.',
                    $field->label,
                ));
            } else {
                $config[$field->name] = '';
            }
        }

        if ($secretChanged) {
            $secret = $secrets === []
                ? ''
                : $this->coreCryptHelper->encrypt(
                    json_encode($secrets, JSON_THROW_ON_ERROR),
                    self::SECRET_PURPOSE,
                );
        } elseif ($existing !== null && (string) $existing->secret !== '') {
            // Aucun secret nouveau : conserver le chiffré existant, sans
            // exposer ni réécrire la valeur.
            $secret = (string) $existing->secret;
        } else {
            $secret = '';
        }

        $validator = $definition->validator;
        if ($validator !== null) {
            try {
                $validator($config, $secrets);
            } catch (\InvalidArgumentException $exception) {
                ExceptionResponse::throwWarning($exception->getMessage());
            } catch (Throwable $exception) {
                $this->logException($exception);

                ExceptionResponse::throwWarning('La configuration de cette connexion est invalide.');
            }
        }

        return [$config === [] ? new \stdClass() : $config, $secret];
    }

    /**
     * Valeurs secrètes existantes d'une connexion.
     *
     * Une valeur illisible est traitée comme vide : l'utilisateur devra
     * ressaisir les champs secrets requis.
     *
     * @return array<string, string>
     */
    private function existingSecrets(?object $existing): array
    {
        if ($existing === null || (string) $existing->secret === '') {
            return [];
        }

        try {
            return $this->decryptSecrets($existing);
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Valeur d'un champ secret soumis, ou valeur enregistrée.
     *
     * Un champ vide conserve la valeur existante : le formulaire ne réaffiche
     * jamais un secret, et ne doit donc pas l'effacer quand il est laissé vide.
     *
     * @param array<string, string> $existingSecrets
     *
     * @throws \YTassy\Tycms\Response\ExceptionResponse
     */
    private function submittedSecret(
        object $data,
        string $name,
        array $existingSecrets,
        bool $required,
        int $maxLength,
        string $label,
    ): string {
        $submitted = property_exists($data, $name) ? $data->{$name} : null;
        $value = $this->isEmptyValue($submitted) ? '' : trim((string) $submitted);

        if ($value === '' && array_key_exists($name, $existingSecrets)) {
            return (string) $existingSecrets[$name];
        }

        if ($value === '') {
            if ($required) {
                ExceptionResponse::throwWarning(sprintf('Le champ « %s » est requis.', $label));
            }

            return '';
        }

        if (mb_strlen($value) > $maxLength
            || preg_match('/[\x00-\x1f\x7f]/', $value) === 1) {
            ExceptionResponse::throwWarning(sprintf('Le champ « %s » est invalide.', $label));
        }

        return $value;
    }

    /** Chiffre une map de secrets ; un secret vide ne produit aucune valeur. */
    private function encryptSecrets(array $secrets): string
    {
        if ($secrets === []) {
            return '';
        }

        return $this->coreCryptHelper->encrypt(
            json_encode($secrets, JSON_THROW_ON_ERROR),
            self::SECRET_PURPOSE,
        );
    }

    /** Message stable d'un refus de destination, sans exposer l'URL. */
    private static function targetMessage(NotificationException $exception, string $label): string
    {
        return match ($exception->failureCode) {
            'address_refused' => sprintf('L’adresse de %s est interne ou réservée ; elle est refusée.', $label),
            'dns_failed' => sprintf('Le nom d’hôte de %s est introuvable.', $label),
            default => sprintf('%s est invalide.', ucfirst($label)),
        };
    }

    private function isEmptyValue(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }

    /** @throws \YTassy\Tycms\Response\ExceptionResponse */
    private function fieldValue(NotificationChannelField $field, mixed $value): string
    {
        try {
            return $field->normalise($value);
        } catch (\InvalidArgumentException $exception) {
            ExceptionResponse::throwWarning($exception->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $existingConfig
     * @return array{auth_mode:string, chat_id:string}
     *
     * @throws \YTassy\Tycms\Response\ExceptionResponse
     */
    private function normaliseTelegram(object $data, array $existingConfig): array
    {
        $mode = (string) ($data->auth_mode ?? $existingConfig['auth_mode'] ?? self::TELEGRAM_AUTH_SITE);

        if (!in_array($mode, [self::TELEGRAM_AUTH_SITE, self::TELEGRAM_AUTH_USER], true)) {
            ExceptionResponse::throwWarning('Le mode d’authentification Telegram est invalide.');
        }

        $rawChatId = trim((string) ($data->chat_id ?? $existingConfig['chat_id'] ?? ''));

        // Erreur fréquente : coller le jeton du bot dans le champ Chat ID.
        if (preg_match(self::TOKEN_PATTERN, $rawChatId) === 1) {
            ExceptionResponse::throwWarning(
                'Ce champ attend le Chat ID Telegram, pas le jeton du bot.',
            );
        }

        $chatId = self::normaliseChatId($rawChatId);

        if ($chatId === null) {
            ExceptionResponse::throwWarning(
                'L’identifiant du chat Telegram est invalide. Utilisez un identifiant numérique, @nom ou un lien t.me/nom.',
            );
        }

        return ['auth_mode' => $mode, 'chat_id' => $chatId];
    }

    /**
     * Normalise la destination Telegram saisie.
     *
     * Les utilisateurs collent souvent un lien de canal ou un nom sans `@`.
     * Le formulaire accepte donc `t.me/nom`, `@nom` et `nom`, et les convertit
     * en `@nom` ; un identifiant numérique (négatif pour un groupe) reste tel
     * quel. Le résultat reste borné et sans espace ni caractère de contrôle :
     * il ne peut pas servir à injecter un autre champ de formulaire.
     */
    private static function normaliseChatId(string $chatId): ?string
    {
        $chatId = trim($chatId);

        if ($chatId === '' || strlen($chatId) > 64 || preg_match('/[\x00-\x20\x7f]/', $chatId) === 1) {
            return null;
        }

        // Lien de canal ou de groupe public : ne conserver que le nom.
        if (preg_match('~^(?:https?://)?t\.me/([A-Za-z][A-Za-z0-9_]{4,31})/?$~', $chatId, $matches) === 1) {
            return '@' . $matches[1];
        }

        if (preg_match('/\A-?[0-9]{1,64}\z/', $chatId) === 1) {
            return $chatId;
        }

        if (preg_match('/\A@?([A-Za-z][A-Za-z0-9_]{4,31})\z/', $chatId, $matches) === 1) {
            return '@' . $matches[1];
        }

        return null;
    }

    /**
     * Le secret n'est remplacé que si un nouveau jeton est saisi.
     *
     * @throws \YTassy\Tycms\Response\ExceptionResponse
     */
    private function telegramSecret(object $data, ?object $existing, string $mode): string
    {
        if ($mode === self::TELEGRAM_AUTH_SITE) {
            // Le jeton du bot d'installation vit dans la configuration de
            // `plg_core` du Space racine, jamais dans la connexion personnelle.
            return '';
        }

        $token = trim((string) ($data->token ?? ''));

        if ($token === '') {
            if ($existing === null || (string) $existing->secret === '') {
                ExceptionResponse::throwWarning('Le jeton du bot Telegram est requis pour ce mode.');
            }

            return (string) $existing->secret;
        }

        if (preg_match('/\A-?[0-9]{1,64}\z/', $token) === 1) {
            ExceptionResponse::throwWarning(
                'Ce champ attend le jeton du bot Telegram (format 7920000000:AAG…), pas le Chat ID.',
            );
        }

        if (preg_match(self::TOKEN_PATTERN, $token) !== 1) {
            ExceptionResponse::throwWarning(
                'Le jeton du bot Telegram est invalide. Format attendu : 7920000000:AAG…',
            );
        }

        return $this->coreCryptHelper->encrypt($token, self::SECRET_PURPOSE);
    }

    /**
     * @throws \YTassy\Tycms\Response\ExceptionResponse
     */
    private function chatWebhookSecret(string $provider, object $data, ?object $existing): string
    {
        $webhook = trim((string) ($data->webhook ?? ''));

        if ($webhook === '') {
            if ($existing === null || (string) $existing->secret === '') {
                ExceptionResponse::throwWarning('L’adresse du webhook est requise pour ce canal.');
            }

            return (string) $existing->secret;
        }

        if (strlen($webhook) > self::WEBHOOK_MAX_LENGTH) {
            ExceptionResponse::throwWarning('L’adresse du webhook est trop longue.');
        }

        try {
            // Valider avant de chiffrer : seuls les hôtes officiels sont admis.
            $provider === CoreNotificationChannels::SLACK
                ? new SlackChannel($webhook)
                : new DiscordChannel($webhook);
        } catch (Throwable) {
            ExceptionResponse::throwWarning('L’adresse du webhook est invalide.');
        }

        return $this->coreCryptHelper->encrypt($webhook, self::SECRET_PURPOSE);
    }

    /**
     * Connexion ntfy : URL de topic et jeton d'accès éventuel.
     *
     * Le topic ntfy est lui-même un secret (il vaut mot de passe sur les
     * serveurs publics) : l'URL et le jeton sont donc chiffrés et ne sont jamais
     * renvoyés à l'écran.
     *
     * @return array{0:object, 1:string}
     *
     * @throws \YTassy\Tycms\Response\ExceptionResponse
     */
    private function ntfyConfig(object $data, ?object $existing): array
    {
        $existingSecrets = $this->existingSecrets($existing);

        $topicUrl = $this->submittedSecret(
            $data,
            'topic_url',
            $existingSecrets,
            true,
            self::NTFY_URL_MAX_LENGTH,
            'Adresse du topic ntfy',
        );

        $token = $this->submittedSecret(
            $data,
            'token',
            $existingSecrets,
            false,
            self::NTFY_TOKEN_MAX_LENGTH,
            'Jeton d’accès ntfy',
        );

        if ($token !== '' && preg_match(self::NTFY_TOKEN_PATTERN, $token) !== 1) {
            ExceptionResponse::throwWarning('Le jeton d’accès ntfy est invalide.');
        }

        try {
            WebhookUrlGuard::assertValid($topicUrl);
        } catch (NotificationException $exception) {
            ExceptionResponse::throwWarning(self::targetMessage($exception, 'l’adresse ntfy'));
        }

        // Le topic fait partie du chemin : publier à la racine du serveur
        // enverrait un JSON de publication, pas le texte de la notification.
        $parts = parse_url($topicUrl);

        if (!is_array($parts) || trim((string) ($parts['path'] ?? ''), '/') === '') {
            ExceptionResponse::throwWarning(
                'L’adresse ntfy doit inclure le topic, par exemple https://ntfy.sh/mon-topic.',
            );
        }

        $secrets = ['topic_url' => $topicUrl];

        if ($token !== '') {
            $secrets['token'] = $token;
        }

        return [new \stdClass(), $this->encryptSecrets($secrets)];
    }

    /**
     * Connexion webhook générique : URL modèle, méthode, corps et autorisation.
     *
     * La configuration non secrète (méthode, format, modèle de corps) est
     * relue par le formulaire à l'édition. L'URL, qui porte souvent un jeton ou
     * un mot de passe, et l'en-tête d'autorisation restent chiffrés.
     *
     * @return array{0:array<string, string>, 1:string}
     *
     * @throws \YTassy\Tycms\Response\ExceptionResponse
     */
    private function webhookConfig(object $data, ?object $existing): array
    {
        $existingConfig = $existing === null ? [] : $this->config($existing);
        $existingSecrets = $this->existingSecrets($existing);

        $endpoint = $this->submittedSecret(
            $data,
            'endpoint',
            $existingSecrets,
            true,
            self::WEBHOOK_ENDPOINT_MAX_LENGTH,
            'URL du webhook',
        );

        $authorization = $this->submittedSecret(
            $data,
            'authorization',
            $existingSecrets,
            false,
            self::WEBHOOK_AUTHORIZATION_MAX_LENGTH,
            'En-tête d’autorisation',
        );

        $method = strtolower(trim((string) ($data->method ?? $existingConfig['method'] ?? 'post')));

        if (!in_array($method, GenericWebhookChannel::METHODS, true)) {
            ExceptionResponse::throwWarning('La méthode du webhook est invalide.');
        }

        $bodyType = strtolower(trim((string) ($data->body_type ?? $existingConfig['body_type'] ?? 'json')));

        if (!in_array($bodyType, GenericWebhookChannel::BODY_TYPES, true)) {
            ExceptionResponse::throwWarning('Le format du corps du webhook est invalide.');
        }

        $body = trim((string) ($data->body ?? $existingConfig['body'] ?? ''));

        if (mb_strlen($body) > GenericWebhookChannel::MAX_BODY_TEMPLATE_LENGTH) {
            ExceptionResponse::throwWarning('Le modèle de corps du webhook est trop long.');
        }

        // Les sauts de ligne et tabulations restent autorisés dans un modèle de
        // corps ; les autres caractères de contrôle sont refusés.
        if (preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $body) === 1) {
            ExceptionResponse::throwWarning('Le modèle de corps du webhook contient un caractère interdit.');
        }

        if ($method === 'post' && $body === '') {
            ExceptionResponse::throwWarning('Un webhook POST exige un modèle de corps.');
        }

        try {
            WebhookTemplateRenderer::assertKnownPlaceholders($endpoint, $body);
        } catch (\InvalidArgumentException $exception) {
            ExceptionResponse::throwWarning($exception->getMessage());
        }

        try {
            WebhookUrlGuard::assertValid(WebhookTemplateRenderer::sample($endpoint));
        } catch (NotificationException $exception) {
            ExceptionResponse::throwWarning(self::targetMessage($exception, 'l’URL du webhook'));
        }

        // Valider le JSON à blanc : un guillemet manquant ou un placeholder
        // hors chaîne se voit ici, pas à la première livraison réelle.
        if ($bodyType === 'json' && $body !== '') {
            $sample = '';

            try {
                $sample = WebhookTemplateRenderer::renderJson(
                    $body,
                    WebhookTemplateRenderer::values('Titre', 'Corps', null),
                );
            } catch (NotificationException) {
                ExceptionResponse::throwWarning('Le modèle de corps JSON du webhook est invalide.');
            }

            if (json_decode($sample) === null && json_last_error() !== JSON_ERROR_NONE) {
                ExceptionResponse::throwWarning('Le modèle de corps JSON du webhook est invalide.');
            }
        }

        $config = [
            'method' => $method,
            'body_type' => $bodyType,
            'body' => $body,
        ];

        $secrets = ['endpoint' => $endpoint];

        if ($authorization !== '') {
            $secrets['authorization'] = $authorization;
        }

        return [$config, $this->encryptSecrets($secrets)];
    }
}
