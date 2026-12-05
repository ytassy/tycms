<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Tracking\UserAgent;

/**
 * Lecture minimaliste du User-Agent.
 *
 * Aucune bibliothèque externe ni appel réseau : les signatures sont ordonnées
 * de la plus précise à la plus générale, puis une expression de repli couvre
 * les clients automatisés courants. La catégorie `bot_group` sert à filtrer
 * les visites dans les futurs jeux de données.
 */
final class UserAgentParser
{
    private string $ua;
    private bool $botParsed = false;
    /** @var array{name: string, type: string, group: string}|null */
    private ?array $botInfo = null;

    /** Les signatures les plus précises doivent précéder celles de la même famille. */
    private const BOT_SIGNATURES = [
        // Recherche IA et récupération à la demande.
        ['OAI-SearchBot', 'OAI-SearchBot (OpenAI)', 'ai_search', 'ai'],
        ['Claude-SearchBot', 'Claude-SearchBot (Anthropic)', 'ai_search', 'ai'],
        ['PerplexityBot', 'PerplexityBot', 'ai_search', 'ai'],
        ['ChatGPT-User', 'ChatGPT-User (OpenAI)', 'ai_fetch', 'ai'],
        ['Claude-User', 'Claude-User (Anthropic)', 'ai_fetch', 'ai'],
        ['Perplexity-User', 'Perplexity-User', 'ai_fetch', 'ai'],
        ['Google-CloudVertexBot', 'Google-CloudVertexBot', 'ai_fetch', 'ai'],

        // Collecte pour les modèles IA.
        ['GPTBot', 'GPTBot (OpenAI)', 'ai_training', 'ai'],
        ['ClaudeBot', 'ClaudeBot (Anthropic)', 'ai_training', 'ai'],
        ['anthropic-ai', 'anthropic-ai (Anthropic)', 'ai_training', 'ai'],

        // Moteurs de recherche classiques.
        ['Googlebot-Image', 'Googlebot-Image', 'search', 'search'],
        ['Googlebot-Video', 'Googlebot-Video', 'search', 'search'],
        ['Googlebot', 'Googlebot', 'search', 'search'],
        ['Storebot-Google', 'Storebot-Google', 'search', 'search'],
        ['Bingbot', 'Bingbot', 'search', 'search'],
        ['BingPreview', 'BingPreview', 'search', 'search'],
        ['DuckDuckBot', 'DuckDuckBot', 'search', 'search'],
        ['YandexBot', 'YandexBot', 'search', 'search'],
        ['Baiduspider', 'Baiduspider', 'search', 'search'],
        ['PetalBot', 'PetalBot', 'search', 'search'],
        ['Qwantify', 'Qwantify', 'search', 'search'],
        ['Exabot', 'Exabot', 'search', 'search'],
        ['MojeekBot', 'MojeekBot', 'search', 'search'],
        ['Applebot', 'Applebot', 'search', 'search'],
        ['Slurp', 'Yahoo Slurp', 'search', 'search'],

        // Aperçus de liens sur les réseaux et messageries.
        ['facebookexternalhit', 'Facebook', 'social_preview', 'social'],
        ['Facebot', 'Facebot (Meta)', 'social_preview', 'social'],
        ['Twitterbot', 'Twitterbot', 'social_preview', 'social'],
        ['LinkedInBot', 'LinkedInBot', 'social_preview', 'social'],
        ['Pinterestbot', 'Pinterestbot', 'social_preview', 'social'],
        ['Pinterest', 'Pinterest', 'social_preview', 'social'],
        ['Slackbot-LinkExpanding', 'Slackbot-LinkExpanding', 'social_preview', 'social'],
        ['Discordbot', 'Discordbot', 'social_preview', 'social'],
        ['TelegramBot', 'TelegramBot', 'social_preview', 'social'],
        ['WhatsApp', 'WhatsApp', 'social_preview', 'social'],

        // Analyse SEO.
        ['AhrefsSiteAudit', 'AhrefsSiteAudit', 'seo', 'seo'],
        ['AhrefsBot', 'AhrefsBot', 'seo', 'seo'],
        ['SemrushBot', 'SemrushBot', 'seo', 'seo'],
        ['SiteAuditBot', 'SiteAuditBot (Semrush)', 'seo', 'seo'],
        ['MJ12bot', 'MJ12bot', 'seo', 'seo'],
        ['DotBot', 'DotBot', 'seo', 'seo'],
        ['Screaming Frog SEO Spider', 'Screaming Frog SEO Spider', 'seo', 'seo'],
        ['BLEXBot', 'BLEXBot', 'seo', 'seo'],

        // Corpus et archives : CCBot n'est pas exclusivement un robot IA.
        ['CCBot', 'CCBot (Common Crawl)', 'archive', 'archive'],
        ['ia_archiver', 'Internet Archive', 'archive', 'archive'],
        ['archive.org_bot', 'Internet Archive', 'archive', 'archive'],

        // Robots déclarés dont le rôle ne correspond pas aux groupes précédents.
        ['OAI-AdsBot', 'OAI-AdsBot (OpenAI)', 'other', 'other'],
        ['AdsBot-Google', 'AdsBot-Google', 'other', 'other'],
        ['Google-InspectionTool', 'Google-InspectionTool', 'other', 'other'],
        ['GoogleOther', 'GoogleOther', 'other', 'other'],
        ['Bytespider', 'Bytespider', 'other', 'other'],
        ['Amazonbot', 'Amazonbot', 'other', 'other'],
        ['Meta-ExternalAgent', 'Meta-ExternalAgent', 'other', 'other'],
        ['Meta-ExternalFetcher', 'Meta-ExternalFetcher', 'other', 'other'],
        ['UptimeRobot', 'UptimeRobot', 'other', 'other'],
        ['Pingdom', 'Pingdom', 'other', 'other'],
    ];

    public function __construct(string $ua)
    {
        $this->ua = $ua;
    }

    /**
     * @return array{
     *     browser: string,
     *     browser_version: string,
     *     os: string,
     *     os_version: string,
     *     device_type: string,
     *     device_brand: string,
     *     is_bot: bool,
     *     bot_name: ?string,
     *     bot_type: ?string,
     *     bot_group: ?string
     * }
     */
    public function parse(): array
    {
        $bot = $this->getBotInfo();

        return [
            'browser' => $this->getBrowser(),
            'browser_version' => $this->getBrowserVersion(),
            'os' => $this->getOS(),
            'os_version' => $this->getOSVersion(),
            'device_type' => $this->getDeviceType(),
            'device_brand' => $this->getDeviceBrand(),
            'is_bot' => $bot !== null,
            'bot_name' => $bot['name'] ?? null,
            'bot_type' => $bot['type'] ?? null,
            'bot_group' => $bot['group'] ?? null,
        ];
    }

    public function isBot(): bool
    {
        return $this->getBotInfo() !== null;
    }

    /** @return array{name: string, type: string, group: string}|null */
    private function getBotInfo(): ?array
    {
        if ($this->botParsed) {
            return $this->botInfo;
        }

        $this->botParsed = true;

        foreach (self::BOT_SIGNATURES as [$signature, $name, $type, $group]) {
            if (stripos($this->ua, $signature) !== false) {
                return $this->botInfo = ['name' => $name, 'type' => $type, 'group' => $group];
            }
        }

        if (preg_match(
            '/(?:bot|crawler|spider|headlesschrome|phantomjs|lighthouse|python-requests|curl\/|wget\/|scrapy\/|go-http-client\/)/i',
            $this->ua,
        ) === 1) {
            return $this->botInfo = ['name' => 'Autre robot', 'type' => 'other', 'group' => 'other'];
        }

        return null;
    }

    private function getBrowser(): string
    {
        $map = [
            'Edg/' => 'Edge',
            'OPR/' => 'Opera',
            'SamsungBrowser' => 'Samsung Browser',
            'Chrome' => 'Chrome',
            'CriOS' => 'Chrome',
            'Firefox' => 'Firefox',
            'FxiOS' => 'Firefox',
            'Safari' => 'Safari',
            'MSIE' => 'IE',
            'Trident' => 'IE',
        ];

        foreach ($map as $signature => $name) {
            if (stripos($this->ua, $signature) !== false) {
                return $name;
            }
        }

        return 'Unknown';
    }

    private function getBrowserVersion(): string
    {
        $patterns = [
            'Edg/' => 'Edg\/([\d.]+)',
            'OPR/' => 'OPR\/([\d.]+)',
            'SamsungBrowser' => 'SamsungBrowser\/([\d.]+)',
            'Chrome' => 'Chrome\/([\d.]+)',
            'CriOS' => 'CriOS\/([\d.]+)',
            'Firefox' => 'Firefox\/([\d.]+)',
            'FxiOS' => 'FxiOS\/([\d.]+)',
            'Safari' => 'Version\/([\d.]+)',
            'MSIE' => 'MSIE ([\d.]+)',
        ];

        foreach ($patterns as $signature => $regex) {
            if (stripos($this->ua, $signature) !== false && preg_match('/' . $regex . '/', $this->ua, $matches) === 1) {
                return $matches[1];
            }
        }

        return '';
    }

    private function getOS(): string
    {
        $map = [
            'Windows NT' => 'Windows',
            'Macintosh' => 'macOS',
            'iPhone' => 'iOS',
            'iPad' => 'iPadOS',
            'Android' => 'Android',
            'CrOS' => 'ChromeOS',
            'Linux' => 'Linux',
        ];

        foreach ($map as $signature => $name) {
            if (str_contains($this->ua, $signature)) {
                return $name;
            }
        }

        return 'Unknown';
    }

    private function getOSVersion(): string
    {
        if (preg_match('/Windows NT ([\d.]+)/', $this->ua, $matches) === 1) {
            return ['10.0' => '10/11', '6.3' => '8.1', '6.1' => '7', '5.1' => 'XP'][$matches[1]] ?? $matches[1];
        }

        if (preg_match('/Android ([\d.]+)/', $this->ua, $matches) === 1) {
            return $matches[1];
        }

        if (preg_match('/OS ([\d_]+) like Mac/', $this->ua, $matches) === 1) {
            return str_replace('_', '.', $matches[1]);
        }

        if (preg_match('/Mac OS X ([\d_]+)/', $this->ua, $matches) === 1) {
            return str_replace('_', '.', $matches[1]);
        }

        return '';
    }

    private function getDeviceType(): string
    {
        if ($this->isBot()) {
            return 'bot';
        }

        if (preg_match('/iPad|tablet|Kindle/i', $this->ua) === 1) {
            return 'tablet';
        }

        // Un Android sans « Mobile » est une tablette ; avec « Mobile », un téléphone.
        if (stripos($this->ua, 'Android') !== false && stripos($this->ua, 'Mobile') === false) {
            return 'tablet';
        }

        if (preg_match('/Mobile|Android|iPhone|iPod|BlackBerry|IEMobile/i', $this->ua) === 1) {
            return 'mobile';
        }

        return 'desktop';
    }

    private function getDeviceBrand(): string
    {
        $brands = [
            'iPhone|iPad|iPod|Macintosh' => 'Apple',
            'Samsung' => 'Samsung',
            'SM-' => 'Samsung',
            'GT-' => 'Samsung',
            'Huawei|HUAWEI' => 'Huawei',
            'Xiaomi|MI ' => 'Xiaomi',
            'OnePlus' => 'OnePlus',
            'Nokia' => 'Nokia',
            'Sony' => 'Sony',
            'Motorola|moto' => 'Motorola',
        ];

        foreach ($brands as $pattern => $brand) {
            if (preg_match('/' . $pattern . '/i', $this->ua) === 1) {
                return $brand;
            }
        }

        return '';
    }
}
