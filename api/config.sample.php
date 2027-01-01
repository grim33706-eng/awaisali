<?php
/**
 * Portfolio API configuration.
 *
 * Copy this file to "config.php" in the same folder and fill in real values.
 * config.php is listed in .gitignore and blocked by .htaccess: never commit it.
 */
return [
    'app' => [
        // Random 64-character string used to hash visitor IPs. Generate one with:
        //   php -r "echo bin2hex(random_bytes(32));"
        'secret' => 'change-me-to-a-long-random-string',
        'timezone' => 'Asia/Karachi',
        // Sites allowed to call this API from the browser. Needed only when the
        // portfolio page and the API live on different domains, e.g. the page on
        // GitHub Pages and the API on a PHP host. No trailing slash.
        'allowed_origins' => [
            'https://grim33706-eng.github.io',
        ],
        // Set true only if the host sits behind a proxy/CDN that sets X-Forwarded-For.
        'trust_proxy' => false,
    ],

    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'portfolio',
        'user' => 'root',
        'pass' => '',
    ],

    'ai' => [
        // Create a key in the Claude Console (console.anthropic.com → API Keys).
        // It is only read here, server-side; it is never sent to the browser.
        'api_key' => '',
        'model' => 'claude-opus-5-5',
        'effort' => 'medium',          // low | medium | high: depth vs. speed and cost
        'max_tokens' => 16000,
        'max_tool_rounds' => 6,
    ],

    'chat' => [
        'rate_limit' => 12,            // messages per window per visitor IP
        'rate_window' => 300,          // seconds
        'daily_limit' => 120,          // messages per visitor IP per day
        'max_turns' => 50,             // visitor messages per conversation
        'max_inquiries_per_day' => 3,  // confirmed inquiries per visitor IP per day
        'retention_days' => 60,        // conversations older than this are deleted (0 = keep)
    ],

    // Email notifications for inquiries and contact messages (PHPMailer over SMTP).
    // For Gmail, use an App Password (Google Account → Security → App passwords).
    'mail' => [
        'enabled' => false,
        'host' => 'smtp.gmail.com',
        'port' => 587,
        'encryption' => 'tls',         // tls | ssl | none
        'username' => '',
        'password' => '',
        'from_address' => '',
        'from_name' => 'Portfolio Assistant',
        'admin_address' => 'engineerawaius@gmail.com', // receives notifications
    ],
];
