<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';

/**
 * Converts a PNG file into a single-page PDF byte stream using PHP + GD only.
 *
 * @throws RuntimeException
 */
function pngFileToPdfBytes(string $pngPath, int $jpegQuality = 92): string
{
    if (!function_exists('imagecreatefrompng') || !function_exists('imagejpeg')) {
        throw new RuntimeException('PHP GD extension with PNG and JPEG support is required.');
    }

    $png = imagecreatefrompng($pngPath);
    if ($png === false) {
        throw new RuntimeException('Failed to read PNG image.');
    }

    $widthPx = imagesx($png);
    $heightPx = imagesy($png);

    $canvas = imagecreatetruecolor($widthPx, $heightPx);
    if ($canvas === false) {
        imagedestroy($png);
        throw new RuntimeException('Failed to allocate GD canvas.');
    }

    $white = imagecolorallocate($canvas, 255, 255, 255);
    imagefilledrectangle($canvas, 0, 0, $widthPx, $heightPx, $white);
    imagecopy($canvas, $png, 0, 0, 0, 0, $widthPx, $heightPx);
    imagedestroy($png);

    ob_start();
    imagejpeg($canvas, null, $jpegQuality);
    $jpgBytes = (string) ob_get_clean();
    imagedestroy($canvas);

    if ($jpgBytes === '') {
        throw new RuntimeException('Failed to encode JPEG stream.');
    }

    $pageWidthPt = round(($widthPx * 72) / 96, 2);
    $pageHeightPt = round(($heightPx * 72) / 96, 2);
    $jpgLength = strlen($jpgBytes);

    $contentStream = "q\n{$pageWidthPt} 0 0 {$pageHeightPt} 0 0 cm\n/Im0 Do\nQ\n";
    $contentLength = strlen($contentStream);

    $objects = [];
    $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";
    $objects[2] = "<< /Type /Pages /Kids [3 0 R] /Count 1 >>";
    $objects[3] = sprintf(
        "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /XObject << /Im0 4 0 R >> >> /Contents 5 0 R >>",
        $pageWidthPt,
        $pageHeightPt
    );
    $objects[4] = sprintf(
        "<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length %d >>\nstream\n%s\nendstream",
        $widthPx,
        $heightPx,
        $jpgLength,
        $jpgBytes
    );
    $objects[5] = sprintf(
        "<< /Length %d >>\nstream\n%sendstream",
        $contentLength,
        $contentStream
    );

    $pdf = "%PDF-1.4\n";
    $offsets = [0];

    for ($i = 1; $i <= 5; $i++) {
        $offsets[$i] = strlen($pdf);
        $pdf .= "{$i} 0 obj\n" . $objects[$i] . "\nendobj\n";
    }

    $xrefOffset = strlen($pdf);
    $pdf .= "xref\n0 6\n";
    $pdf .= "0000000000 65535 f \n";
    for ($i = 1; $i <= 5; $i++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
    }

    $pdf .= "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF\n";

    return $pdf;
}

$certId = trim((string) ($_GET['cert'] ?? ''));
$inline = isset($_GET['inline']) && $_GET['inline'] === '1';
$format = strtolower(trim((string) ($_GET['format'] ?? 'png')));

if (!in_array($format, ['png', 'jpg', 'jpeg', 'pdf'], true)) {
    http_response_code(400);
    exit('Unsupported download format.');
}

if ($format === 'jpeg') {
    $format = 'jpg';
}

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

$safeBase = preg_replace('/[^A-Za-z0-9_-]/', '', $certId) ?: 'certificate';
$disposition = $inline ? 'inline' : 'attachment';

if ($format === 'png') {
    header('Content-Type: image/png');
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: ' . $disposition . '; filename="' . $safeBase . '.png"');
    header('Content-Length: ' . (string) filesize($fullPath));
    readfile($fullPath);
    exit;
}

if ($format === 'jpg') {
    if (!function_exists('imagecreatefrompng') || !function_exists('imagejpeg')) {
        http_response_code(500);
        exit('PHP GD JPEG support is not enabled.');
    }

    $src = imagecreatefrompng($fullPath);
    if ($src === false) {
        http_response_code(500);
        exit('Failed to load certificate image.');
    }

    $w = imagesx($src);
    $h = imagesy($src);
    $dst = imagecreatetruecolor($w, $h);
    if ($dst === false) {
        imagedestroy($src);
        http_response_code(500);
        exit('Failed to allocate JPEG canvas.');
    }

    $white = imagecolorallocate($dst, 255, 255, 255);
    imagefilledrectangle($dst, 0, 0, $w, $h, $white);
    imagecopy($dst, $src, 0, 0, 0, 0, $w, $h);
    imagedestroy($src);

    ob_start();
    imagejpeg($dst, null, 92);
    $jpgBytes = (string) ob_get_clean();
    imagedestroy($dst);

    if ($jpgBytes === '') {
        http_response_code(500);
        exit('Failed to generate JPG image.');
    }

    header('Content-Type: image/jpeg');
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: ' . $disposition . '; filename="' . $safeBase . '.jpg"');
    header('Content-Length: ' . (string) strlen($jpgBytes));
    echo $jpgBytes;
    exit;
}

if ($format === 'pdf') {
    try {
        $pdfBytes = pngFileToPdfBytes($fullPath);
    } catch (RuntimeException $e) {
        http_response_code(500);
        exit('Failed to generate PDF certificate.');
    }

    header('Content-Type: application/pdf');
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: ' . $disposition . '; filename="' . $safeBase . '.pdf"');
    header('Content-Length: ' . (string) strlen($pdfBytes));
    echo $pdfBytes;
    exit;
}