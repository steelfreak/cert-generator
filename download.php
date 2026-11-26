<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';

$certId = trim((string) ($_GET['cert'] ?? ''));
$inline = isset($_GET['inline']) && $_GET['inline'] === '1';

if ($certId === '' || !preg_match('/^[A-Za-z0-9_-]{4,40}$/', $certId)) {
    http_response_code(400);
    exit('Invalid certificate identifier.');
}

$stmt = $pdo->prepare('SELECT cert_id, image_path FROM issued_certificates WHERE cert_id = :cert_id LIMIT 1');
$stmt->execute([':cert_id' => $certId]);
$cert = $stmt->fetch();

if (!$cert) {
    http_response_code(404);
    exit('Certificate not found.');
}

$baseStorage = realpath(__DIR__ . '/storage/certs');
$fullPath = realpath(__DIR__ . '/' . ltrim((string) $cert['image_path'], '/'));

if ($baseStorage === false || $fullPath === false || strpos($fullPath, $baseStorage . DIRECTORY_SEPARATOR) !== 0 || !is_file($fullPath)) {
    http_response_code(404);
    exit('Certificate file is missing on server.');
}

if (!$inline) {
    $incStmt = $pdo->prepare('UPDATE issued_certificates SET download_count = download_count + 1 WHERE cert_id = :cert_id');
    $incStmt->execute([':cert_id' => $certId]);
}

$safeName = preg_replace('/[^A-Za-z0-9_-]/', '', $certId) . '.png';
header('Content-Type: image/png');
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $safeName . '"');
header('Content-Length: ' . (string) filesize($fullPath));

readfile($fullPath);
exit;