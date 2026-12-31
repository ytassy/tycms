<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Helper;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseHelper;

/**
 * Compteur borné par fenêtre glissante, sans adresse IP brute.
 *
 * L'empreinte est calculée avec le secret de l'installation et la fenêtre
 * temporelle, ce qui empêche une corrélation durable entre deux périodes.
 * L'adresse vient de `REMOTE_ADDR` : aucun en-tête de proxy n'est pris en
 * compte sans configuration explicite de proxy de confiance.
 */
final class FormRateLimiter extends BaseHelper
{
    /** @return string Empreinte HMAC de l'adresse et du formulaire pour la fenêtre. */
    public function fingerprint(string $secret, int $formId, int $windowSeconds): string
    {
        $address = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));

        if ($address === '') {
            $address = 'unknown';
        }

        return hash_hmac(
            'sha256',
            'form-rate:' . $address . ':' . $formId . ':' . $windowSeconds,
            $secret,
        );
    }

    /**
     * Consomme un point de la fenêtre et indique si l'action reste autorisée.
     */
    public function hit(string $bucketHash, string $action, int $windowSeconds, int $limit): bool
    {
        if ($limit < 1) {
            return false;
        }

        $windowStart = intdiv(time(), $windowSeconds) * $windowSeconds;
        $start = gmdate('Y-m-d H:i:s', $windowStart);

        // L'incrément atomique évite une course entre deux requêtes du même
        // visiteur ; la lecture suivante donne le compteur effectif.
        $this->db->execute(
            'INSERT INTO form_rate_limits (bucket_hash, action, window_start, hits)
             VALUES (%, %, %, 1)
             ON DUPLICATE KEY UPDATE hits = hits + 1',
            [$bucketHash, $action, $start],
        );

        $row = $this->db->selectOneOrNull(
            'SELECT hits FROM form_rate_limits
             WHERE bucket_hash = % AND action = % AND window_start = % LIMIT 1',
            [$bucketHash, $action, $start],
        );

        $this->purge();

        return $row !== null && (int) $row->hits <= $limit;
    }

    private function purge(): void
    {
        $this->db->execute(
            'DELETE FROM form_rate_limits WHERE window_start < % LIMIT 50',
            [gmdate('Y-m-d H:i:s', time() - 86_400)],
        );
    }
}
