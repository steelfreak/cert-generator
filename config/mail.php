<?php
declare(strict_types=1);

require_once __DIR__ . '/app.php';

$mailConfig = [
    'driver' => getenv('MAIL_DRIVER') ?: 'smtp', // 'smtp' or 'mail'
    'host' => getenv('MAIL_HOST') ?: 'smtp.example.com',
    'port' => (int) (getenv('MAIL_PORT') ?: 587),
    'encryption' => getenv('MAIL_ENCRYPTION') ?: 'tls', // 'tls', 'ssl', or 'none'
    'username' => getenv('MAIL_USERNAME') ?: 'no-reply@example.com',
    'password' => getenv('MAIL_PASSWORD') ?: '',
    'from_email' => getenv('MAIL_FROM_EMAIL') ?: 'no-reply@example.com',
    'from_name' => getenv('MAIL_FROM_NAME') ?: 'CertPortal',
    'timeout' => 15,
];

function smtp_expect($socket, array $codes): void
{
    $response = '';
    while ($line = fgets($socket, 515)) {
        $response .= $line;
        if (isset($line[3]) && $line[3] === ' ') {
            break;
        }
    }
    $code = (int) substr($response, 0, 3);
    if (!in_array($code, $codes, true)) {
        throw new RuntimeException('SMTP error (' . $code . '): ' . trim($response));
    }
}

function send_mail_message(string $toEmail, string $toName, string $subject, string $htmlBody, string $textBody = ''): bool
{
    global $mailConfig;

    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $safeToName = str_replace(["\r", "\n"], '', $toName);
    $safeSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $plainText = $textBody !== '' ? $textBody : strip_tags($htmlBody);

    if (($mailConfig['driver'] ?? 'smtp') === 'mail') {
        $headers = [
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'From: ' . $mailConfig['from_name'] . ' <' . $mailConfig['from_email'] . '>',
            'Reply-To: ' . $mailConfig['from_email'],
            'X-Mailer: PHP/' . PHP_VERSION,
        ];
        return mail($toEmail, $safeSubject, $plainText, implode("\r\n", $headers));
    }

    $host = (string) $mailConfig['host'];
    $port = (int) $mailConfig['port'];
    $enc = strtolower((string) $mailConfig['encryption']);
    $timeout = (int) ($mailConfig['timeout'] ?? 15);
    $remote = ($enc === 'ssl' ? 'ssl://' : '') . $host . ':' . $port;

    try {
        $socket = @stream_socket_client($remote, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT);
        if (!$socket) {
            throw new RuntimeException("SMTP connect failed: {$errstr} ({$errno})");
        }
        stream_set_timeout($socket, $timeout);

        smtp_expect($socket, [220]);
        $ehloHost = gethostname() ?: 'localhost';
        fwrite($socket, "EHLO {$ehloHost}\r\n");
        smtp_expect($socket, [250]);

        if ($enc === 'tls') {
            fwrite($socket, "STARTTLS\r\n");
            smtp_expect($socket, [220]);
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('Failed to enable STARTTLS on SMTP socket.');
            }
            fwrite($socket, "EHLO {$ehloHost}\r\n");
            smtp_expect($socket, [250]);
        }

        if (!empty($mailConfig['username'])) {
            fwrite($socket, "AUTH LOGIN\r\n");
            smtp_expect($socket, [334]);
            fwrite($socket, base64_encode((string) $mailConfig['username']) . "\r\n");
            smtp_expect($socket, [334]);
            fwrite($socket, base64_encode((string) $mailConfig['password']) . "\r\n");
            smtp_expect($socket, [235]);
        }

        fwrite($socket, 'MAIL FROM:<' . $mailConfig['from_email'] . ">\r\n");
        smtp_expect($socket, [250]);
        fwrite($socket, 'RCPT TO:<' . $toEmail . ">\r\n");
        smtp_expect($socket, [250, 251]);

        fwrite($socket, "DATA\r\n");
        smtp_expect($socket, [354]);

        $boundary = 'bnd_' . bin2hex(random_bytes(12));
        $headers = [
            'Date: ' . date('r'),
            'From: ' . $mailConfig['from_name'] . ' <' . $mailConfig['from_email'] . '>',
            'To: ' . ($safeToName !== '' ? '"' . $safeToName . '" <' . $toEmail . '>' : '<' . $toEmail . '>'),
            'Subject: ' . $safeSubject,
            'MIME-Version: 1.0',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        ];

        $body = "--{$boundary}\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: 8bit\r\n\r\n"
            . $plainText . "\r\n\r\n"
            . "--{$boundary}\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: 8bit\r\n\r\n"
            . $htmlBody . "\r\n\r\n"
            . "--{$boundary}--\r\n";

        $message = implode("\r\n", $headers) . "\r\n\r\n" . $body . "\r\n.";
        fwrite($socket, $message . "\r\n");
        smtp_expect($socket, [250]);

        fwrite($socket, "QUIT\r\n");
        fclose($socket);
        return true;
    } catch (Throwable $e) {
        error_log('Mail send error: ' . $e->getMessage());
        return false;
    }
}