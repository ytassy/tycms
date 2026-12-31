<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Tracking\Helper;

use DateTimeImmutable;
use DateTimeZone;
use Throwable;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseHelper;
use YTassy\Tycms\CoreExts\Tracking\Scoring\ScoreCalculator;
use YTassy\Tycms\CoreExts\Tracking\Traits\TraitTrackingHelpers;
use YTassy\Tycms\Request\Request;

/**
 * Réception des événements du script navigateur.
 *
 * L'endpoint public n'a pas de CSRF : la capacité est la clé de session
 * aléatoire, et la page doit appartenir à cette session. Les types, tailles,
 * valeurs et fréquences sont bornés. Un événement inconnu ou une session
 * inconnue répond 204, sans révéler d'information.
 */
final class TrackingEventReceiver extends BaseHelper
{
    use TraitTrackingHelpers;

    private const MAX_BODY_BYTES = 4096;

    private const MAX_EVENT_STORED = 120;

    private const MAX_BEACONS_PER_MINUTE = 240;

    /**
     * @return int Code HTTP à renvoyer.
     */
    public function receive(Request $request): int
    {
        $raw = (string) ($request->rawBody ?? '');

        if (strlen($raw) > self::MAX_BODY_BYTES) {
            return 413;
        }

        $data = $request->body;

        if ($data === [] && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                return 400;
            }

            $data = $decoded;
        }

        if ($data === []) {
            return 400;
        }

        $sessionKey = is_string($data['session'] ?? null) ? $data['session'] : '';
        $pageId = (int) ($data['page'] ?? 0);
        $type = is_string($data['type'] ?? null) ? $data['type'] : '';

        if (preg_match('/^[a-f0-9]{64}$/D', $sessionKey) !== 1
            || !in_array($type, ['screen', 'time', 'scroll', 'click', 'download', 'video'], true)) {
            return 204;
        }

        // Même origine si le navigateur fournit l'en-tête. Son absence est
        // tolérée : certains navigateurs le retirent sur les requêtes de suivi.
        $origin = $request->header('Origin');
        if (is_string($origin) && $origin !== '') {
            $originHost = parse_url($origin, PHP_URL_HOST);
            if (!is_string($originHost) || strcasecmp($originHost, (string) $request->host) !== 0) {
                return 204;
            }
        }

        $beaconReady = $this->trackingSchema->beaconRateReady();
        $beaconColumns = $beaconReady ? ', beacon_count, beacon_window_start' : '';

        $session = $this->db->selectOneOrNull(
            'SELECT id, space_id, started_at, page_count, duration_sec' . $beaconColumns . ', is_bot,
                    bot_group, device_type, country_code, referrer_host, traffic_source
             FROM tracking_sessions
             WHERE session_key = %
             LIMIT 1',
            [$sessionKey],
        );

        if ($session === null || (int) $session->is_bot === 1) {
            return 204;
        }

        $spaceId = (int) $session->space_id;

        try {
            $config = $this->trackingConfigHelper->configuration($spaceId);
        } catch (Throwable) {
            return 204;
        }

        if (!$config['enabled'] || !$config['js_events_enabled']) {
            return 204;
        }

        if (!$this->beaconAllowed($session, $beaconReady)) {
            return 204;
        }

        $page = null;
        if ($pageId > 0) {
            $page = $this->db->selectOneOrNull(
                'SELECT id, path, time_on_page_sec, scroll_max_pct
                 FROM tracking_pageviews
                 WHERE id = % AND session_id = %
                 LIMIT 1',
                [$pageId, (int) $session->id],
            );
        }

        // Tous les événements sauf l'écran sont rattachés à une page précise.
        if ($type !== 'screen' && $page === null) {
            return 204;
        }

        if ($type === 'screen') {
            $this->updateScreen($session, $data);

            return 204;
        }

        if ($type === 'time') {
            $this->updateTime($session, $page, $data, $config);

            return 204;
        }

        if ($type === 'scroll') {
            $this->updateScroll($session, $page, $data);

            return 204;
        }

        if ($this->eventCountInLastMinute((int) $session->id) >= self::MAX_EVENT_STORED) {
            return 204;
        }

        $this->storeEvent($session, $page, $type, $data);

        return 204;
    }

    /**
     * Limite globale de tous les beacons d'une session.
     *
     * Le compteur et sa fenêtre sont ajoutés par la migration 1.0.1. Tant
     * qu'elle n'est pas appliquée, le beacon fonctionne sans ce plafond mais
     * touche quand même `last_seen_at`.
     */
    private function beaconAllowed(object $session, bool $rateReady): bool
    {
        $sessionId = (int) $session->id;

        if (!$rateReady) {
            $this->db->execute(
                'UPDATE tracking_sessions SET last_seen_at = current_timestamp() WHERE id = %',
                [$sessionId],
            );

            return true;
        }

        $windowStart = null;
        if (is_string($session->beacon_window_start ?? null) && $session->beacon_window_start !== '') {
            $windowStart = DateTimeImmutable::createFromFormat(
                'Y-m-d H:i:s',
                $session->beacon_window_start,
                new DateTimeZone('UTC'),
            );
        }

        if (!($windowStart instanceof DateTimeImmutable) || time() - $windowStart->getTimestamp() >= 60) {
            $this->db->execute(
                'UPDATE tracking_sessions
                 SET beacon_count = 1, beacon_window_start = current_timestamp(), last_seen_at = current_timestamp()
                 WHERE id = %',
                [$sessionId],
            );

            return true;
        }

        if ((int) $session->beacon_count >= self::MAX_BEACONS_PER_MINUTE) {
            return false;
        }

        $this->db->execute(
            'UPDATE tracking_sessions
             SET beacon_count = beacon_count + 1, last_seen_at = current_timestamp()
             WHERE id = %',
            [$sessionId],
        );

        return true;
    }

    /** @param array<string, mixed> $data */
    private function updateScreen(object $session, array $data): void
    {
        $width = (int) ($data['w'] ?? 0);
        $height = (int) ($data['h'] ?? 0);

        if ($width < 1 || $width > 10000 || $height < 1 || $height > 10000) {
            return;
        }

        $this->db->execute(
            'UPDATE tracking_sessions
             SET screen_width = %, screen_height = %
             WHERE id = % AND screen_width IS NULL',
            [$width, $height, (int) $session->id],
        );
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $config
     */
    private function updateTime(object $session, object $page, array $data, array $config): void
    {
        $value = min(86400, max(0, (int) ($data['value'] ?? 0)));
        $scroll = min(100, max(0, (int) ($data['scroll'] ?? 0)));
        $oldTime = (int) ($page->time_on_page_sec ?? 0);
        $newTime = max($oldTime, $value);
        $delta = $newTime - $oldTime;

        $this->db->execute(
            'UPDATE tracking_pageviews
             SET time_on_page_sec = %, scroll_max_pct = GREATEST(COALESCE(scroll_max_pct, 0), %)
             WHERE id = % AND session_id = %',
            [$newTime, $scroll, (int) $page->id, (int) $session->id],
        );

        if ($delta <= 0) {
            return;
        }

        // La durée de session est la somme des deltas de temps par page : un
        // beacon rejoué avec la même valeur n'ajoute rien.
        $this->db->execute(
            'UPDATE tracking_sessions SET duration_sec = duration_sec + % WHERE id = %',
            [$delta, (int) $session->id],
        );

        try {
            $this->refreshScore($session, $config, (int) $session->duration_sec + $delta);
        } catch (Throwable) {
            // Le temps est enregistré même si le recalcul du score échoue.
        }
    }

    /** @param array<string, mixed> $data */
    private function updateScroll(object $session, object $page, array $data): void
    {
        $value = min(100, max(0, (int) ($data['value'] ?? 0)));

        $this->db->execute(
            'UPDATE tracking_pageviews
             SET scroll_max_pct = GREATEST(COALESCE(scroll_max_pct, 0), %)
             WHERE id = % AND session_id = %',
            [$value, (int) $page->id, (int) $session->id],
        );
    }

    /** @param array<string, mixed> $data */
    private function storeEvent(object $session, object $page, string $type, array $data): void
    {
        $label = is_string($data['label'] ?? null) ? trim($data['label']) : '';
        $label = $label !== '' ? mb_substr($label, 0, 255) : null;

        $this->db->execute(
            'INSERT INTO tracking_events
                (space_id, session_id, pageview_id, occurred_at, event_type, event_label, event_value, path)
             VALUES (%, %, %, current_timestamp(), %, %, NULL, %)',
            [
                (int) $session->space_id,
                (int) $session->id,
                (int) $page->id,
                $type,
                $label,
                mb_substr((string) $page->path, 0, 500),
            ],
        );
    }

    private function eventCountInLastMinute(int $sessionId): int
    {
        $row = $this->db->selectOneOrNull(
            'SELECT COUNT(*) AS total
             FROM tracking_events
             WHERE session_id = % AND occurred_at > DATE_SUB(current_timestamp(), INTERVAL 1 MINUTE)',
            [$sessionId],
        );

        return $row !== null ? (int) $row->total : 0;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function refreshScore(object $session, array $config, int $duration): void
    {
        $started = DateTimeImmutable::createFromFormat(
            'Y-m-d H:i:s',
            (string) $session->started_at,
            new DateTimeZone('UTC'),
        );
        $elapsed = $started instanceof DateTimeImmutable
            ? max(0, time() - $started->getTimestamp())
            : 0;

        $score = (new ScoreCalculator())->calculate($config, [
            'page_count' => (int) $session->page_count,
            'duration_sec' => $duration,
            'elapsed_sec' => $elapsed,
            'traffic_source' => (string) $session->traffic_source,
            'country_code' => $session->country_code,
            'referrer_host' => $session->referrer_host,
            'is_bot' => (bool) $session->is_bot,
            'device_type' => (string) $session->device_type,
            'bot_group' => $session->bot_group,
        ]);

        $this->db->execute(
            'UPDATE tracking_sessions SET score = %, score_details = % WHERE id = %',
            [$score['score'], $score['details'], (int) $session->id],
        );
    }
}
