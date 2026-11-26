<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

$pageTitle = $pageTitle ?? ($appConfig['app_name'] ?? 'CertPortal');
$activeNav = $activeNav ?? '';
$ogMeta = is_array($ogMeta ?? null) ? $ogMeta : [];
$extraStyles = is_array($extraStyles ?? null) ? $extraStyles : [];
$navUser = $_SESSION['user'] ?? null;

$configuredBase = trim((string) ($appConfig['base_url'] ?? ''));
if ($configuredBase !== '') {
    $baseHref = rtrim($configuredBase, '/') . '/';
} else {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    $dirPath = preg_replace('#/(auth|admin)(?:/.*)?$#', '', dirname($scriptName));
    $dirPath = ($dirPath === '/' || $dirPath === '\\' || $dirPath === '.') ? '' : rtrim((string) $dirPath, '/');
    $baseHref = $scheme . '://' . $host . $dirPath . '/';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <base href="<?= htmlspecialchars($baseHref, ENT_QUOTES, 'UTF-8') ?>">
    <title><?= htmlspecialchars((string) $pageTitle, ENT_QUOTES, 'UTF-8') ?></title>

    <?php foreach ($ogMeta as $prop => $content): ?>
        <?php if ($content !== ''): ?>
            <meta property="<?= htmlspecialchars((string) $prop, ENT_QUOTES, 'UTF-8') ?>"
                  content="<?= htmlspecialchars((string) $content, ENT_QUOTES, 'UTF-8') ?>">
        <?php endif; ?>
    <?php endforeach; ?>
    <?php if (!empty($ogMeta['og:image'])): ?>
        <meta name="twitter:card" content="summary_large_image">
    <?php endif; ?>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/app.css" rel="stylesheet">
    <?php foreach ($extraStyles as $styleHref): ?>
        <?php if (is_string($styleHref) && $styleHref !== ''): ?>
            <link href="<?= htmlspecialchars($styleHref, ENT_QUOTES, 'UTF-8') ?>" rel="stylesheet">
        <?php endif; ?>
    <?php endforeach; ?>
</head>
<body class="bg-light d-flex flex-column min-vh-100">
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container">
        <a class="navbar-brand fw-semibold" href="index.php">
            <?= htmlspecialchars((string) ($appConfig['app_name'] ?? 'CertPortal'), ENT_QUOTES, 'UTF-8') ?>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#certNavbar">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="certNavbar">
            <ul class="navbar-nav me-auto">
                <li class="nav-item">
                    <a class="nav-link <?= $activeNav === 'home' ? 'active' : '' ?>" href="index.php">Events</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $activeNav === 'apply' ? 'active' : '' ?>" href="apply.php">Apply</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $activeNav === 'claim' ? 'active' : '' ?>" href="claim.php">Claim Certificate</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $activeNav === 'verify' ? 'active' : '' ?>" href="verify.php">Verify</a>
                </li>
                <?php if ($navUser && ($navUser['user_status'] ?? '') === 'Admin'): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= $activeNav === 'admin' ? 'active' : '' ?>" href="admin/dashboard.php">Admin</a>
                    </li>
                <?php endif; ?>
            </ul>

            <div class="d-flex align-items-center gap-2">
                <?php if ($navUser): ?>
                    <span class="navbar-text small text-light">
                        <?= htmlspecialchars((string) ($navUser['username'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                    </span>
                    <a class="btn btn-outline-light btn-sm" href="auth/logout.php">Logout</a>
                <?php else: ?>
                    <a class="btn btn-outline-light btn-sm" href="auth/login.php">Login</a>
                    <a class="btn btn-primary btn-sm" href="auth/register.php">Register</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>
<main class="flex-grow-1">