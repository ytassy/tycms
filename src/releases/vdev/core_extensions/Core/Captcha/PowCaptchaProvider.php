<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Captcha;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseHelper;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Captcha\CaptchaChallenge;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Captcha\CaptchaException;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Captcha\CaptchaVerificationResult;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Captcha\ICaptchaProvider;
use YTassy\Tycms\CoreExts\Core\Helper\TraitCoreAdditionalHelpers;

/**
 * Fournisseur PoW de type Hashcash.
 *
 * Le serveur conserve le challenge, sa difficulté, son contexte et son
 * expiration. La preuve est un nonce dont `SHA-256(challenge:nonce)` possède
 * les bits de tête à zéro. La consommation est atomique pour empêcher le rejeu.
 */
final class PowCaptchaProvider extends BaseHelper implements ICaptchaProvider
{
    use TraitCoreAdditionalHelpers;

    public const DEFAULT_DIFFICULTY = 18;
    public const MIN_DIFFICULTY = 12;
    public const MAX_DIFFICULTY = 24;
    public const DEFAULT_MAX_CHALLENGES = 30;
    public const DEFAULT_WINDOW_SECONDS = 600;
    public const TTL_SECONDS = 600;
    public const MAX_NONCE_LENGTH = 20;

    public function createChallenge(string $purpose, array $context): CaptchaChallenge
    {
        $this->assertPurpose($purpose);
        $this->assertContext($context);

        $secret = $this->secret();
        $difficulty = $this->difficulty();
        $window = $this->windowSeconds();
        $ipFingerprint = $this->ipFingerprint($secret);

        // La limite porte sur les créations, pas sur les vérifications : un
        // client qui échoue sa preuve ne peut pas contourner le plafond.
        if ($this->countRecentChallenges($ipFingerprint, $window) >= $this->maxChallenges()) {
            throw new CaptchaException('throttled');
        }

        $id = $this->uuid();
        $challenge = self::base64Url(random_bytes(16));
        $expiresAt = time() + self::TTL_SECONDS;

        $this->db->execute(
            'INSERT INTO core_pow_captcha_challenges
                (id, challenge, difficulty, purpose, context_hash, session_fingerprint, ip_fingerprint, expires_at, created_at)
             VALUES (%, %, %, %, %, %, %, %, %)',
            [
                $id,
                $challenge,
                $difficulty,
                $purpose,
                $this->contextHash($context),
                $this->sessionFingerprint($secret),
                $ipFingerprint,
                gmdate('Y-m-d H:i:s', $expiresAt),
                gmdate('Y-m-d H:i:s'),
            ],
        );

        $this->purge();

        return new CaptchaChallenge($id, $challenge, $difficulty, $expiresAt);
    }

    public function verifyAndConsume(
        string $challengeId,
        string $nonce,
        string $purpose,
        array $context,
    ): CaptchaVerificationResult {
        $this->assertPurpose($purpose);

        if (!$this->isValidChallengeId($challengeId)) {
            return CaptchaVerificationResult::failure('invalid_challenge');
        }

        try {
            $this->assertContext($context);
        } catch (CaptchaException) {
            return CaptchaVerificationResult::failure('invalid_challenge');
        }

        // Le nonce est décimal ASCII, sans zéro initial sauf la valeur zéro.
        if (preg_match('/\A(?:0|[1-9][0-9]{0,' . (self::MAX_NONCE_LENGTH - 1) . '})\z/', $nonce) !== 1) {
            return CaptchaVerificationResult::failure('invalid_nonce');
        }

        $row = $this->db->selectOneOrNull(
            'SELECT * FROM core_pow_captcha_challenges WHERE id = % LIMIT 1',
            [$challengeId],
        );

        if ($row === null) {
            return CaptchaVerificationResult::failure('invalid_challenge');
        }

        if (($row->consumed_at ?? null) !== null) {
            return CaptchaVerificationResult::failure('captcha_replayed');
        }

        // Les dates sont stockées en UTC : comparer les chaînes évite de
        // dépendre du fuseau par défaut de PHP.
        if ((string) $row->expires_at <= gmdate('Y-m-d H:i:s')) {
            return CaptchaVerificationResult::failure('captcha_expired');
        }

        if ((string) $row->purpose !== $purpose) {
            return CaptchaVerificationResult::failure('invalid_challenge');
        }

        if (!hash_equals((string) $row->context_hash, $this->contextHash($context))) {
            return CaptchaVerificationResult::failure('invalid_challenge');
        }

        if (!hash_equals((string) $row->session_fingerprint, $this->sessionFingerprint($this->secret()))) {
            return CaptchaVerificationResult::failure('invalid_challenge');
        }

        if (!PowProof::hasLeadingZeroBits((string) $row->challenge, $nonce, (int) $row->difficulty)) {
            return CaptchaVerificationResult::failure('invalid_proof');
        }

        // Mise à jour atomique : deux requêtes concurrentes ne peuvent pas
        // consommer le même challenge.
        $affected = $this->db->execute(
            'UPDATE core_pow_captcha_challenges SET consumed_at = % WHERE id = % AND consumed_at IS NULL',
            [gmdate('Y-m-d H:i:s'), $challengeId],
        );

        if ($affected !== 1) {
            return CaptchaVerificationResult::failure('captcha_replayed');
        }

        return CaptchaVerificationResult::success();
    }

    /** Empreinte de session utilisée à la création et à la vérification. */
    public function sessionFingerprint(string $secret): string
    {
        return hash_hmac('sha256', 'captcha-session:' . $this->session->getCsrfToken(), $secret);
    }

    private function assertPurpose(string $purpose): void
    {
        if (preg_match('/\A[a-z][a-z0-9_-]{0,63}\z/', $purpose) !== 1) {
            throw new CaptchaException('invalid_purpose');
        }
    }

    private function difficulty(): int
    {
        // La configuration du plugin Core, par Space, prime sur la valeur
        // éventuelle du fichier de configuration. Une valeur absente garde 18.
        $configured = $this->extensionConfigValue('captcha_pow_difficulty');
        $value = $configured !== null
            ? (int) $configured
            : (int) ($this->app->getConf()->captcha_pow_difficulty ?? self::DEFAULT_DIFFICULTY);

        return max(self::MIN_DIFFICULTY, min(self::MAX_DIFFICULTY, $value));
    }

    /**
     * Lit un paramètre de la configuration du plugin Core pour le Space courant.
     */
    private function extensionConfigValue(string $key): mixed
    {
        // La difficulté est un réglage d'installation, porté par le Space racine.
        $spaceId = 1;
        $entries = $this->coreExtensionsHelper->getExtensionsConfForSpaces([$spaceId]);
        $params = $entries['plg_core'][$spaceId]->params ?? null;

        if (is_object($params)) {
            return $params->{$key} ?? null;
        }

        if (is_array($params)) {
            return $params[$key] ?? null;
        }

        return null;
    }

    private function maxChallenges(): int
    {
        $value = (int) ($this->app->getConf()->captcha_pow_max_challenges ?? self::DEFAULT_MAX_CHALLENGES);

        return max(1, min(1_000, $value));
    }

    private function windowSeconds(): int
    {
        $value = (int) ($this->app->getConf()->captcha_pow_window ?? self::DEFAULT_WINDOW_SECONDS);

        return max(60, min(86_400, $value));
    }

    private function secret(): string
    {
        $secret = (string) ($this->app->getConf()->secret ?? '');

        if ($secret === '') {
            throw new CaptchaException('captcha_unavailable');
        }

        return $secret;
    }

    private function countRecentChallenges(string $ipFingerprint, int $windowSeconds): int
    {
        $row = $this->db->selectOneOrNull(
            'SELECT COUNT(*) AS total FROM core_pow_captcha_challenges WHERE ip_fingerprint = % AND created_at >= %',
            [$ipFingerprint, gmdate('Y-m-d H:i:s', time() - $windowSeconds)],
        );

        return $row === null ? 0 : (int) $row->total;
    }

    private function ipFingerprint(string $secret): string
    {
        $address = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));

        return hash_hmac('sha256', 'captcha-ip:' . ($address !== '' ? $address : 'unknown'), $secret);
    }

    /** @param array<string, scalar|null> $context */
    private function contextHash(array $context): string
    {
        // L'ordre des clés ne doit pas changer l'empreinte : le contexte vient
        // du client à la création et du serveur à la vérification.
        ksort($context);

        return hash('sha256', json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '');
    }

    /**
     * Refuse un contexte non plat, trop long ou contenant une valeur sensible.
     *
     * @param array<string, mixed> $context
     *
     * @throws CaptchaException
     */
    private function assertContext(array $context): void
    {
        if (count($context) > 20) {
            throw new CaptchaException('invalid_context');
        }

        foreach ($context as $key => $value) {
            if (!is_string($key) || preg_match('/\A[a-z][a-z0-9_]{0,63}\z/', $key) !== 1) {
                throw new CaptchaException('invalid_context');
            }

            if ($value === null || is_bool($value) || is_int($value)) {
                continue;
            }

            if (is_float($value) && is_finite($value)) {
                continue;
            }

            if (!is_string($value) || mb_strlen($value) > 191) {
                throw new CaptchaException('invalid_context');
            }
        }
    }

    private function isValidChallengeId(string $challengeId): bool
    {
        return preg_match(
            '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/',
            $challengeId,
        ) === 1;
    }

    private function purge(): void
    {
        $this->db->execute(
            'DELETE FROM core_pow_captcha_challenges WHERE expires_at < % LIMIT 50',
            [gmdate('Y-m-d H:i:s', time() - 86_400)],
        );
    }

    private function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    private static function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
