<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Tracking\Helper;

use DateTimeImmutable;
use DateTimeZone;
use Throwable;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseHelper;
use YTassy\Tycms\CoreExts\Tracking\Privacy\ClientIpResolver;
use YTassy\Tycms\CoreExts\Tracking\Privacy\IpAnonymizer;
use YTassy\Tycms\CoreExts\Tracking\Scoring\ScoreCalculator;
use YTassy\Tycms\CoreExts\Tracking\Traits\TraitTrackingHelpers;
use YTassy\Tycms\CoreExts\Tracking\Traffic\TrafficSource;
use YTassy\Tycms\CoreExts\Tracking\UserAgent\UserAgentParser;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Routing\Route;
use YTassy\Tycms\Tools\DateTools;

/**
 * Collecte d'une page vue publique.
 *
 * Le hook est exécuté avant le contrôleur : il ne connaît donc pas le titre
 * final de la page. Il enregistre la session, la page et le score à partir du
 * chemin, du User-Agent, de la source et de l'état de session. Une erreur de
 * suivi ne doit jamais empêcher l'affichage : elle est journalisée puis
 * ignorée.
 */
final class TrackingCollector extends BaseHelper
{
    use TraitTrackingHelpers;

    /** Une session sans activité pendant ce délai est considérée comme terminée. */
    private const SESSION_IDLE_SECONDS = 1800;

    /** Durée du cookie visiteur : 13 mois environ. */
    private const VISITOR_COOKIE_SECONDS = 390 * 86400;

    /** @var array<string, mixed>|null Contexte du tag JS pour la page courante. */
    private ?array $pageScriptContext = null;

    public function collect(Route $route): void
    {
        $this->pageScriptContext = null;

        if ($this->request === null || $route->isApi) {
            return;
        }

        // L'administration et les routes techniques ne sont pas des pages publiques.
        if (str_starts_with($this->request->path, '/administrator')
            || str_starts_with($this->request->path, '/tracking')) {
            return;
        }

        if (!in_array($this->request->method, [RequestMethod::GET, RequestMethod::POST], true)) {
            return;
        }

        // Éviter les requêtes de ressources dont le navigateur n'attend pas de HTML.
        if (!$this->request->isHtmlExpected()) {
            return;
        }

        $spaceId = 0;

        try {
            $spaceId = (int) $this->coreServices->spaces()->getCurrentSpace()->id;
            $config = $this->trackingConfigHelper->configuration($spaceId);

            if (!$config['enabled'] || !$this->canTrack($config) || $this->isIgnoredPath($this->request->path, $config['ignore_paths'])) {
                return;
            }

            $parsed = (new UserAgentParser($this->header('User-Agent')))->parse();

            if ($parsed['is_bot'] && !$config['store_bots']) {
                return;
            }

            $this->record($spaceId, $route, $config, $parsed);
        } catch (Throwable $exception) {
            // Aucun contenu utilisateur ni adresse n'est journalisé : seulement
            // le Space, la route et la nature technique de l'échec.
            $this->logWarning(
                'La collecte de suivi d’audience a échoué.',
                [
                    'space_id' => $spaceId > 0 ? $spaceId : null,
                    'route' => $route->name,
                    'reason' => $exception::class,
                ],
                'TRACKING_COLLECT_FAILED',
                'tracking',
            );
        }
    }

    /** Le cookie d'opt-out reste toujours respecté ; DNT et GPC sont configurables. */
    private function canTrack(array $config): bool
    {
        if ((bool) ($config['respect_dnt'] ?? true) && $this->header('DNT') === '1') {
            return false;
        }

        if ((bool) ($config['respect_gpc'] ?? true) && $this->header('Sec-GPC') === '1') {
            return false;
        }

        return $this->cookie('ty_tracking_optout') !== '1';
    }

    /** @param list<string> $prefixes */
    private function isIgnoredPath(string $path, array $prefixes): bool
    {
        foreach ($prefixes as $prefix) {
            if ($prefix === '/') {
                return true;
            }

            $prefix = rtrim($prefix, '/');
            if ($prefix === '') {
                continue;
            }

            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $parsed
     */
    private function record(int $spaceId, Route $route, array $config, array $parsed): void
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $nowSql = DateTools::toSql($now);

        $sessionId = (int) $this->session->get('plg_tracking.session_id', 0);
        $sessionSpaceId = (int) $this->session->get('plg_tracking.space_id', 0);

        $row = null;
        if ($sessionId > 0 && $sessionSpaceId === $spaceId) {
            $row = $this->db->selectOneOrNull(
                'SELECT id, space_id, started_at, last_seen_at, page_count, duration_sec, is_bot,
                        bot_group, device_type, country_code, referrer_host, traffic_source, has_been_logged
                 FROM tracking_sessions
                 WHERE id = % AND space_id = %
                 LIMIT 1',
                [$sessionId, $spaceId],
            );
        }

        if ($row === null || $this->isExpiredSession((string) $row->last_seen_at, $now)) {
            $this->createSession($spaceId, $config, $parsed, $now, $nowSql);
            $sessionId = (int) $this->session->get('plg_tracking.session_id', 0);
            $pageIndex = 1;
        } else {
            $pageIndex = $this->updateSession($spaceId, $row, $config, $parsed, $now, $nowSql);
            // updateSession peut recréer la session si la ligne a disparu :
            // relire l'identifiant réellement actif avant d'insérer la page.
            $sessionId = (int) $this->session->get('plg_tracking.session_id', 0);
        }

        $pageId = $this->insertPageView($spaceId, $sessionId, $pageIndex, $route, $nowSql);

        if ($pageId > 0 && (bool) $config['js_events_enabled'] && $parsed['is_bot'] === false) {
            $sessionKey = $this->session->get('plg_tracking.session_key', '');

            if (is_string($sessionKey) && preg_match('/^[a-f0-9]{64}$/D', $sessionKey) === 1) {
                $this->pageScriptContext = [
                    'session' => $sessionKey,
                    'page' => $pageId,
                    'scroll' => implode(',', $config['scroll_thresholds']),
                    'downloads' => (bool) $config['track_downloads'],
                    'outbound' => (bool) $config['track_outbound'],
                    'video' => (bool) $config['track_video'],
                    'respect_dnt' => (bool) ($config['respect_dnt'] ?? true),
                    'respect_gpc' => (bool) ($config['respect_gpc'] ?? true),
                ];
            }
        }
    }

    /** @return array<string, mixed>|null */
    public function getPageScriptContext(): ?array
    {
        return $this->pageScriptContext;
    }

    private function isExpiredSession(string $lastSeenAt, DateTimeImmutable $now): bool
    {
        $timestamp = $this->sqlTimestamp($lastSeenAt);

        return $timestamp <= 0 || $now->getTimestamp() - $timestamp > self::SESSION_IDLE_SECONDS;
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $parsed
     */
    private function createSession(
        int $spaceId,
        array $config,
        array $parsed,
        DateTimeImmutable $now,
        string $nowSql,
    ): void {
        $visitorId = $this->resolveVisitorId($spaceId, (bool) $config['visitor_cookie_enabled'], (bool) $parsed['is_bot']);
        $sessionKey = bin2hex(random_bytes(32));
        $traffic = (new TrafficSource(
            $this->header('Referer'),
            $this->request->host,
            $this->request->query,
        ))->analyze();

        $userId = $this->session->getUserId();
        $loggedIn = $userId !== null;
        if ($loggedIn) {
            $this->session->set('plg_tracking.has_been_logged', true);
        }

        $hasBeenLogged = $loggedIn || (bool) $this->session->get('plg_tracking.has_been_logged', false);
        $storedUserId = $loggedIn && (bool) $config['store_user_id'] ? $userId : null;

        // L'IP complète sert au lookup géographique pendant la requête, puis
        // seule la valeur anonymisée est écrite en base.
        $rawIp = (new ClientIpResolver())->resolve($this->request, $config);
        $ip = (new IpAnonymizer())->anonymize($rawIp ?? '', (bool) $config['anonymize_ip']);

        $geo = [];
        if ((bool) $config['geo_enabled'] && $rawIp !== null) {
            $geo = $this->trackingGeoIp->lookup($rawIp, (string) $config['geo_detail']);
        }

        $score = (new ScoreCalculator())->calculate($config, [
            'page_count' => 1,
            'duration_sec' => 0,
            'elapsed_sec' => 0,
            'traffic_source' => $traffic['traffic_source'],
            'country_code' => $geo['country_code'] ?? null,
            'referrer_host' => $traffic['referrer_host'],
            'is_bot' => $parsed['is_bot'],
            'device_type' => $parsed['device_type'],
            'bot_group' => $parsed['bot_group'],
        ]);

        $acceptLanguage = $this->header('Accept-Language');
        $browserLanguage = mb_substr(trim((string) (explode(',', $acceptLanguage)[0])), 0, 10);
        $socialIds = (bool) $config['store_social_ids'];

        $this->db->execute(
            'INSERT INTO tracking_sessions (
                space_id, visitor_id, session_key, started_at, last_seen_at, page_count, duration_sec,
                score, score_details, is_bot, bot_name, bot_type, bot_group,
                browser, browser_version, os, os_version, device_type, device_brand,
                user_status, has_been_logged, user_id, ip,
                country_code, country_name, region, city, latitude, longitude,
                browser_language,
                traffic_source, social_network, search_engine,
                utm_source, utm_medium, utm_campaign, utm_content, utm_term,
                referrer_host, fbclid, gclid
            ) VALUES (
                %, %, %, %, %, 1, 0,
                %, %, %, %, %, %,
                %, %, %, %, %, %,
                %, %, %, %,
                %, %, %, %, %, %,
                %,
                %, %, %,
                %, %, %, %, %,
                %, %, %
            )',
            [
                $spaceId,
                $visitorId,
                $sessionKey,
                $nowSql,
                $nowSql,
                $score['score'],
                $score['details'],
                $parsed['is_bot'] ? 1 : 0,
                $parsed['bot_name'],
                $parsed['bot_type'],
                $parsed['bot_group'],
                $parsed['browser'],
                $parsed['browser_version'],
                $parsed['os'],
                $parsed['os_version'],
                $parsed['device_type'],
                $parsed['device_brand'],
                $loggedIn ? 'logged_in' : 'guest',
                $hasBeenLogged ? 1 : 0,
                $storedUserId,
                $ip,
                $geo['country_code'] ?? null,
                $geo['country_name'] ?? null,
                $geo['region'] ?? null,
                $geo['city'] ?? null,
                $geo['latitude'] ?? null,
                $geo['longitude'] ?? null,
                $browserLanguage !== '' ? $browserLanguage : null,
                $traffic['traffic_source'],
                $traffic['social_network'],
                $traffic['search_engine'],
                $traffic['utm_source'] !== '' ? mb_substr($traffic['utm_source'], 0, 100) : null,
                $traffic['utm_medium'] !== '' ? mb_substr($traffic['utm_medium'], 0, 100) : null,
                $traffic['utm_campaign'] !== '' ? mb_substr($traffic['utm_campaign'], 0, 100) : null,
                $traffic['utm_content'] !== '' ? mb_substr($traffic['utm_content'], 0, 100) : null,
                $traffic['utm_term'] !== '' ? mb_substr($traffic['utm_term'], 0, 100) : null,
                $traffic['referrer_host'] !== '' ? mb_substr($traffic['referrer_host'], 0, 191) : null,
                $socialIds && $traffic['fbclid'] !== '' ? mb_substr($traffic['fbclid'], 0, 255) : null,
                $socialIds && $traffic['gclid'] !== '' ? mb_substr($traffic['gclid'], 0, 255) : null,
            ],
        );

        $sessionId = $this->db->getLastInsertId();

        $this->session->set('plg_tracking.session_id', $sessionId);
        $this->session->set('plg_tracking.session_key', $sessionKey);
        $this->session->set('plg_tracking.space_id', $spaceId);
        $this->session->set('plg_tracking.page_count', 1);
    }

    /**
     * @param object $row
     * @param array<string, mixed> $config
     * @param array<string, mixed> $parsed
     */
    private function updateSession(
        int $spaceId,
        object $row,
        array $config,
        array $parsed,
        DateTimeImmutable $now,
        string $nowSql,
    ): int {
        $pageCount = (int) $row->page_count + 1;
        $startedAt = $this->sqlTimestamp((string) $row->started_at);
        $elapsed = $startedAt > 0 ? max(0, $now->getTimestamp() - $startedAt) : 0;

        $userId = $this->session->getUserId();
        $loggedIn = $userId !== null;
        if ($loggedIn) {
            $this->session->set('plg_tracking.has_been_logged', true);
        }

        $hasBeenLogged = $loggedIn || (bool) $row->has_been_logged || (bool) $this->session->get('plg_tracking.has_been_logged', false);

        $score = (new ScoreCalculator())->calculate($config, [
            'page_count' => $pageCount,
            'duration_sec' => (int) $row->duration_sec,
            'elapsed_sec' => $elapsed,
            'traffic_source' => (string) $row->traffic_source,
            'country_code' => $row->country_code,
            'referrer_host' => $row->referrer_host,
            'is_bot' => (bool) $row->is_bot,
            'device_type' => (string) $row->device_type,
            'bot_group' => $row->bot_group,
        ]);

        $sql = 'UPDATE tracking_sessions
                SET last_seen_at = %, page_count = %, score = %, score_details = %,
                    user_status = %, has_been_logged = %';
        $values = [
            $nowSql,
            $pageCount,
            $score['score'],
            $score['details'],
            $loggedIn ? 'logged_in' : 'guest',
            $hasBeenLogged ? 1 : 0,
        ];

        if ((bool) $config['store_user_id']) {
            $sql .= ', user_id = %';
            $values[] = $loggedIn ? $userId : null;
        }

        $sql .= ' WHERE id = % AND space_id = %';
        $values[] = (int) $row->id;
        $values[] = $spaceId;

        $affected = $this->db->execute($sql, $values);
        if ($affected === 0) {
            // La ligne a disparu entre la lecture et l'écriture (purge ou
            // suppression concurrente) : une nouvelle session est créée.
            $this->session->remove('plg_tracking.session_id');
            $this->createSession($spaceId, $config, $parsed, $now, $nowSql);

            return 1;
        }

        $this->session->set('plg_tracking.page_count', $pageCount);

        return $pageCount;
    }

    private function insertPageView(int $spaceId, int $sessionId, int $pageIndex, Route $route, string $nowSql): int
    {
        $path = trim((string) $this->request->path);
        if ($path === '') {
            $path = '/';
        }

        $language = $this->coreServices->languages()->locale();
        $language = is_string($language) ? mb_substr($language, 0, 10) : null;

        $this->db->execute(
            'INSERT INTO tracking_pageviews (space_id, session_id, page_index, visited_at, route_name, path, language)
             VALUES (%, %, %, %, %, %, %)',
            [
                $spaceId,
                $sessionId,
                $pageIndex,
                $nowSql,
                mb_substr($route->name, 0, 100),
                mb_substr($path, 0, 500),
                $language,
            ],
        );

        return $this->db->getLastInsertId();
    }

    private function resolveVisitorId(int $spaceId, bool $cookieEnabled, bool $isBot): string
    {
        $cookieName = 'ty_vid_' . $spaceId;

        if ($cookieEnabled) {
            $value = $this->request->cookie($cookieName);
            if (is_string($value) && preg_match('/^[a-f0-9]{32}$/D', $value) === 1) {
                $this->session->set('plg_tracking.visitor_id', $value);

                return $value;
            }

            $value = bin2hex(random_bytes(16));
            if (!$isBot) {
                $this->setCookie($cookieName, $value, time() + self::VISITOR_COOKIE_SECONDS);
            }

            return $value;
        }

        $value = $this->session->get('plg_tracking.visitor_id');
        if (is_string($value) && preg_match('/^[a-f0-9]{32}$/D', $value) === 1) {
            return $value;
        }

        $value = bin2hex(random_bytes(16));
        $this->session->set('plg_tracking.visitor_id', $value);

        return $value;
    }

    private function setCookie(string $name, string $value, int $expires): void
    {
        setcookie($name, $value, [
            'expires' => $expires,
            'path' => '/',
            'secure' => $this->request->is_https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    private function header(string $name): string
    {
        $value = $this->request->header($name, '');

        return is_string($value) ? $value : '';
    }

    private function cookie(string $name): string
    {
        $value = $this->request->cookie($name, '');

        return is_string($value) ? $value : '';
    }

    private function sqlTimestamp(string $value): int
    {
        $date = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $value, new DateTimeZone('UTC'));

        return $date instanceof DateTimeImmutable ? $date->getTimestamp() : 0;
    }
}
