<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Tracking\Helper;

use Throwable;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseHelper;
use YTassy\Tycms\CoreExts\Tracking\Configuration;
use YTassy\Tycms\CoreExts\Tracking\Traits\TraitTrackingHelpers;

/**
 * Purge horaire des données de suivi.
 *
 * Chaque suppression est bornée et s'appuie sur la cascade SQL : supprimer la
 * session supprime ses pages et ses événements. Aucun Space n'est purgé avec
 * la configuration d'un autre. Les lots laissent le temps au serveur et
 * reprennent à l'heure suivante si le retard est important.
 */
final class TrackingRetention extends BaseHelper
{
    use TraitTrackingHelpers;

    private const BATCH_SIZE = 1000;

    private const MAX_BATCHES = 10;

    /**
     * @return array<string, mixed>
     */
    public function run(): array
    {
        if (!$this->trackingSchema->tablesExist()) {
            return ['skipped' => 'schema_missing'];
        }

        $rows = $this->db->select(
            'SELECT space_id, params FROM config WHERE extension = % ORDER BY space_id',
            ['plg_tracking'],
        );

        $spaces = 0;
        $deleted = 0;
        $backlog = false;

        foreach ($rows as $row) {
            $spaceId = (int) ($row->space_id ?? 0);
            if ($spaceId <= 0) {
                continue;
            }

            $params = $row->params ?? [];
            if (is_string($params)) {
                $params = json_decode($params, true);
            } elseif (is_object($params)) {
                $params = get_object_vars($params);
            }

            if (!is_array($params)) {
                $this->logWarning(
                    'La configuration de suivi d’un Space est illisible : purge ignorée.',
                    ['space_id' => $spaceId],
                    'TRACKING_CONFIG_INVALID',
                    'tracking',
                );
                continue;
            }

            try {
                $config = Configuration::normalize($params);
            } catch (Throwable $exception) {
                $this->logWarning(
                    'La configuration de suivi d’un Space est invalide : purge ignorée.',
                    ['space_id' => $spaceId, 'reason' => $exception::class],
                    'TRACKING_CONFIG_INVALID',
                    'tracking',
                );
                continue;
            }

            $spaces++;
            $spaceDeleted = 0;
            $spaceBacklog = false;

            // Purge optionnelle des scores faibles. Elle est désactivée par
            // défaut pour ne jamais supprimer un trafic réel sur une hypothèse.
            if ($config['score_purge_below'] > 0) {
                [$count, $full] = $this->deleteBatches(
                    'DELETE FROM tracking_sessions
                     WHERE space_id = % AND score < % AND started_at < DATE_SUB(current_timestamp(), INTERVAL % DAY)
                     LIMIT ' . self::BATCH_SIZE,
                    [$spaceId, $config['score_purge_below'], $config['score_purge_after_days']],
                );
                $spaceDeleted += $count;
                $spaceBacklog = $spaceBacklog || $full;
            }

            // Les robots peuvent avoir une rétention plus courte que les visites.
            if ($config['bot_retention_days'] > 0) {
                [$count, $full] = $this->deleteBatches(
                    'DELETE FROM tracking_sessions
                     WHERE space_id = % AND is_bot = 1
                       AND started_at < DATE_SUB(current_timestamp(), INTERVAL % DAY)
                     LIMIT ' . self::BATCH_SIZE,
                    [$spaceId, $config['bot_retention_days']],
                );
                $spaceDeleted += $count;
                $spaceBacklog = $spaceBacklog || $full;
            }

            if ($config['retention_days'] > 0) {
                [$count, $full] = $this->deleteBatches(
                    'DELETE FROM tracking_sessions
                     WHERE space_id = % AND started_at < DATE_SUB(current_timestamp(), INTERVAL % DAY)
                     LIMIT ' . self::BATCH_SIZE,
                    [$spaceId, $config['retention_days']],
                );
                $spaceDeleted += $count;
                $spaceBacklog = $spaceBacklog || $full;
            }

            if ($spaceDeleted > 0) {
                $this->logInfo(
                    'Purge des données de suivi d’audience.',
                    ['space_id' => $spaceId, 'deleted' => $spaceDeleted, 'backlog' => $spaceBacklog],
                    'TRACKING_RETENTION_PURGE',
                    'tracking',
                );
            }

            $deleted += $spaceDeleted;
            $backlog = $backlog || $spaceBacklog;
        }

        return [
            'spaces' => $spaces,
            'deleted' => $deleted,
            'backlog' => $backlog,
        ];
    }

    /**
     * @param array<int, mixed> $values
     * @return array{0: int, 1: bool}
     */
    private function deleteBatches(string $sql, array $values): array
    {
        $deleted = 0;

        for ($batch = 0; $batch < self::MAX_BATCHES; $batch++) {
            $affected = $this->db->execute($sql, $values);
            $deleted += $affected;

            if ($affected < self::BATCH_SIZE) {
                return [$deleted, false];
            }
        }

        // Le lot a atteint le plafond : il reste probablement des lignes.
        return [$deleted, true];
    }

}
