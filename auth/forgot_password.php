<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/mail.php';
require_once __DIR__ . '/../includes/csrf.php';

$pageTitle = 'Recover Login — CertPortal';
$activeNav = '';

$email = strtolower(trim((string) ($_POST['email'] ?? '')));
$errors = [];
$submitted = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token((string) ($_POST['csrf_token'] ?? ''))) {
        $errors[] = 'Invalid session token. Please refresh and try again.';
    }

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }

    if (empty($errors)) {
        $stmt = $pdo->prepare(
            'SELECT id, username, fullname, email FROM users WHERE LOWER(email) = :email LIMIT 1'
        );
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();

        if ($user) {
            $token = bin2hex(random_bytes(32));
            $expires = (new DateTimeImmutable('+1 hour'))->format('Y-m-d H:i:s');

            $upd = $pdo->prepare(
                'UPDATE users
                 SET reset_token = :reset_token, reset_expires = :reset_expires
                 WHERE id = :id'
            );
            $upd->execute([
                ':reset_token' => $token,
                ':reset_expires' => $expires,
                ':id' => $user['id'],
            ]);

            $resetLink = app_url('auth/reset_password.php?token=' . urlencode($token));
            $subject = 'Password & Login Recovery — ' . ($appConfig['app_name'] ?? 'CertPortal');
            $htmlBody = '<p>Hello ' . htmlspecialchars((string) $user['fullname'], ENT_QUOTES, 'UTF-8') . ',</p>'
                . '<p>Your username is: <strong>' . htmlspecialchars((string) $user['username'], ENT_QUOTES, 'UTF-8') . '</strong></p>'
                . '<p>To set a new password, click the link below (valid for 1 hour):</p>'
                . '<p><a href="' . htmlspecialchars($resetLink, ENT_QUOTES, 'UTF-8') . '">Reset Password</a></p>';
            $textBody = "Hello {$user['fullname']},\n\nUsername: {$user['username']}\n"
                . "Reset your password (valid for 1 hour):\n{$resetLink}";

            send_mail_message(
                (string) $user['email'],
                (string) $user['fullname'],
                $subject,
                $htmlBody,
                $textBody
            );
        }

        $submitted = true;
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <h1 class="h4 mb-3">Recover Login Details</h1>
                    <p class="small text-muted">
                        Enter your registered email address to receive your username and a password reset link.
                    </p>

                    <?php if ($submitted): ?>
                        <div class="alert alert-info">
                            If an account matches that email address, recovery instructions have been sent.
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

                    <form method="post" action="auth/forgot_password.php" novalidate>
                        <?= csrf_field() ?>

                        <div class="mb-3">
                            <label for="email" class="form-label">Email Address</label>
                            <input type="email" name="email" id="email" class="form-control"
                                   value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>

                        <button type="submit" class="btn btn-primary w-100">Send Recovery Email</button>
                    </form>

                    <hr class="my-4">
                    <p class="small text-muted mb-0">
                        Remembered your password? <a href="auth/login.php">Back to Login</a>.
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>