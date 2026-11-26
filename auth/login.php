<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/csrf.php';

if (!empty($_SESSION['user_id'])) {
    $role = $_SESSION['user']['user_status'] ?? 'User';
    redirect_to($role === 'Admin' ? 'admin/dashboard.php' : 'index.php');
}

$pageTitle = 'Login — CertPortal';
$activeNav = '';

$identifier = trim((string) ($_POST['identifier'] ?? ''));
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token((string) ($_POST['csrf_token'] ?? ''))) {
        $errors[] = 'Invalid session token. Please refresh and try again.';
    }

    $password = (string) ($_POST['password'] ?? '');

    if ($identifier === '') {
        $errors[] = 'Please enter your username or email address.';
    }
    if ($password === '') {
        $errors[] = 'Please enter your password.';
    }

    if (empty($errors)) {
        $stmt = $pdo->prepare(
            'SELECT id, username, fullname, email, sex, dob, verified_email, user_status, password_hash
             FROM users
             WHERE username = :user_id OR LOWER(email) = :email_id
             LIMIT 1'
        );
        $stmt->execute([
            ':user_id' => $identifier,
            ':email_id' => strtolower($identifier),
        ]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, (string) $user['password_hash'])) {
            $errors[] = 'Invalid credentials.';
        } else {
            unset($user['password_hash']);
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $user['id'];
            $_SESSION['user'] = $user;

            $intended = $_SESSION['intended_url'] ?? '';
            unset($_SESSION['intended_url']);

            if (is_string($intended) && $intended !== '' && preg_match('#^/[A-Za-z0-9_./?=-]*$#', $intended)) {
                header('Location: ' . $intended);
                exit;
            }

            redirect_to(($user['user_status'] ?? 'User') === 'Admin' ? 'admin/dashboard.php' : 'index.php');
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <h1 class="h4 mb-3">Sign In</h1>

                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-danger">
                            <ul class="mb-0">
                                <?php foreach ($errors as $err): ?>
                                    <li><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <form method="post" action="auth/login.php" novalidate>
                        <?= csrf_field() ?>

                        <div class="mb-3">
                            <label for="identifier" class="form-label">Username or Email</label>
                            <input type="text" name="identifier" id="identifier" class="form-control"
                                   value="<?= htmlspecialchars($identifier, ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>

                        <div class="mb-3">
                            <label for="password" class="form-label">Password</label>
                            <input type="password" name="password" id="password" class="form-control" required>
                        </div>

                        <button type="submit" class="btn btn-primary w-100">Login</button>
                    </form>

                    <hr class="my-4">
                    <div class="d-flex justify-content-between small">
                        <a href="auth/forgot_password.php">Forgot password?</a>
                        <a href="auth/register.php">Create an account</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>