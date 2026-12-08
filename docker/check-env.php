<?php

declare(strict_types=1);

// This runs before Laravel boots in every application container.
$required = [
    'APP_NAME', 'APP_ENV', 'APP_KEY', 'APP_URL', 'PLATFORM_DOMAIN',
    'DB_CONNECTION', 'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD',
    'SESSION_DRIVER', 'CACHE_STORE', 'QUEUE_CONNECTION', 'MAIL_MAILER', 'MAIL_FROM_ADDRESS',
];

$errors = [];
foreach ($required as $name) {
    $value = trim((string) getenv($name));
    if ($value === '' || strtolower($value) === 'null' || preg_match('/^(change.?me|your.?|example)/i', $value)) {
        $errors[] = "$name is missing or still a placeholder";
    }
}

$key = (string) getenv('APP_KEY');
if (! str_starts_with($key, 'base64:') || strlen((string) base64_decode(substr($key, 7), true)) !== 32) {
    $errors[] = 'APP_KEY must be base64: followed by 32 random bytes (base64 encoded)';
}

foreach (['APP_ENV' => 'local', 'DB_CONNECTION' => 'pgsql', 'DB_HOST' => 'db', 'DB_PORT' => '5432', 'PLATFORM_DOMAIN' => 'localhost'] as $name => $expected) {
    if (getenv($name) !== $expected) {
        $errors[] = "$name must be $expected for this local Compose setup";
    }
}

$url = (string) getenv('APP_URL');
try {
    $urlHost = parse_url($url, PHP_URL_HOST);
    $urlPort = parse_url($url, PHP_URL_PORT) ?: 80;
    $urlScheme = parse_url($url, PHP_URL_SCHEME);
} catch (ValueError) {
    $urlHost = null;
    $urlPort = null;
    $urlScheme = null;
}
$hostPort = (int) (getenv('HOST_HTTP_PORT') ?: 8000);
if ($urlScheme !== 'http' || $urlHost !== 'localhost' || $urlPort !== $hostPort) {
    $errors[] = 'APP_URL must be http://localhost:HOST_HTTP_PORT (matching the mapped web port)';
}

if (getenv('MAIL_MAILER') === 'smtp') {
    foreach (['MAIL_HOST', 'MAIL_PORT', 'MAIL_USERNAME', 'MAIL_PASSWORD'] as $name) {
        if (trim((string) getenv($name)) === '') {
            $errors[] = "$name is required when MAIL_MAILER=smtp";
        }
    }
}

if ($errors !== []) {
    fwrite(STDERR, "Docker environment check failed:\n - ".implode("\n - ", array_unique($errors))."\nEdit .env.docker, then run docker compose --env-file .env.docker up --build again.\n");
    exit(1);
}

fwrite(STDOUT, "Docker environment check passed.\n");
