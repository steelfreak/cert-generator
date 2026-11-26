<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/mail.php';
require_once __DIR__ . '/../includes/csrf.php';

$pageTitle = 'Register — CertPortal';
$activeNav = '';

$username = trim((string) ($_POST['username'] ?? ''));
$fullname = trim((string) ($_POST['fullname'] ?? ''));
$email = strtolower(trim((string) ($_POST['email'] ?? '')));
$sex = (string) ($_POST['sex'] ?? '');
$dob = trim((string) ($_POST['dob'] ?? ''));

$errors = [];
$registeredSuccess = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token((string) ($_POST['csrf_token'] ?? ''))) {
        $errors[] = 'Invalid session token. Please refresh and try again.';
    }

    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    if ($username === '' || !preg_match('/^[A-Za-z0-9_.-]{3,60}$/', $username)) {
        $errors[] = 'Username must be 3–60 characters (letters, numbers, _, ., -).';
    }
    if ($fullname === '' || mb_strlen($fullname) > 150) {
        $errors[] = 'Full name is required (maximum 150 characters).';
    }
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
        $errors[] = 'Please enter a valid email address.';
    }
    if (!in_array($sex, ['Male', 'Female', 'Other'], true)) {
        $errors[] = 'Please select a valid sex option.';
    }
    if ($dob === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob)) {
        $errors[] = 'Please enter a valid date of birth (YYYY-MM-DD).';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters long.';
    }
    if (!hash_equals($password, $confirmPassword)) {
        $errors[] = 'Passwords do not match.';
    }

    if (empty($errors)) {
        $checkStmt = $pdo->prepare(
            'SELECT id, username, email FROM users WHERE username = :username OR email = :email LIMIT 1'
        );
        $checkStmt->execute([
            ':username' => $username,
            ':email' => $email,
        ]);
        $existing = $checkStmt->fetch();

        if ($existing) {
            if (strcasecmp((string) $existing['username'], $username) === 0) {
                $errors[] = 'That username is already taken.';
            }
            if (strcasecmp((string) $existing['email'], $email) === 0) {
                $errors[] = 'An account with that email address already exists.';
            }
        }
    }

    if (empty($errors)) {
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $token = bin2hex(random_bytes(32));
        $expires = (new DateTimeImmutable('+24 hours'))->format('Y-m-d H:i:s');

        $insStmt = $pdo->prepare(
            'INSERT INTO users (
                username, fullname, email, sex, password_hash, dob,
                verified_email, verification_token, verification_expires, user_status
             ) VALUES (
                :username, :fullname, :email, :sex, :password_hash, :dob,
                0, :verification_token, :verification_expires, \'User\'
             )'
        );
        $insStmt->execute([
            ':username' => $username,
            ':fullname' => $fullname,
            ':email' => $email,
            ':sex' => $sex,
            ':password_hash' => $passwordHash,
            ':dob' => $dob,
            ':verification_token' => $token,
            ':verification_expires' => $expires,
        ]);

        $verifyLink = app_url('auth/verify_email.php?token=' . urlencode($token));
        $subject = 'Verify your email — ' . ($appConfig['app_name'] ?? 'CertPortal');
        $htmlBody = '<p>Hello ' . htmlspecialchars($fullname, ENT_QUOTES, 'UTF-8') . ',</p>'
            . '<p>Please verify your email address to activate certificate claiming:</p>'
            . '<p><a href="' . htmlspecialchars($verifyLink, ENT_QUOTES, 'UTF-8') . '">Verify Email Address</a></p>'
            . '<p>This link expires in 24 hours.</p>';
        $textBody = "Hello {$fullname},\n\nVerify your email address:\n{$verifyLink}\n\nThis link expires in 24 hours.";

        send_mail_message($email, $fullname, $subject, $htmlBody, $textBody);
        $registeredSuccess = true;
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-7 col-lg-6">
            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <h1 class="h4 mb-3">Create Account</h1>

                    <?php if ($registeredSuccess): ?>
                        <div class="alert alert-success">
                            Registration complete. Check your email for your verification link before claiming certificates.
                            <div class="mt-2">
                                <a href="auth/login.php" class="alert-link">Proceed to Login</a>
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

                    <form method="post" action="auth/register.php" novalidate>
                        <?= csrf_field() ?>

                        <div class="mb-3">
                            <label for="username" class="form-label">Username</label>
                            <input type="text" name="username" id="username" class="form-control"
                                   value="<?= htmlspecialchars($username, ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>

                        <div class="mb-3">
                            <label for="fullname" class="form-label">Full Name</label>
                            <input type="text" name="fullname" id="fullname" class="form-control"
                                   value="<?= htmlspecialchars($fullname, ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>

                        <div class="mb-3">
                            <label for="email" class="form-label">Email Address</label>
                            <input type="email" name="email" id="email" class="form-control"
                                   value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-sm-6">
                                <label for="sex" class="form-label">Sex</label>
                                <select name="sex" id="sex" class="form-select" required>
                                    <option value="">-- Select --</option>
                                    <option value="Male" <?= $sex === 'Male' ? 'selected' : '' ?>>Male</option>
                                    <option value="Female" <?= $sex === 'Female' ? 'selected' : '' ?>>Female</option>
                                    <option value="Other" <?= $sex === 'Other' ? 'selected' : '' ?>>Other</option>
                                </select>
                            </div>
                            <div class="col-sm-6">
                                <label for="dob" class="form-label">Date of Birth</label>
                                <input type="date" name="dob" id="dob" class="form-control"
                                       value="<?= htmlspecialchars($dob, ENT_QUOTES, 'UTF-8') ?>" required>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="password" class="form-label">Password</label>
                            <input type="password" name="password" id="password" class="form-control" required>
                        </div>

                        <div class="mb-3">
                            <label for="confirm_password" class="form-label">Confirm Password</label>
                            <input type="password" name="confirm_password" id="confirm_password" class="form-control" required>
                        </div>

                        <button type="submit" class="btn btn-primary w-100">Register</button>
                    </form>

                    <hr class="my-4">
                    <p class="small text-muted mb-0">
                        Already registered? <a href="auth/login.php">Log in here</a>.
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>