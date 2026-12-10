<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Tracking;

use InvalidArgumentException;

/**
 * Contrat de configuration du suivi d'audience.
 *
 * Les valeurs sont stockées dans la table `config`, par Space. Le formulaire
 * générique travaille avec des textes (listes, cartes de points, règles JSON)
 * tandis que le métier lit des tableaux normalisés. Cette classe est l'unique
 * passage entre les deux formes : elle valide les bornes et refuse les règles
 * inconnues avant qu'elles n'atteignent le calculateur de score.
 */
final class Configuration
{
    /** Le Space racine porte les réglages d'installation, dont la clé MaxMind. */
    public const ROOT_SPACE_ID = 1;

    /** Usage stable de chiffrement de la clé de licence ; ne pas le changer. */
    public const MAXMIND_LICENSE_PURPOSE = 'tracking:maxmind:license:v1';

    /** Champs réservés à ROOT sur le Space racine. */
    public const MAXMIND_FIELDS = [
        'maxmind_account_id',
        'maxmind_license_key',
        'maxmind_auto_update',
        'maxmind_update_interval_days',
    ];

    /** Sources de trafic reconnues. */
    public const SOURCES = ['direct', 'organic', 'social', 'paid', 'email', 'referral', 'internal', 'unknown'];

    /** Niveaux de détail géographique. */
    public const GEO_DETAILS = ['country', 'region', 'city'];

    /** Sources possibles de l'adresse IP client. */
    public const IP_SOURCES = ['remote', 'cloudflare', 'x_forwarded_for'];

    /** Champs utilisables dans les règles conditionnelles du score. */
    public const RULE_FIELDS = [
        'country_code' => 'string',
        'page_count' => 'int',
        'duration_sec' => 'int',
        'elapsed_sec' => 'int',
        'traffic_source' => 'string',
        'referrer_host' => 'string',
        'is_bot' => 'bool',
        'device_type' => 'string',
        'bot_group' => 'string',
    ];

    /** Opérateurs acceptés dans une condition. */
    public const RULE_OPERATORS = ['eq', 'neq', 'in', 'not_in', 'gt', 'gte', 'lt', 'lte', 'empty', 'not_empty'];

    /** Seuils de profondeur de scroll par défaut. */
    public const DEFAULT_SCROLL_THRESHOLDS = [25, 50, 75, 100];

    /** Préfixes de chemins ignorés par défaut : administration et routes techniques. */
    public const DEFAULT_IGNORE_PATHS = [
        '/administrator',
        '/password-reset',
        '/sso',
        '/tracking',
        '/api',
        '/cron',
        '/queue-worker',
    ];

    /** Points par source de trafic, dans l'ordre d'affichage du formulaire. */
    public const DEFAULT_SOURCE_POINTS = [
        'direct' => 5,
        'organic' => 10,
        'social' => 0,
        'paid' => 0,
        'email' => 10,
        'referral' => 7,
        'internal' => 0,
        'unknown' => 0,
    ];

    /**
     * Points par pays, repris de l'ancien score pour conserver le réglage connu.
     *
     * @var array<string, int>
     */
    public const DEFAULT_COUNTRY_POINTS = [
        'FR' => 15,
        'MC' => 15,
        'LU' => 15,
        'CH' => 8,
        'BE' => 8,
        'CA' => 8,
        'MA' => 8,
        'DZ' => 8,
        'TN' => 8,
        'SN' => 8,
        'US' => -20,
        'CN' => -25,
        'IN' => -25,
        'RU' => -25,
        'UA' => -25,
        'BR' => -25,
        'VN' => -25,
        'ID' => -25,
        'PK' => -25,
        'BD' => -25,
        'SG' => -25,
        'DE' => -25,
        'FI' => -25,
        'CZ' => -25,
        'IE' => -25,
    ];

    /** Pays pour lesquels une page unique sans référent n'est pas pénalisée. */
    public const DEFAULT_NO_REFERRER_EXEMPT = ['FR', 'CH', 'BE', 'CA', 'LU', 'MC'];

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return [
            'enabled' => false,
            'retention_days' => 365,
            'bot_retention_days' => 90,
            'store_bots' => true,
            'ignore_paths' => self::DEFAULT_IGNORE_PATHS,

            'visitor_cookie_enabled' => false,
            'anonymize_ip' => true,
            'respect_dnt' => true,
            'respect_gpc' => true,
            'ip_source' => 'remote',
            'trusted_proxies' => [],
            'store_user_id' => false,
            'store_social_ids' => false,
            'js_events_enabled' => true,
            'scroll_thresholds' => [25, 50, 75, 100],
            'track_downloads' => true,
            'track_outbound' => false,
            'track_video' => false,
            'geo_enabled' => true,
            'geo_detail' => 'country',

            'score_base' => 50,
            'score_duration_good_sec' => 30,
            'score_duration_bonus' => 10,
            'score_pages_good' => 2,
            'score_pages_bonus' => 10,
            'score_pages_very_good' => 4,
            'score_pages_very_good_bonus' => 5,
            'score_source_points' => self::DEFAULT_SOURCE_POINTS,
            'score_country_points' => self::DEFAULT_COUNTRY_POINTS,
            'score_single_page_short_sec' => 5,
            'score_single_page_short_penalty' => 20,
            'score_single_page_zero_penalty' => 30,
            'score_no_referrer_penalty' => 10,
            'score_no_referrer_exempt' => self::DEFAULT_NO_REFERRER_EXEMPT,
            'score_bot' => 0,
            'score_rules' => [],
            'score_purge_below' => 0,
            'score_purge_after_days' => 3,

            'maxmind_account_id' => '',
            'maxmind_license_key' => '',
            'maxmind_auto_update' => true,
            'maxmind_update_interval_days' => 7,
        ];
    }

    /**
     * Valeurs initiales du formulaire générique.
     *
     * Les cartes et les règles restent des textes : le formulaire déclaratif ne
     * sait pas éditer un objet, et la conversion est faite à l'enregistrement.
     *
     * @return array<string, mixed>
     */
    public static function formDefaults(): array
    {
        $defaults = self::defaults();
        $defaults['ignore_paths'] = implode("\n", self::DEFAULT_IGNORE_PATHS);
        $defaults['trusted_proxies'] = '';
        $defaults['scroll_thresholds'] = implode(',', self::DEFAULT_SCROLL_THRESHOLDS);
        $defaults['score_source_points'] = self::sourcePointsToText(self::DEFAULT_SOURCE_POINTS);
        $defaults['score_country_points'] = self::countryPointsToText(self::DEFAULT_COUNTRY_POINTS);
        $defaults['score_no_referrer_exempt'] = implode("\n", self::DEFAULT_NO_REFERRER_EXEMPT);
        $defaults['score_rules'] = '[]';

        return $defaults;
    }

    /**
     * Valide et normalise une configuration lue ou soumise.
     *
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    public static function normalize(array $values): array
    {
        $defaults = self::defaults();

        $result = [
            'enabled' => self::toBool($values['enabled'] ?? $defaults['enabled'], 'enabled'),
            'retention_days' => self::toInt($values['retention_days'] ?? $defaults['retention_days'], 'retention_days', 0, 3650),
            'bot_retention_days' => self::toInt($values['bot_retention_days'] ?? $defaults['bot_retention_days'], 'bot_retention_days', 0, 3650),
            'store_bots' => self::toBool($values['store_bots'] ?? $defaults['store_bots'], 'store_bots'),
            'ignore_paths' => self::normalizeIgnorePaths($values['ignore_paths'] ?? $defaults['ignore_paths']),

            'visitor_cookie_enabled' => self::toBool($values['visitor_cookie_enabled'] ?? $defaults['visitor_cookie_enabled'], 'visitor_cookie_enabled'),
            'anonymize_ip' => self::toBool($values['anonymize_ip'] ?? $defaults['anonymize_ip'], 'anonymize_ip'),
            'respect_dnt' => self::toBool($values['respect_dnt'] ?? $defaults['respect_dnt'], 'respect_dnt'),
            'respect_gpc' => self::toBool($values['respect_gpc'] ?? $defaults['respect_gpc'], 'respect_gpc'),
            'ip_source' => self::toEnum($values['ip_source'] ?? $defaults['ip_source'], 'ip_source', self::IP_SOURCES),
            'trusted_proxies' => self::normalizeTrustedProxies($values['trusted_proxies'] ?? $defaults['trusted_proxies']),
            'store_user_id' => self::toBool($values['store_user_id'] ?? $defaults['store_user_id'], 'store_user_id'),
            'store_social_ids' => self::toBool($values['store_social_ids'] ?? $defaults['store_social_ids'], 'store_social_ids'),
            'js_events_enabled' => self::toBool($values['js_events_enabled'] ?? $defaults['js_events_enabled'], 'js_events_enabled'),
            'scroll_thresholds' => self::normalizeScrollThresholds($values['scroll_thresholds'] ?? $defaults['scroll_thresholds']),
            'track_downloads' => self::toBool($values['track_downloads'] ?? $defaults['track_downloads'], 'track_downloads'),
            'track_outbound' => self::toBool($values['track_outbound'] ?? $defaults['track_outbound'], 'track_outbound'),
            'track_video' => self::toBool($values['track_video'] ?? $defaults['track_video'], 'track_video'),
            'geo_enabled' => self::toBool($values['geo_enabled'] ?? $defaults['geo_enabled'], 'geo_enabled'),
            'geo_detail' => self::toEnum($values['geo_detail'] ?? $defaults['geo_detail'], 'geo_detail', self::GEO_DETAILS),

            'score_base' => self::toInt($values['score_base'] ?? $defaults['score_base'], 'score_base', 0, 100),
            'score_duration_good_sec' => self::toInt($values['score_duration_good_sec'] ?? $defaults['score_duration_good_sec'], 'score_duration_good_sec', 0, 86400),
            'score_duration_bonus' => self::toInt($values['score_duration_bonus'] ?? $defaults['score_duration_bonus'], 'score_duration_bonus', 0, 100),
            'score_pages_good' => self::toInt($values['score_pages_good'] ?? $defaults['score_pages_good'], 'score_pages_good', 1, 100000),
            'score_pages_bonus' => self::toInt($values['score_pages_bonus'] ?? $defaults['score_pages_bonus'], 'score_pages_bonus', 0, 100),
            'score_pages_very_good' => self::toInt($values['score_pages_very_good'] ?? $defaults['score_pages_very_good'], 'score_pages_very_good', 1, 100000),
            'score_pages_very_good_bonus' => self::toInt($values['score_pages_very_good_bonus'] ?? $defaults['score_pages_very_good_bonus'], 'score_pages_very_good_bonus', 0, 100),
            'score_source_points' => self::normalizeSourcePoints($values['score_source_points'] ?? $defaults['score_source_points']),
            'score_country_points' => self::normalizeCountryPoints($values['score_country_points'] ?? $defaults['score_country_points']),
            'score_single_page_short_sec' => self::toInt($values['score_single_page_short_sec'] ?? $defaults['score_single_page_short_sec'], 'score_single_page_short_sec', 0, 86400),
            'score_single_page_short_penalty' => self::toInt($values['score_single_page_short_penalty'] ?? $defaults['score_single_page_short_penalty'], 'score_single_page_short_penalty', 0, 100),
            'score_single_page_zero_penalty' => self::toInt($values['score_single_page_zero_penalty'] ?? $defaults['score_single_page_zero_penalty'], 'score_single_page_zero_penalty', 0, 100),
            'score_no_referrer_penalty' => self::toInt($values['score_no_referrer_penalty'] ?? $defaults['score_no_referrer_penalty'], 'score_no_referrer_penalty', 0, 100),
            'score_no_referrer_exempt' => self::normalizeCountryCodes($values['score_no_referrer_exempt'] ?? $defaults['score_no_referrer_exempt'], 'score_no_referrer_exempt'),
            'score_bot' => self::toInt($values['score_bot'] ?? $defaults['score_bot'], 'score_bot', 0, 100),
            'score_rules' => self::normalizeRules($values['score_rules'] ?? $defaults['score_rules']),
            'score_purge_below' => self::toInt($values['score_purge_below'] ?? $defaults['score_purge_below'], 'score_purge_below', 0, 100),
            'score_purge_after_days' => self::toInt($values['score_purge_after_days'] ?? $defaults['score_purge_after_days'], 'score_purge_after_days', 1, 3650),

            'maxmind_account_id' => self::normalizeAccountId($values['maxmind_account_id'] ?? $defaults['maxmind_account_id']),
            'maxmind_license_key' => self::toString($values['maxmind_license_key'] ?? '', 'maxmind_license_key', 512),
            'maxmind_auto_update' => self::toBool($values['maxmind_auto_update'] ?? $defaults['maxmind_auto_update'], 'maxmind_auto_update'),
            'maxmind_update_interval_days' => self::toInt($values['maxmind_update_interval_days'] ?? $defaults['maxmind_update_interval_days'], 'maxmind_update_interval_days', 1, 365),
        ];

        return $result;
    }

    /**
     * Convertit la configuration normalisée en valeurs éditables par le formulaire.
     *
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    public static function toEditor(array $values): array
    {
        $config = self::normalize($values);
        $config['ignore_paths'] = implode("\n", $config['ignore_paths']);
        $config['trusted_proxies'] = implode("\n", $config['trusted_proxies']);
        $config['scroll_thresholds'] = implode(',', $config['scroll_thresholds']);
        $config['score_source_points'] = self::sourcePointsToText($config['score_source_points']);
        $config['score_country_points'] = self::countryPointsToText($config['score_country_points']);
        $config['score_no_referrer_exempt'] = implode("\n", $config['score_no_referrer_exempt']);
        $config['score_rules'] = self::rulesToText($config['score_rules']);

        // Le secret n'est jamais renvoyé au navigateur. Un champ vide conserve
        // la valeur déjà enregistrée lors d'un nouvel enregistrement.
        unset($config['maxmind_license_key']);

        return $config;
    }

    /** @param array<string, int> $points */
    public static function sourcePointsToText(array $points): string
    {
        $lines = [];
        foreach (self::SOURCES as $source) {
            $lines[] = $source . ':' . (int) ($points[$source] ?? 0);
        }

        return implode("\n", $lines);
    }

    /** @param array<string, int> $points */
    public static function countryPointsToText(array $points): string
    {
        ksort($points);
        $lines = [];
        foreach ($points as $country => $value) {
            $lines[] = $country . ':' . (int) $value;
        }

        return implode("\n", $lines);
    }

    /** @param list<array<string, mixed>> $rules */
    public static function rulesToText(array $rules): string
    {
        if ($rules === []) {
            return '[]';
        }

        return json_encode(
            $rules,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );
    }


    /**
     * Une liste d'IP ou de CIDR, un par ligne, pour X-Forwarded-For.
     *
     * Le préfixe 0 est refusé : il reviendrait à faire confiance à n'importe
     * quelle adresse et donc à accepter un en-tête X-Forwarded-For usurpé.
     *
     * @return list<string>
     */
    private static function normalizeTrustedProxies(mixed $value): array
    {
        $result = [];

        foreach (self::toLines($value) as $line) {
            if ($line === '') {
                continue;
            }

            $parts = explode('/', $line, 2);
            $ip = trim($parts[0]);
            $packed = $ip !== '' ? @inet_pton($ip) : false;
            if ($packed === false || filter_var($ip, FILTER_VALIDATE_IP) === false) {
                throw new InvalidArgumentException("Le proxy « {$line} » n'est pas une adresse IP ou un CIDR valide.");
            }

            $normalized = inet_ntop($packed);
            if (!is_string($normalized)) {
                throw new InvalidArgumentException("Le proxy « {$line} » n'est pas une adresse IP valide.");
            }

            if (isset($parts[1])) {
                $prefix = trim($parts[1]);
                $maximum = strlen($packed) === 4 ? 32 : 128;

                if (preg_match('/^\d{1,3}$/D', $prefix) !== 1) {
                    throw new InvalidArgumentException("Le préfixe du proxy « {$line} » est invalide.");
                }

                $prefix = (int) $prefix;
                if ($prefix < 1 || $prefix > $maximum) {
                    throw new InvalidArgumentException("Le préfixe du proxy « {$line} » doit être compris entre 1 et {$maximum}.");
                }

                $normalized .= '/' . $prefix;
            }

            $result[$normalized] = true;
        }

        if (count($result) > 100) {
            throw new InvalidArgumentException('La liste des proxys de confiance est limitée à 100 entrées.');
        }

        return array_keys($result);
    }


    /**
     * Seuils de scroll : entiers de 1 à 100, uniques et triés.
     *
     * @return list<int>
     */
    private static function normalizeScrollThresholds(mixed $value): array
    {
        if (is_string($value)) {
            $value = preg_split('/[\s,]+/', trim($value)) ?: [];
        }

        if (!is_array($value)) {
            throw new InvalidArgumentException('Les seuils de scroll doivent être une liste.');
        }

        $thresholds = [];
        foreach ($value as $item) {
            if ($item === '' || $item === null) {
                continue;
            }

            if (!is_int($item) && !(is_string($item) && preg_match('/^\d{1,3}$/D', trim($item)) === 1)) {
                throw new InvalidArgumentException('Chaque seuil de scroll doit être un entier.');
            }

            $threshold = (int) $item;
            if ($threshold < 1 || $threshold > 100) {
                throw new InvalidArgumentException('Chaque seuil de scroll doit être compris entre 1 et 100.');
            }

            $thresholds[$threshold] = true;
        }

        if (count($thresholds) > 20) {
            throw new InvalidArgumentException('Le nombre de seuils de scroll est limité à 20.');
        }

        $result = array_keys($thresholds);
        sort($result, SORT_NUMERIC);

        return $result;
    }

    /** @param mixed $value */
    private static function toBool(mixed $value, string $field): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        $converted = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($converted === null) {
            throw new InvalidArgumentException("La valeur de {$field} doit être un booléen.");
        }

        return $converted;
    }

    private static function toInt(mixed $value, string $field, int $minimum, int $maximum): int
    {
        if (is_int($value)) {
            $int = $value;
        } elseif (is_string($value) && preg_match('/^-?\d+$/D', trim($value)) === 1) {
            $int = (int) trim($value);
        } else {
            throw new InvalidArgumentException("La valeur de {$field} doit être un entier.");
        }

        if ($int < $minimum || $int > $maximum) {
            throw new InvalidArgumentException("La valeur de {$field} doit être comprise entre {$minimum} et {$maximum}.");
        }

        return $int;
    }

    private static function toString(mixed $value, string $field, int $maxLength): string
    {
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            throw new InvalidArgumentException("La valeur de {$field} doit être un texte.");
        }

        $text = trim((string) $value);
        if (mb_strlen($text) > $maxLength) {
            throw new InvalidArgumentException("La valeur de {$field} dépasse {$maxLength} caractères.");
        }

        return $text;
    }

    /** @param list<string> $allowed */
    private static function toEnum(mixed $value, string $field, array $allowed): string
    {
        $text = self::toString($value, $field, 32);
        if (!in_array($text, $allowed, true)) {
            throw new InvalidArgumentException("La valeur de {$field} n'est pas autorisée.");
        }

        return $text;
    }

    /**
     * Une liste de préfixes de chemins, une valeur par ligne.
     *
     * @return list<string>
     */
    private static function normalizeIgnorePaths(mixed $value): array
    {
        $paths = self::toLines($value);
        $result = [];

        foreach ($paths as $path) {
            if ($path === '') {
                continue;
            }

            if (!str_starts_with($path, '/') || strlen($path) > 100) {
                throw new InvalidArgumentException('Chaque chemin ignoré doit commencer par / et rester court.');
            }

            if (str_contains($path, '*') || str_contains($path, '..')) {
                throw new InvalidArgumentException('Les chemins ignorés acceptent des préfixes, sans joker ni remontée de dossier.');
            }

            $result[$path] = true;
        }

        if (count($result) > 100) {
            throw new InvalidArgumentException('Le nombre de chemins ignorés est limité à 100.');
        }

        return array_keys($result);
    }

    /**
     * Une carte `source:points`, une valeur par ligne.
     *
     * @return array<string, int>
     */
    private static function normalizeSourcePoints(mixed $value): array
    {
        $points = self::parsePointsMap($value, 'score_source_points');
        $result = [];
        foreach (self::SOURCES as $source) {
            $result[$source] = (int) ($points[$source] ?? 0);
        }

        foreach (array_keys($points) as $source) {
            if (!in_array($source, self::SOURCES, true)) {
                throw new InvalidArgumentException("La source de score inconnue « {$source} » n'est pas autorisée.");
            }
        }

        return $result;
    }

    /**
     * Une carte `pays:points`, une valeur par ligne.
     *
     * @return array<string, int>
     */
    private static function normalizeCountryPoints(mixed $value): array
    {
        $points = self::parsePointsMap($value, 'score_country_points');
        $result = [];

        foreach ($points as $country => $value) {
            $code = strtoupper($country);
            if (preg_match('/^[A-Z]{2}$/D', $code) !== 1) {
                throw new InvalidArgumentException("Le code pays « {$country} » doit contenir deux lettres.");
            }

            $result[$code] = (int) $value;
        }

        if (count($result) > 300) {
            throw new InvalidArgumentException('La carte des pays est limitée à 300 entrées.');
        }

        ksort($result);

        return $result;
    }

    /**
     * @return array<string, int>
     */
    private static function parsePointsMap(mixed $value, string $field): array
    {
        $map = [];

        if (is_object($value)) {
            $value = get_object_vars($value);
        }

        if (is_array($value)) {
            foreach ($value as $key => $points) {
                $key = trim((string) $key);
                if ($key === '') {
                    continue;
                }
                if (!is_int($points) && !(is_string($points) && preg_match('/^-?\d+$/D', trim($points)) === 1)) {
                    throw new InvalidArgumentException("Le score de {$key} dans {$field} doit être un entier.");
                }
                $points = (int) $points;
                if ($points < -100 || $points > 100) {
                    throw new InvalidArgumentException("Le score de {$key} dans {$field} doit être compris entre -100 et 100.");
                }
                $map[$key] = $points;
            }

            return $map;
        }

        foreach (self::toLines($value) as $line) {
            if ($line === '') {
                continue;
            }

            if (preg_match('/^([A-Za-z0-9_-]+)\s*:\s*(-?\d{1,3})$/D', $line, $matches) !== 1) {
                throw new InvalidArgumentException("Chaque ligne de {$field} doit avoir la forme clé:valeur.");
            }

            $points = (int) $matches[2];
            if ($points < -100 || $points > 100) {
                throw new InvalidArgumentException("Le score de {$matches[1]} dans {$field} doit être compris entre -100 et 100.");
            }
            $map[$matches[1]] = $points;
        }

        return $map;
    }

    /**
     * Liste de codes pays, séparés par des virgules ou des retours à la ligne.
     *
     * @return list<string>
     */
    private static function normalizeCountryCodes(mixed $value, string $field): array
    {
        $items = self::toLines($value, true);
        $result = [];

        foreach ($items as $item) {
            if ($item === '') {
                continue;
            }

            $code = strtoupper($item);
            if (preg_match('/^[A-Z]{2}$/D', $code) !== 1) {
                throw new InvalidArgumentException("Chaque pays de {$field} doit être un code à deux lettres.");
            }

            $result[$code] = true;
        }

        if (count($result) > 300) {
            throw new InvalidArgumentException("La liste {$field} est limitée à 300 pays.");
        }

        return array_keys($result);
    }

    private static function normalizeAccountId(mixed $value): string
    {
        $accountId = self::toString($value, 'maxmind_account_id', 32);
        if ($accountId !== '' && preg_match('/^\d{1,32}$/D', $accountId) !== 1) {
            throw new InvalidArgumentException("L'identifiant de compte MaxMind doit être numérique.");
        }

        return $accountId;
    }

    /**
     * Valide les règles conditionnelles du score.
     *
     * Les règles sont volontairement limitées à des champs, opérateurs et
     * valeurs connus : elles sont évaluées en PHP, jamais concaténées en SQL.
     *
     * @return list<array<string, mixed>>
     */
    private static function normalizeRules(mixed $value): array
    {
        if (is_string($value)) {
            $text = trim($value);
            if ($text === '') {
                return [];
            }

            $decoded = json_decode($text, true);
            if (!is_array($decoded) || json_last_error() !== JSON_ERROR_NONE) {
                throw new InvalidArgumentException('Les règles de score doivent être un tableau JSON valide.');
            }
            $value = $decoded;
        }

        if (is_object($value)) {
            $value = get_object_vars($value);
        }

        if (!is_array($value) || !array_is_list($value)) {
            throw new InvalidArgumentException('Les règles de score doivent être un tableau JSON.');
        }

        if (count($value) > 50) {
            throw new InvalidArgumentException('Le nombre de règles de score est limité à 50.');
        }

        $rules = [];
        $index = 0;

        foreach ($value as $rule) {
            $index++;

            if (is_object($rule)) {
                $rule = get_object_vars($rule);
            }

            if (!is_array($rule)) {
                throw new InvalidArgumentException("La règle de score {$index} doit être un objet.");
            }

            $unknownKeys = array_diff(array_keys($rule), ['if', 'points', 'label']);
            if ($unknownKeys !== []) {
                throw new InvalidArgumentException("La règle de score {$index} contient une propriété inconnue.");
            }

            $conditionsInput = $rule['if'] ?? null;
            if (is_object($conditionsInput)) {
                $conditionsInput = get_object_vars($conditionsInput);
            }

            if (!is_array($conditionsInput) || $conditionsInput === []) {
                throw new InvalidArgumentException("La règle de score {$index} doit déclarer des conditions.");
            }

            if (count($conditionsInput) > 10) {
                throw new InvalidArgumentException("La règle de score {$index} est limitée à 10 conditions.");
            }

            $conditions = [];
            foreach ($conditionsInput as $field => $operators) {
                if (!is_string($field) || !array_key_exists($field, self::RULE_FIELDS)) {
                    throw new InvalidArgumentException("La règle de score {$index} utilise un champ inconnu.");
                }

                if (is_object($operators)) {
                    $operators = get_object_vars($operators);
                }

                if (!is_array($operators) || $operators === []) {
                    throw new InvalidArgumentException("La condition {$field} de la règle {$index} doit contenir un opérateur.");
                }

                if (count($operators) > 3) {
                    throw new InvalidArgumentException("La condition {$field} de la règle {$index} est limitée à 3 opérateurs.");
                }

                $normalizedOperators = [];
                foreach ($operators as $operator => $expected) {
                    if (!is_string($operator) || !in_array($operator, self::RULE_OPERATORS, true)) {
                        throw new InvalidArgumentException("La règle de score {$index} utilise un opérateur inconnu.");
                    }

                    $normalizedOperators[$operator] = self::normalizeRuleValue(
                        $field,
                        $operator,
                        $expected,
                        $index,
                    );
                }

                $conditions[$field] = $normalizedOperators;
            }

            $points = $rule['points'] ?? null;
            if (!is_int($points) && !(is_string($points) && preg_match('/^-?\d+$/D', $points) === 1)) {
                throw new InvalidArgumentException("La règle de score {$index} doit définir des points entiers.");
            }
            $points = (int) $points;
            if ($points < -100 || $points > 100) {
                throw new InvalidArgumentException("Les points de la règle {$index} doivent être compris entre -100 et 100.");
            }

            $label = isset($rule['label']) ? self::toString($rule['label'], 'label', 100) : '';

            $rules[] = [
                'if' => $conditions,
                'points' => $points,
                'label' => $label !== '' ? $label : 'rule_' . $index,
            ];
        }

        return $rules;
    }

    private static function normalizeRuleValue(
        string $field,
        string $operator,
        mixed $expected,
        int $index,
    ): mixed {
        $type = self::RULE_FIELDS[$field];

        if ($operator === 'empty' || $operator === 'not_empty') {
            return null;
        }

        if (in_array($operator, ['gt', 'gte', 'lt', 'lte'], true) && $type !== 'int') {
            throw new InvalidArgumentException(
                "L'opérateur {$operator} de la règle {$index} n'est autorisé que sur un champ numérique."
            );
        }

        if ($operator === 'in' || $operator === 'not_in') {
            if (!is_array($expected) || $expected === [] || count($expected) > 50) {
                throw new InvalidArgumentException("L'opérateur {$operator} de la règle {$index} attend une liste non vide.");
            }

            $values = [];
            foreach ($expected as $item) {
                $values[] = self::normalizeRuleScalar($field, $type, $item, $index);
            }

            return array_values(array_unique($values, SORT_REGULAR));
        }

        return self::normalizeRuleScalar($field, $type, $expected, $index);
    }

    private static function normalizeRuleScalar(string $field, string $type, mixed $value, int $index): mixed
    {
        if ($type === 'int') {
            if (!is_int($value) && !(is_string($value) && preg_match('/^\d+$/D', trim($value)) === 1)) {
                throw new InvalidArgumentException("La condition {$field} de la règle {$index} attend un entier positif.");
            }
            $int = (int) $value;
            if ($int < 0) {
                throw new InvalidArgumentException("La condition {$field} de la règle {$index} attend un entier positif.");
            }

            return $int;
        }

        if ($type === 'bool') {
            if (!is_bool($value)) {
                throw new InvalidArgumentException("La condition {$field} de la règle {$index} attend un booléen.");
            }

            return $value;
        }

        if (!is_string($value)) {
            throw new InvalidArgumentException("La condition {$field} de la règle {$index} attend un texte.");
        }

        $text = trim($value);
        if (mb_strlen($text) > 191) {
            throw new InvalidArgumentException("La condition {$field} de la règle {$index} est trop longue.");
        }

        if ($field === 'country_code') {
            $text = strtoupper($text);
            if (preg_match('/^[A-Z]{2}$/D', $text) !== 1) {
                throw new InvalidArgumentException("La condition country_code de la règle {$index} attend deux lettres.");
            }
        }

        if ($field === 'traffic_source' && !in_array($text, self::SOURCES, true)) {
            throw new InvalidArgumentException("La condition traffic_source de la règle {$index} n'est pas une source connue.");
        }

        if ($field === 'device_type' && !in_array($text, ['desktop', 'mobile', 'tablet', 'bot', 'unknown'], true)) {
            throw new InvalidArgumentException("La condition device_type de la règle {$index} n'est pas un type connu.");
        }

        return $field === 'referrer_host' ? strtolower($text) : $text;
    }

    /**
     * Découpe un texte ou un tableau en lignes, avec les virgules facultatives.
     *
     * @return list<string>
     */
    private static function toLines(mixed $value, bool $allowComma = false): array
    {
        if (is_object($value)) {
            $value = array_values(get_object_vars($value));
        }

        if (is_array($value)) {
            $items = [];
            foreach ($value as $item) {
                if (!is_string($item) && !is_int($item) && !is_float($item)) {
                    throw new InvalidArgumentException('La liste contient une valeur invalide.');
                }
                $items[] = trim((string) $item);
            }

            return $items;
        }

        if (!is_string($value)) {
            throw new InvalidArgumentException('La valeur attendue est une liste de lignes.');
        }

        $value = trim($value);
        if ($value === '') {
            return [];
        }

        $pattern = $allowComma ? '/[\r\n,]+/' : '/\r\n|\r|\n/';
        $lines = preg_split($pattern, $value) ?: [];

        return array_map(static fn (string $line): string => trim($line), $lines);
    }
}
