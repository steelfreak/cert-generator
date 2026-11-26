<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

function cert_hex_to_rgb(string $hex): array
{
    $clean = ltrim(trim($hex), '#');
    if (strlen($clean) === 3) {
        $clean = $clean[0] . $clean[0] . $clean[1] . $clean[1] . $clean[2] . $clean[2];
    }
    if (!preg_match('/^[0-9a-fA-F]{6}$/', $clean)) {
        return [0, 0, 0];
    }
    return [
        hexdec(substr($clean, 0, 2)),
        hexdec(substr($clean, 2, 2)),
        hexdec(substr($clean, 4, 2)),
    ];
}

function cert_resolve_font_path(string $configuredFont): string
{
    global $appConfig;
    $root = rtrim((string) ($appConfig['paths']['root'] ?? realpath(__DIR__ . '/..')), '/\\');
    $fontsDir = rtrim((string) ($appConfig['paths']['fonts'] ?? ($root . '/assets/fonts')), '/\\');

    $rel = ltrim(str_replace('\\', '/', $configuredFont), '/');
    $candidate = $root . '/' . $rel;
    if (is_file($candidate)) {
        return $candidate;
    }

    $basename = basename($rel);
    if ($basename !== '' && is_file($fontsDir . '/' . $basename)) {
        return $fontsDir . '/' . $basename;
    }

    return $fontsDir . '/DejaVuSans-Bold.ttf';
}

function cert_resolve_background_path(string $bgPath): ?string
{
    global $appConfig;
    if ($bgPath === '') {
        return null;
    }
    $root = rtrim((string) ($appConfig['paths']['root'] ?? realpath(__DIR__ . '/..')), '/\\');
    $rel = ltrim(str_replace('\\', '/', $bgPath), '/');
    $full = $root . '/' . $rel;

    return is_file($full) ? $full : null;
}

function cert_interpolate_placeholders(string $templateText, array $certData): string
{
    $tokens = [
        '{fullname}' => (string) ($certData['fullname'] ?? ''),
        '{profile_role}' => (string) ($certData['profile_role'] ?? ''),
        '{role}' => (string) ($certData['profile_role'] ?? ''),
        '{event_name}' => (string) ($certData['event_name'] ?? ''),
        '{organizer}' => (string) ($certData['organizer'] ?? ''),
        '{issue_date}' => (string) ($certData['issue_date'] ?? ''),
        '{cert_id}' => (string) ($certData['cert_id'] ?? ''),
        '{event_caption}' => (string) ($certData['event_caption'] ?? ''),
        '{footer_note}' => (string) ($certData['footer_note'] ?? ''),
    ];

    if (isset($certData['cert_body'])) {
        $tokens['{cert_body}'] = (string) $certData['cert_body'];
    }

    return strtr($templateText, $tokens);
}

function cert_wrap_text(string $text, int $fontSize, string $fontPath, int $maxWidth): string
{
    $maxWidth = max(120, $maxWidth);
    $paragraphs = preg_split("/\r\n|\n|\r/", $text) ?: [$text];
    $wrappedLines = [];

    foreach ($paragraphs as $para) {
        $words = preg_split('/\s+/u', trim($para), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (empty($words)) {
            $wrappedLines[] = '';
            continue;
        }

        $current = '';
        foreach ($words as $word) {
            $candidate = $current === '' ? $word : ($current . ' ' . $word);
            $box = imagettfbbox($fontSize, 0, $fontPath, $candidate);
            $width = $box ? (int) abs($box[4] - $box[0]) : 0;

            if ($width <= $maxWidth || $current === '') {
                $current = $candidate;
            } else {
                $wrappedLines[] = $current;
                $current = $word;
            }
        }
        if ($current !== '') {
            $wrappedLines[] = $current;
        }
    }

    return implode("\n", $wrappedLines);
}

function renderCertificate(array $event, array $certData, string $outputPath): bool
{
    global $appConfig;

    if (!function_exists('imagecreatetruecolor') || !function_exists('imagettftext')) {
        error_log('PHP GD with FreeType support is required for renderCertificate().');
        return false;
    }

    $defaultCfg = $appConfig['default_canvas'] ?? [
        'width' => 1600,
        'height' => 1131,
        'bg_color' => '#ffffff',
        'font_file' => 'assets/fonts/DejaVuSans-Bold.ttf',
    ];

    $decoded = is_string($event['template_config'] ?? null)
        ? json_decode($event['template_config'], true)
        : (is_array($event['template_config'] ?? null) ? $event['template_config'] : []);

    $canvasCfg = is_array($decoded['canvas'] ?? null) ? $decoded['canvas'] : [];
    $fieldsCfg = is_array($decoded['fields'] ?? null) ? $decoded['fields'] : [];

    $targetW = max(400, min(5000, (int) ($canvasCfg['width'] ?? $defaultCfg['width'])));
    $targetH = max(300, min(5000, (int) ($canvasCfg['height'] ?? $defaultCfg['height'])));
    $bgHex = (string) ($canvasCfg['bg_color'] ?? $defaultCfg['bg_color']);
    $defaultFontPath = cert_resolve_font_path((string) ($canvasCfg['font_file'] ?? $defaultCfg['font_file']));

    if (!is_file($defaultFontPath)) {
        error_log('Certificate font file not found: ' . $defaultFontPath);
        return false;
    }

    $canvas = imagecreatetruecolor($targetW, $targetH);
    if (!$canvas) {
        return false;
    }
    imagealphablending($canvas, true);
    imagesavealpha($canvas, true);

    [$br, $bg, $bb] = cert_hex_to_rgb($bgHex);
    $bgColor = imagecolorallocate($canvas, $br, $bg, $bb);
    imagefill($canvas, 0, 0, $bgColor);

    $bgFullPath = cert_resolve_background_path((string) ($event['background_image'] ?? ''));
    if ($bgFullPath !== null) {
        $rawBytes = @file_get_contents($bgFullPath);
        if ($rawBytes !== false) {
            $src = @imagecreatefromstring($rawBytes);
            if ($src) {
                imagecopyresampled(
                    $canvas,
                    $src,
                    0,
                    0,
                    0,
                    0,
                    $targetW,
                    $targetH,
                    imagesx($src),
                    imagesy($src)
                );
                imagedestroy($src);
            }
        }
    }

    $resolvedData = $certData;
    if (isset($resolvedData['cert_body'])) {
        $resolvedData['cert_body'] = cert_interpolate_placeholders((string) $resolvedData['cert_body'], $resolvedData);
    }

    foreach ($fieldsCfg as $fieldKey => $style) {
        if (!is_array($style)) {
            continue;
        }
        $rawText = isset($resolvedData[$fieldKey]) ? (string) $resolvedData[$fieldKey] : '';
        if ($rawText === '') {
            continue;
        }

        $expandedText = cert_interpolate_placeholders($rawText, $resolvedData);
        if ($expandedText === '') {
            continue;
        }

        $fieldFontPath = !empty($style['font_file'])
            ? cert_resolve_font_path((string) $style['font_file'])
            : $defaultFontPath;
        if (!is_file($fieldFontPath)) {
            $fieldFontPath = $defaultFontPath;
        }

        $fontSize = max(8, min(200, (int) ($style['size'] ?? 20)));
        [$fr, $fg, $fb] = cert_hex_to_rgb((string) ($style['color'] ?? '#000000'));
        $textColor = imagecolorallocate($canvas, $fr, $fg, $fb);

        $xPct = (float) ($style['x_pct'] ?? 50.0);
        $yPct = (float) ($style['y_pct'] ?? 50.0);
        $baseX = (int) round(($xPct / 100.0) * $targetW);
        $baseY = (int) round(($yPct / 100.0) * $targetH);
        $align = strtolower((string) ($style['align'] ?? 'center'));

        $maxWidth = (int) round($targetW * 0.80);
        $wrapped = cert_wrap_text($expandedText, $fontSize, $fieldFontPath, $maxWidth);
        $lines = explode("\n", $wrapped);
        $lineHeight = (int) round($fontSize * 1.35);

        foreach ($lines as $idx => $line) {
            if ($line === '') {
                continue;
            }
            $bbox = imagettfbbox($fontSize, 0, $fieldFontPath, $line);
            $lineW = $bbox ? (int) abs($bbox[4] - $bbox[0]) : 0;

            $drawX = $baseX;
            if ($align === 'center') {
                $drawX = $baseX - (int) round($lineW / 2);
            } elseif ($align === 'right') {
                $drawX = $baseX - $lineW;
            }

            $drawY = $baseY + ($idx * $lineHeight);
            imagettftext($canvas, $fontSize, 0, $drawX, $drawY, $textColor, $fieldFontPath, $line);
        }
    }

    $outDir = dirname($outputPath);
    if (!is_dir($outDir) && !mkdir($outDir, 0755, true) && !is_dir($outDir)) {
        imagedestroy($canvas);
        return false;
    }

    $saved = imagepng($canvas, $outputPath);
    imagedestroy($canvas);
    return (bool) $saved;
}