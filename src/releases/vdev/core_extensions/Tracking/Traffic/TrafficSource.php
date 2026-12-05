<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Tracking\Traffic;

/**
 * Classification de la source d'une session.
 *
 * Le référent complet n'est pas conservé : seul son hôte sert à la
 * classification et au stockage. Les UTM et les identifiants publicitaires
 * viennent de la requête, jamais d'un champ construit par le navigateur en
 * dehors de l'URL.
 */
final class TrafficSource
{
    private string $referrerHost;
    private string $currentHost;
    /** @var array<string, mixed> */
    private array $query;

    /**
     * @param array<string, mixed> $query
     */
    public function __construct(string $referrer, string $currentHost, array $query)
    {
        $this->referrerHost = self::host($referrer);
        $this->currentHost = strtolower(trim($currentHost));
        $this->query = $query;
    }

    /**
     * @return array{
     *     referrer_host: string,
     *     utm_source: string,
     *     utm_medium: string,
     *     utm_campaign: string,
     *     utm_content: string,
     *     utm_term: string,
     *     fbclid: string,
     *     gclid: string,
     *     traffic_source: string,
     *     social_network: ?string,
     *     search_engine: ?string
     * }
     */
    public function analyze(): array
    {
        $utm = $this->utm();
        $social = $this->detectSocial($utm);
        $search = $this->detectSearch();

        return [
            'referrer_host' => $this->referrerHost,
            'utm_source' => $utm['utm_source'],
            'utm_medium' => $utm['utm_medium'],
            'utm_campaign' => $utm['utm_campaign'],
            'utm_content' => $utm['utm_content'],
            'utm_term' => $utm['utm_term'],
            'fbclid' => $utm['fbclid'],
            'gclid' => $utm['gclid'],
            'traffic_source' => $this->classify($utm, $social, $search),
            'social_network' => $social,
            'search_engine' => $search,
        ];
    }

    /** @return array<string, string> */
    private function utm(): array
    {
        $read = function (string $name): string {
            $value = $this->query[$name] ?? '';

            return is_scalar($value) ? trim((string) $value) : '';
        };

        return [
            'utm_source' => $read('utm_source'),
            'utm_medium' => $read('utm_medium'),
            'utm_campaign' => $read('utm_campaign'),
            'utm_content' => $read('utm_content'),
            'utm_term' => $read('utm_term'),
            'fbclid' => $read('fbclid'),
            'gclid' => $read('gclid'),
        ];
    }

    /**
     * @param array<string, string> $utm
     */
    private function detectSocial(array $utm): ?string
    {
        if ($utm['fbclid'] !== '') {
            return 'facebook';
        }

        $domains = [
            'facebook.com' => 'facebook',
            'l.facebook.com' => 'facebook',
            'instagram.com' => 'instagram',
            'linkedin.com' => 'linkedin',
            'twitter.com' => 'twitter',
            'x.com' => 'twitter',
            'tiktok.com' => 'tiktok',
            'youtube.com' => 'youtube',
            'youtu.be' => 'youtube',
            'pinterest.com' => 'pinterest',
            'reddit.com' => 'reddit',
            't.me' => 'telegram',
        ];

        $utmSource = strtolower($utm['utm_source']);
        foreach ($domains as $domain => $network) {
            if ($utmSource !== '' && str_contains($utmSource, $network)) {
                return $network;
            }
        }

        foreach ($domains as $domain => $network) {
            if (self::hostMatches($this->referrerHost, $domain)) {
                return $network;
            }
        }

        return null;
    }

    private function detectSearch(): ?string
    {
        $gclid = $this->query['gclid'] ?? '';
        if (is_scalar($gclid) && trim((string) $gclid) !== '') {
            return 'google';
        }

        $engines = [
            'google.com' => 'google',
            'google.fr' => 'google',
            'bing.com' => 'bing',
            'yahoo.com' => 'yahoo',
            'duckduckgo.com' => 'duckduckgo',
            'ecosia.org' => 'ecosia',
            'qwant.com' => 'qwant',
            'yandex.com' => 'yandex',
            'yandex.ru' => 'yandex',
        ];

        foreach ($engines as $domain => $engine) {
            if (self::hostMatches($this->referrerHost, $domain)) {
                return $engine;
            }
        }

        return null;
    }

    /**
     * @param array<string, string> $utm
     */
    private function classify(array $utm, ?string $social, ?string $search): string
    {
        $medium = strtolower($utm['utm_medium']);

        if ($medium !== '') {
            if (in_array($medium, ['cpc', 'ppc', 'paid', 'paid_social', 'cpm', 'display'], true)) {
                return 'paid';
            }

            if (in_array($medium, ['email', 'newsletter', 'mail'], true)) {
                return 'email';
            }

            if (in_array($medium, ['social', 'social-network', 'social_media'], true)) {
                return 'social';
            }
        }

        if ($social !== null) {
            return 'social';
        }

        if ($search !== null) {
            return $utm['gclid'] !== '' ? 'paid' : 'organic';
        }

        if ($this->referrerHost === '') {
            return 'direct';
        }

        if ($this->isInternal()) {
            return 'internal';
        }

        return 'referral';
    }

    private function isInternal(): bool
    {
        if ($this->currentHost === '' || $this->referrerHost === '') {
            return false;
        }

        return $this->referrerHost === $this->currentHost
            || str_ends_with($this->referrerHost, '.' . $this->currentHost);
    }

    /** Comparaison d'hôte exacte ou de sous-domaine, sans faux positif de chaîne. */
    private static function hostMatches(string $host, string $domain): bool
    {
        if ($host === '' || $domain === '') {
            return false;
        }

        $domain = ltrim(strtolower($domain), '.');

        return $host === $domain || str_ends_with($host, '.' . $domain);
    }

    private static function host(string $referrer): string
    {
        if ($referrer === '') {
            return '';
        }

        $host = parse_url($referrer, PHP_URL_HOST);

        return is_string($host) ? strtolower(trim($host)) : '';
    }
}
