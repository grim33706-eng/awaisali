<?php
/**
 * Deterministic project time estimator. The ranges live in
 * data/knowledge.json → estimation, so the AI never makes numbers up:
 * it classifies the project and this class does the arithmetic.
 * The browser's offline mode (assets/chat-widget.js) mirrors this logic.
 */
declare(strict_types=1);

final class EstimateException extends InvalidArgumentException {}

final class Estimator
{
    public const COMPLEXITIES = ['simple', 'medium', 'complex'];

    /**
     * @param array{category:string, complexity:string, project_name?:string,
     *   admin_dashboard?:bool, ai_features?:bool, payment_integration?:bool,
     *   multilingual?:bool, third_party_integrations?:array, key_features?:array} $input
     */
    public static function estimate(array $input): array
    {
        $rules = Knowledge::all()['estimation'];
        $categoryKey = (string) ($input['category'] ?? '');
        $complexity = (string) ($input['complexity'] ?? '');

        $category = $rules['categories'][$categoryKey] ?? null;
        if ($category === null) {
            throw new EstimateException('Unknown category. Use one of: ' . implode(', ', array_keys($rules['categories'])));
        }
        if (!in_array($complexity, self::COMPLEXITIES, true)) {
            throw new EstimateException('Complexity must be simple, medium or complex.');
        }

        [$min, $max] = $category['weeks'][$complexity];
        $included = $category['included'] ?? [];
        $extrasApplied = [];

        foreach (['admin_dashboard', 'ai_features', 'payment_integration', 'multilingual'] as $flag) {
            if (!empty($input[$flag]) && !in_array($flag, $included, true) && isset($rules['extras'][$flag])) {
                $extra = $rules['extras'][$flag];
                $min += $extra['weeks'][0];
                $max += $extra['weeks'][1];
                $extrasApplied[] = $extra['label'];
            }
        }

        $integrations = array_values(array_filter(array_map(
            static fn ($v) => clean_text($v, 60),
            is_array($input['third_party_integrations'] ?? null) ? $input['third_party_integrations'] : []
        )));
        if ($integrations) {
            $extra = $rules['extras']['third_party_integration'];
            $count = min(count($integrations), (int) ($extra['max_count'] ?? 4));
            $min += $extra['weeks'][0] * $count;
            $max += $extra['weeks'][1] * $count;
            $extrasApplied[] = $extra['label'] . ' × ' . $count . ' (' . implode(', ', array_slice($integrations, 0, $count)) . ')';
        }

        $min = self::roundHalf($min);
        $max = max($min, self::roundHalf($max));
        $hasIntegrations = $integrations || !empty($input['ai_features']) || !empty($input['payment_integration'])
            || in_array('ai_features', $included, true);

        return [
            'project' => clean_text($input['project_name'] ?? '', 80) ?: $category['label'],
            'category' => $categoryKey,
            'category_label' => $category['label'],
            'complexity' => $complexity,
            'complexity_description' => $rules['complexity_levels'][$complexity] ?? '',
            'total_weeks' => [$min, $max],
            'total_label' => self::weeksLabel($min, $max),
            'phases' => self::phases($rules, $min, $max, $hasIntegrations),
            'suggested_technologies' => $category['tech'],
            'typical_features' => $category['typical_features'],
            'requested_features' => array_values(array_slice(array_filter(array_map(
                static fn ($v) => clean_text($v, 80),
                is_array($input['key_features'] ?? null) ? $input['key_features'] : []
            )), 0, 12)),
            'extras_included' => $extrasApplied,
            'suggested_extras' => $category['suggested_extras'] ?? [],
            'disclaimer' => $rules['disclaimer'],
        ];
    }

    /** Public list of categories for the estimate endpoint. */
    public static function categories(): array
    {
        $out = [];
        foreach (Knowledge::all()['estimation']['categories'] as $key => $c) {
            $out[] = ['key' => $key, 'label' => $c['label'], 'weeks' => $c['weeks']];
        }
        return $out;
    }

    private static function phases(array $rules, float $min, float $max, bool $hasIntegrations): array
    {
        $days = (int) ($rules['working_days_per_week'] ?? 5);
        $phases = array_values(array_filter(
            $rules['phases'],
            static fn ($p) => empty($p['only_if_integrations']) || $hasIntegrations
        ));
        $totalShare = array_sum(array_column($phases, 'share')) ?: 1;

        return array_map(static function ($p) use ($min, $max, $days, $totalShare) {
            $share = $p['share'] / $totalShare;
            $lo = max(1, (int) round($min * $days * $share));
            $hi = max($lo, (int) ceil($max * $days * $share));
            return ['label' => $p['label'], 'days' => [$lo, $hi], 'days_label' => $lo === $hi ? ($lo === 1 ? '1 day' : "$lo days") : "$lo to $hi days"];
        }, $phases);
    }

    private static function roundHalf(float $v): float
    {
        return round($v * 2) / 2;
    }

    private static function weeksLabel(float $min, float $max): string
    {
        $fmt = static fn (float $w) => rtrim(rtrim(number_format($w, 1), '0'), '.');
        if ($max <= 1 && $min < 1) {
            return 'about ' . (int) round($min * 5) . ' to ' . (int) round($max * 5) . ' working days';
        }
        return $min === $max
            ? 'about ' . $fmt($min) . ' week' . ($min == 1.0 ? '' : 's')
            : $fmt($min) . ' to ' . $fmt($max) . ' weeks';
    }
}
