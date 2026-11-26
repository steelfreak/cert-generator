<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

function current_user(?PDO $pdo = null): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }

    $userId = (int) $_SESSION['user_id'];
    if ($userId <= 0) {
        return null;
    }

    if ($pdo instanceof PDO) {
        $stmt = $pdo->prepare(
            'SELECT id, username, fullname, email, sex, dob, verified_email, user_status
             FROM users
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $userId]);
        $user = $stmt->fetch();
        if (!$user) {
            unset($_SESSION['user_id'], $_SESSION['user']);
            return null;
        }
        $_SESSION['user'] = $user;
        return $user;
    }

    return is_array($_SESSION['user'] ?? null) ? $_SESSION['user'] : null;
}

function require_login(?PDO $pdo = null, string $redirectPath = 'auth/login.php'): array
{
    $user = current_user($pdo);
    if (!$user) {
        $_SESSION['intended_url'] = $_SERVER['REQUEST_URI'] ?? app_url('index.php');
        redirect_to($redirectPath);
    }
    return $user;
}

function require_admin(?PDO $pdo = null): array
{
    $user = require_login($pdo, 'auth/login.php');
    if (($user['user_status'] ?? '') !== 'Admin') {
        http_response_code(403);
        exit('Forbidden: Administrator access is required.');
    }
    return $user;
}