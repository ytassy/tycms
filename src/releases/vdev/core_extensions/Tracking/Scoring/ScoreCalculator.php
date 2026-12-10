<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Tracking\Scoring;

/**
 * Calcul du score de pertinence d'une session.
 *
 * Le score est volontairement déterministe et lisible : base, bonus, pénalités
 * fixes de rafale, puis règles conditionnelles déclarées en configuration. Il
 * n'est jamais un contrôle de sécurité et ne doit pas servir à autoriser ou
 * refuser une requête.
 */
final class ScoreCalculator
{
    /**
     * @param array<string, mixed> $config Configuration normalisée du Space.
     * @param array<string, mixed> $signals Signaux de la session.
     * @return array{score: int, details: array<string, mixed>}
     */
    public function calculate(array $config, array $signals): array
    {
        $isBot = (bool) ($signals['is_bot'] ?? false);

        // Un robot reste identifiable par is_bot ; son score est indépendant des
        // règles éditoriales pour ne pas mélanger les deux filtres.
        if ($isBot) {
            $score = $this->clamp((int) ($config['score_bot'] ?? 0));

            return ['score' => $score, 'details' => ['bot' => $score]];
        }

        $pageCount = max(1, (int) ($signals['page_count'] ?? 1));
        $duration = max(0, (int) ($signals['duration_sec'] ?? 0));
        $elapsed = max(0, (int) ($signals['elapsed_sec'] ?? 0));
        $source = (string) ($signals['traffic_source'] ?? 'unknown');
        $country = strtoupper(trim((string) ($signals['country_code'] ?? '')));
        $referrerHost = strtolower(trim((string) ($signals['referrer_host'] ?? '')));

        $details = ['base' => (int) $config['score_base']];
        $score = (int) $config['score_base'];

        // ── Signaux positifs ────────────────────────────────────────────────
        if ((int) $config['score_duration_bonus'] !== 0
            && $duration >= (int) $config['score_duration_good_sec']) {
            $points = (int) $config['score_duration_bonus'];
            $details['duration'] = $points;
            $score += $points;
        }

        if ((int) $config['score_pages_bonus'] !== 0
            && $pageCount >= (int) $config['score_pages_good']) {
            $points = (int) $config['score_pages_bonus'];
            $details['pages'] = $points;
            $score += $points;
        }

        if ((int) $config['score_pages_very_good_bonus'] !== 0
            && $pageCount >= (int) $config['score_pages_very_good']) {
            $points = (int) $config['score_pages_very_good_bonus'];
            $details['pages_very_good'] = $points;
            $score += $points;
        }

        $sourcePoints = (int) ($config['score_source_points'][$source] ?? 0);
        if ($sourcePoints !== 0) {
            $details['source'] = $sourcePoints;
            $score += $sourcePoints;
        }

        $countryPoints = $country !== '' ? (int) ($config['score_country_points'][$country] ?? 0) : 0;
        if ($countryPoints !== 0) {
            $details['country'] = $countryPoints;
            $score += $countryPoints;
        }

        // ── Signaux négatifs éditoriaux ─────────────────────────────────────
        if ($pageCount === 1) {
            if ($duration === 0 && (int) $config['score_single_page_zero_penalty'] !== 0) {
                $points = -(int) $config['score_single_page_zero_penalty'];
                $details['single_page_zero'] = $points;
                $score += $points;
            } elseif ($duration > 0
                && $duration < (int) $config['score_single_page_short_sec']
                && (int) $config['score_single_page_short_penalty'] !== 0) {
                $points = -(int) $config['score_single_page_short_penalty'];
                $details['single_page_short'] = $points;
                $score += $points;
            }
        }

        // Comme l'ancien score, un pays inconnu n'est pas pénalisé : la liste
        // d'exemption ne s'applique qu'à un pays réellement détecté.
        if ($referrerHost === ''
            && $pageCount === 1
            && $country !== ''
            && !in_array($country, $config['score_no_referrer_exempt'], true)
            && (int) $config['score_no_referrer_penalty'] !== 0) {
            $points = -(int) $config['score_no_referrer_penalty'];
            $details['no_referrer'] = $points;
            $score += $points;
        }

        // ── Règles techniques anti-rafale ───────────────────────────────────
        $burst = 0;
        if ($pageCount > 3 && $elapsed < 10) {
            $burst -= 30;
        }
        if ($pageCount > 9 && $elapsed < 15) {
            $burst -= 50;
        }
        if ($pageCount > 9 && $elapsed < $pageCount * 2) {
            $burst -= 20;
        }
        if ($pageCount > 200 && $elapsed < $pageCount * 15) {
            $burst -= 70;
        }
        if ($pageCount > 400 && $elapsed < $pageCount * 60) {
            $burst -= 70;
        }
        if ($pageCount > 200 && $duration > 5 && $duration < $pageCount * 5) {
            $burst -= 70;
        }
        if ($burst !== 0) {
            $details['burst'] = $burst;
            $score += $burst;
        }

        // ── Règles conditionnelles de la configuration ─────────────────────
        $rulePoints = [];
        foreach ($config['score_rules'] as $rule) {
            if (!$this->matches($rule['if'], $signals)) {
                continue;
            }

            $points = (int) $rule['points'];
            $label = (string) ($rule['label'] ?? 'rule');
            $rulePoints[$label] = ($rulePoints[$label] ?? 0) + $points;
            $score += $points;
        }

        if ($rulePoints !== []) {
            $details['rules'] = $rulePoints;
        }

        return ['score' => $this->clamp($score), 'details' => $details];
    }

    /**
     * @param array<string, array<string, mixed>> $conditions
     * @param array<string, mixed> $signals
     */
    private function matches(array $conditions, array $signals): bool
    {
        foreach ($conditions as $field => $operators) {
            $actual = $this->signal($field, $signals);
            foreach ($operators as $operator => $expected) {
                if (!$this->compare($field, (string) $operator, $actual, $expected)) {
                    return false;
                }
            }
        }

        return true;
    }

    /** @param array<string, mixed> $signals */
    private function signal(string $field, array $signals): mixed
    {
        $value = $signals[$field] ?? null;

        return match ($field) {
            'page_count', 'duration_sec', 'elapsed_sec' => (int) $value,
            'is_bot' => (bool) $value,
            'country_code' => strtoupper(trim((string) $value)),
            'referrer_host' => strtolower(trim((string) $value)),
            'traffic_source', 'device_type', 'bot_group' => (string) $value,
            default => $value,
        };
    }

    private function compare(string $field, string $operator, mixed $actual, mixed $expected): bool
    {
        if ($operator === 'empty') {
            return $this->isEmpty($actual);
        }
        if ($operator === 'not_empty') {
            return !$this->isEmpty($actual);
        }

        if ($operator === 'in' || $operator === 'not_in') {
            $found = false;
            foreach ((array) $expected as $candidate) {
                if ($this->equals($field, $actual, $candidate)) {
                    $found = true;
                    break;
                }
            }

            return $operator === 'in' ? $found : !$found;
        }

        if (in_array($operator, ['gt', 'gte', 'lt', 'lte'], true)) {
            $left = (int) $actual;
            $right = (int) $expected;

            return match ($operator) {
                'gt' => $left > $right,
                'gte' => $left >= $right,
                'lt' => $left < $right,
                'lte' => $left <= $right,
            };
        }

        $equal = $this->equals($field, $actual, $expected);

        return $operator === 'neq' ? !$equal : $equal;
    }

    private function equals(string $field, mixed $actual, mixed $expected): bool
    {
        if ($field === 'is_bot') {
            return (bool) $actual === (bool) $expected;
        }

        if (in_array($field, ['page_count', 'duration_sec', 'elapsed_sec'], true)) {
            return (int) $actual === (int) $expected;
        }

        return (string) $actual === (string) $expected;
    }

    private function isEmpty(mixed $value): bool
    {
        return $value === null || $value === '' || $value === false || $value === 0 || $value === '0';
    }

    private function clamp(int $score): int
    {
        return max(0, min(100, $score));
    }
}
