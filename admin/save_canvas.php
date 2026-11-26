<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/csrf.php';

require_admin($pdo);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect_to('admin/events.php');
}

if (!verify_csrf_token((string) ($_POST['csrf_token'] ?? ''))) {
    http_response_code(400);
    exit('Invalid CSRF token.');
}

$eventId = (int) ($_POST['event_id'] ?? 0);
$rawJson = (string) ($_POST['template_config_json'] ?? '');

if ($eventId <= 0 || $rawJson === '') {
    redirect_to('admin/events.php');
}

$decoded = json_decode($rawJson, true);
if (!is_array($decoded) || !is_array($decoded['canvas'] ?? null) || !is_array($decoded['fields'] ?? null)) {
    http_response_code(422);
    exit('Invalid template configuration JSON.');
}

$allowedFonts = [
    'assets/fonts/DejaVuSans-Bold.ttf',
    'assets/fonts/DejaVuSans.ttf',
    'assets/fonts/PlayfairDisplay-Bold.ttf',
];
$fontFile = (string) ($decoded['canvas']['font_file'] ?? 'assets/fonts/DejaVuSans-Bold.ttf');
if (!in_array($fontFile, $allowedFonts, true)) {
    $fontFile = 'assets/fonts/DejaVuSans-Bold.ttf';
}

$bgColor = (string) ($decoded['canvas']['bg_color'] ?? '#ffffff');
if (!preg_match('/^#[0-9a-fA-F]{6}$/', $bgColor)) {
    $bgColor = '#ffffff';
}

$allowedFields = ['fullname', 'profile_role', 'event_name', 'cert_body', 'organizer', 'issue_date', 'cert_id'];
$allowedAligns = ['left', 'center', 'right'];
$cleanFields = [];

foreach ($allowedFields as $key) {
    $f = is_array($decoded['fields'][$key] ?? null) ? $decoded['fields'][$key] : [];
    $xPct = max(0.0, min(100.0, (float) ($f['x_pct'] ?? 50.0)));
    $yPct = max(0.0, min(100.0, (float) ($f['y_pct'] ?? 50.0)));
    $size = max(8, min(200, (int) ($f['size'] ?? 20)));
    $color = (string) ($f['color'] ?? '#000000');
    if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
        $color = '#000000';
    }
    $align = (string) ($f['align'] ?? 'center');
    if (!in_array($align, $allowedAligns, true)) {
        $align = 'center';
    }

    $cleanFields[$key] = [
        'x_pct' => round($xPct, 2),
        'y_pct' => round($yPct, 2),
        'size' => $size,
        'color' => strtolower($color),
        'align' => $align,
    ];
}

$sanitizedConfig = [
    'canvas' => [
        'width' => max(400, min(5000, (int) ($decoded['canvas']['width'] ?? 1600))),
        'height' => max(300, min(5000, (int) ($decoded['canvas']['height'] ?? 1131))),
        'bg_color' => strtolower($bgColor),
        'font_file' => $fontFile,
    ],
    'fields' => $cleanFields,
];

$encodedConfig = json_encode($sanitizedConfig, JSON_UNESCAPED_SLASHES);
if ($encodedConfig === false) {
    http_response_code(500);
    exit('Failed to encode template configuration.');
}

$upd = $pdo->prepare('UPDATE events SET template_config = :cfg WHERE id = :id');
$upd->execute([
    ':cfg' => $encodedConfig,
    ':id' => $eventId,
]);

redirect_to('admin/canvas_builder.php?event_id=' . $eventId . '&saved=1');