<?php
/**
 * Project estimate endpoint (no AI involved: pure rules from knowledge.json).
 *
 *   GET                  → list of categories and complexity levels
 *   POST {"category", "complexity", "admin_dashboard"?, "ai_features"?,
 *         "payment_integration"?, "multilingual"?, "third_party_integrations"?: [],
 *         "key_features"?: [], "project_name"?}
 *                        → estimate with total range and phase breakdown
 */
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
boot_api(false); // works without config.php: it only reads knowledge.json

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    json_response([
        'ok' => true,
        'categories' => Estimator::categories(),
        'complexity_levels' => Knowledge::all()['estimation']['complexity_levels'],
    ]);
}

require_method('POST');
$input = read_json();
foreach (['admin_dashboard', 'ai_features', 'payment_integration', 'multilingual'] as $flag) {
    $input[$flag] = filter_var($input[$flag] ?? false, FILTER_VALIDATE_BOOLEAN);
}

try {
    json_response(['ok' => true, 'estimate' => Estimator::estimate($input)]);
} catch (EstimateException $e) {
    json_error($e->getMessage(), 422);
}
