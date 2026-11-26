<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

$pageTitle = 'Verify Email — CertPortal';
$activeNav = '';

$token = trim((string) ($_GET['token'] ?? ''));
$statusMessage = '';
$isVerified = false;

if ($token === '' || !preg_match('/^[a-f0-9]{64}$/', $token)) {
    $statusMessage = 'Invalid or missing verification token.';
} else {
    $stmt = $pdo->prepare(
        'SELECT id, verified_email, verification_expires
         FROM users
         WHERE verification_token = :token
         LIMIT 1'
    );
    $stmt->execute([':token' => $token]);
    $user = $stmt->fetch();

    if (!$user) {
        $statusMessage = 'This verification link is invalid or has already been used.';
    } else {
        $now = new DateTimeImmutable('now');
        $expiresAt = !empty($user['verification_expires'])
            ? new DateTimeImmutable((string) $user['verification_expires'])
            : null;

        if ($expiresAt !== null && $expiresAt < $now) {
            $statusMessage = 'This verification link has expired. Please register again or contact support.';
        } else {
            $upd = $pdo->prepare(
                'UPDATE users
                 SET verified_email = 1, verification_token = NULL, verification_expires = NULL
                 WHERE id = :id'
            );
            $upd->execute([':id' => $user['id']]);
            $isVerified = true;
            $statusMessage = 'Your email address has been verified. You can now log in and claim eligible certificates.';
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-6">
            <div class="card shadow-sm">
                <div class="card-body p-4 text-center">
                    <h1 class="h4 mb-3">Email Verification</h1>
                    <div class="alert <?= $isVerified ? 'alert-success' : 'alert-warning' ?>">
                        <?= htmlspecialchars($statusMessage, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                    <a href="auth/login.php" class="btn btn-primary">Go to Login</a>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>