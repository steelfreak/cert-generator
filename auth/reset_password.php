<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/csrf.php';

$pageTitle = 'Reset Password — CertPortal';
$activeNav = '';

$token = trim((string) ($_GET['token'] ?? $_POST['token'] ?? ''));
$errors = [];
$resetSuccess = false;
$tokenValid = false;
$matchedUser = null;

if ($token !== '' && preg_match('/^[a-f0-9]{64}$/', $token)) {
    $stmt = $pdo->prepare(
        'SELECT id, username, reset_expires FROM users WHERE reset_token = :token LIMIT 1'
    );
    $stmt->execute([':token' => $token]);
    $matchedUser = $stmt->fetch();

    if ($matchedUser && !empty($matchedUser['reset_expires'])) {
        $expiresAt = new DateTimeImmutable((string) $matchedUser['reset_expires']);
        if ($expiresAt >= new DateTimeImmutable('now')) {
            $tokenValid = true;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token((string) ($_POST['csrf_token'] ?? ''))) {
        $errors[] = 'Invalid session token. Please refresh and try again.';
    }

    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    if (!$tokenValid || !$matchedUser) {
        $errors[] = 'This password reset link is invalid or expired.';
    }
    if (strlen($password) < 8) {
        $errors[] = 'New password must be at least 8 characters long.';
    }
    if (!hash_equals($password, $confirmPassword)) {
        $errors[] = 'Passwords do not match.';
    }

    if (empty($errors) && $matchedUser) {
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        $upd = $pdo->prepare(
            'UPDATE users
             SET password_hash = :password_hash, reset_token = NULL, reset_expires = NULL
             WHERE id = :id'
        );
        $upd->execute([
            ':password_hash' => $newHash,
            ':id' => $matchedUser['id'],
        ]);
        $resetSuccess = true;
        $tokenValid = false;
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <h1 class="h4 mb-3">Set New Password</h1>

                    <?php if ($resetSuccess): ?>
                        <div class="alert alert-success">
                            Your password has been updated.
                            <div class="mt-2">
                                <a href="auth/login.php" class="alert-link">Log in now</a>
                            </div>
                        </div>
                    <?php elseif (!$tokenValid && empty($errors)): ?>
                        <div class="alert alert-warning">
                            This reset link is invalid or has expired.
                            <div class="mt-2">
                                <a href="auth/forgot_password.php" class="alert-link">Request a new recovery link</a>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-danger">
                            <ul class="mb-0">
                                <?php foreach ($errors as $err): ?>
                                    <li><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <?php if ($tokenValid): ?>
                        <p class="small text-muted">
                            Account: <strong><?= htmlspecialchars((string) $matchedUser['username'], ENT_QUOTES, 'UTF-8') ?></strong>
                        </p>
                        <form method="post" action="auth/reset_password.php?token=<?= urlencode($token) ?>" novalidate>
                            <?= csrf_field() ?>
                            <input type="hidden" name="token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">

                            <div class="mb-3">
                                <label for="password" class="form-label">New Password</label>
                                <input type="password" name="password" id="password" class="form-control" required>
                            </div>

                            <div class="mb-3">
                                <label for="confirm_password" class="form-label">Confirm New Password</label>
                                <input type="password" name="confirm_password" id="confirm_password" class="form-control" required>
                            </div>

                            <button type="submit" class="btn btn-primary w-100">Update Password</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>