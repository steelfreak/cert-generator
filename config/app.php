<?php
declare(strict_types=1);

date_default_timezone_set('Africa/Kampala');

$appConfig = [
    'app_name' => 'CertPortal',
    'base_url' => 'http://localhost/cert-generator',
    'default_canvas' => [
        'width' => 1600,
        'height' => 1131,
        'bg_color' => '#ffffff',
        'font_file' => 'assets/fonts/DejaVuSans-Bold.ttf',
    ],
    'paths' => [
        'root' => realpath(__DIR__ . '/..') ?: (__DIR__ . '/..'),
        'backgrounds' => (realpath(__DIR__ . '/..') ?: (__DIR__ . '/..')) . '/storage/backgrounds',
        'certs' => (realpath(__DIR__ . '/..') ?: (__DIR__ . '/..')) . '/storage/certs',
        'fonts' => (realpath(__DIR__ . '/..') ?: (__DIR__ . '/..')) . '/assets/fonts',
    ],
];

if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function app_url(string $path = ''): string
{
    global $appConfig;
    $base = rtrim((string) ($appConfig['base_url'] ?? ''), '/');
    $clean = ltrim($path, '/');
    return $clean === '' ? $base : $base . '/' . $clean;
}

function redirect_to(string $path): never
{
    $target = preg_match('#^https?://#i', $path) ? $path : app_url($path);
    header('Location: ' . $target);
    exit;
}