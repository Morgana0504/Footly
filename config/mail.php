<?php

declare(strict_types=1);

$rutaLocal = __DIR__ . '/mail.local.php';

$configuracionLocal = file_exists($rutaLocal)
    ? require $rutaLocal
    : [];

$configuracionLocal = is_array($configuracionLocal)
    ? $configuracionLocal
    : [];

return [
    'host' => getenv('MAIL_HOST') ?: ($configuracionLocal['host'] ?? 'smtp.gmail.com'),

    'port' => (int) (getenv('MAIL_PORT') ?: ($configuracionLocal['port'] ?? 587)),

    'encryption' => getenv('MAIL_ENCRYPTION') ?: ($configuracionLocal['encryption'] ?? 'tls'),

    'username' => getenv('MAIL_USERNAME') ?: ($configuracionLocal['username'] ?? ''),

    'password' => getenv('MAIL_PASSWORD') ?: ($configuracionLocal['password'] ?? ''),

    'from_email' => getenv('MAIL_FROM_EMAIL') ?: ($configuracionLocal['from_email'] ?? ''),

    'from_name' => getenv('MAIL_FROM_NAME') ?: ($configuracionLocal['from_name'] ?? 'Footly')
];