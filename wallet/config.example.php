<?php
// Copy to config.php and enter your database credentials.
// Keep config.php outside public web access where your hosting allows it.
return [
    'db' => [
        'host' => 'localhost',
        'name' => 'YOUR_DATABASE',
        'user' => 'YOUR_DB_USER',
        'pass' => 'YOUR_DB_PASSWORD',
        'charset' => 'utf8mb4',
    ],
    'app_name' => 'TBC Account',
    'base_url' => '', // e.g. https://example.com/portal (no trailing slash)
    'mail' => [
        'admin_email' => 'admin@example.com',
        'from' => 'no-reply@example.com', // configure a sender authorized by your hosting provider
    ],
];
