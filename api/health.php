<?php
/**
 * Health check used by the chat widget to decide whether to show "Online".
 * It never calls the AI (no cost): it checks configuration and the database.
 */
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/lib/Assistant.php';
boot_api(false);

$configured = is_configured();
$database = false;
if ($configured) {
    try {
        db()->query('SELECT 1 FROM chat_conversations LIMIT 1');
        $database = true;
    } catch (Throwable $e) {
        app_log('health', 'Database check failed: ' . $e->getMessage());
    }
}

json_response([
    'ok' => true,
    'service' => 'portfolio-api',
    'database' => $database,
    'ai' => $configured && $database && PortfolioAssistant::isConfigured(),
    'mail' => $configured && Mailer::enabled(),
]);
