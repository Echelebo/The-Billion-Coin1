<?php
function notify_email(string $to, string $subject, string $message): bool {
    global $config;
    $mail = $config['mail'] ?? [];
    $from = $mail['from'] ?? ($mail['admin_email'] ?? 'no-reply@example.invalid');
    if (!filter_var($to, FILTER_VALIDATE_EMAIL) || !filter_var($from, FILTER_VALIDATE_EMAIL)) return false;
    $headers = "From: " . $from . "\r\n" . "Reply-To: " . $from . "\r\n" . "Content-Type: text/plain; charset=UTF-8\r\n";
    return @mail($to, $subject, $message, $headers);
}
function notify_admin(string $subject, string $message): bool {
    global $config;
    $to = $config['mail']['admin_email'] ?? '';
    return $to ? notify_email($to, $subject, $message) : false;
}
