<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/cert_renderer.php';

$eventsStmt = $pdo->query('SELECT id, name, start_date FROM events ORDER BY start_date DESC, name ASC');
$allEvents = $eventsStmt->fetchAll();

$selectedEventId = isset($_REQUEST['event_id']) ? (int) $_REQUEST['event_id'] : 0;
$eventDateInput = trim((string) ($_POST['event_date'] ?? ''));
$emailInput = strtolower(trim((string) ($_POST['email'] ?? '')));

$errors = [];
$issuedCert = null;
$verifyUrl = '';
$linkedinShareUrl = '';
$imagePublicUrl = '';

$baseUrl = rtrim((string) ($appConfig['base_url'] ?? 'http://localhost/cert-generator'), '/');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token((string) ($_POST['csrf_token'] ?? ''))) {
        $errors[] = 'Invalid session token. Please refresh and try again.';
    }

    if ($selectedEventId <= 0) {
        $errors[] = 'Please select an event.';
    }

    if ($eventDateInput === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $eventDateInput)) {
        $errors[] = 'Please enter a valid event date (YYYY-MM-DD).';
    }

    if ($emailInput === '' || !filter_var($emailInput, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }

    if (empty($errors)) {
        $sql = 'SELECT
                    u.id AS user_id,
                    u.fullname,
                    u.email,
                    u.verified_email,
                    ep.id AS profile_id,
                    ep.role AS profile_role,
                    ep.status AS profile_status,
                    e.id AS event_id,
                    e.name AS event_name,
                    e.start_date,
                    e.end_date,
                    e.organizer,
                    e.cert_body,
                    e.background_image,
                    e.event_caption,
                    e.footer_note,
                    e.template_config
                FROM users u
                INNER JOIN event_profiles ep ON ep.user_id = u.id
                INNER JOIN events e ON e.id = ep.event_id
                WHERE LOWER(u.email) = :email
                  AND e.id = :event_id
                LIMIT 1';

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':email' => $emailInput,
            ':event_id' => $selectedEventId,
        ]);
        $row = $stmt->fetch();

        if (!$row) {
            $errors[] = 'No matching event registration was found for that email and event.';
        } elseif ((int) $row['verified_email'] !== 1) {
            $errors[] = 'Your email address is not verified yet. Please verify your email first.';
        } elseif ($row['profile_status'] !== 'Approved') {
            $errors[] = 'Your profile for this event is currently ' . htmlspecialchars((string) $row['profile_status'], ENT_QUOTES, 'UTF-8') . '.';
        } else {
            $matchesStart = ($row['start_date'] === $eventDateInput);
            $matchesEnd = (!empty($row['end_date']) && $row['end_date'] === $eventDateInput);

            if (!$matchesStart && !$matchesEnd) {
                $errors[] = 'The entered date does not match this event.';
            } else {
                $certStmt = $pdo->prepare('SELECT cert_id, issue_date, image_path FROM issued_certificates WHERE profile_id = :pid LIMIT 1');
                $certStmt->execute([':pid' => $row['profile_id']]);
                $existing = $certStmt->fetch();

                if ($existing) {
                    $certId = (string) $existing['cert_id'];
                    $issueDate = (string) $existing['issue_date'];
                    $imageRelPath = (string) $existing['image_path'];
                } else {
                    $certId = 'CERT-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(4)));
                    $issueDate = date('Y-m-d');
                    $imageRelPath = 'storage/certs/' . $certId . '.png';
                }

                $absOutputPath = __DIR__ . '/' . ltrim($imageRelPath, '/');
                $certDir = dirname($absOutputPath);
                if (!is_dir($certDir)) {
                    mkdir($certDir, 0755, true);
                }

                $certData = [
                    'fullname' => (string) $row['fullname'],
                    'profile_role' => (string) $row['profile_role'],
                    'event_name' => (string) $row['event_name'],
                    'cert_body' => (string) $row['cert_body'],
                    'organizer' => (string) $row['organizer'],
                    'issue_date' => $issueDate,
                    'cert_id' => $certId,
                    'event_caption' => (string) ($row['event_caption'] ?? ''),
                    'footer_note' => (string) ($row['footer_note'] ?? ''),
                ];

                $rendered = renderCertificate($row, $certData, $absOutputPath);

                if (!$rendered) {
                    $errors[] = 'Could not render the certificate image. Check server GD and font configuration.';
                } else {
                    if (!$existing) {
                        $insStmt = $pdo->prepare(
                            'INSERT INTO issued_certificates (cert_id, profile_id, issue_date, image_path)
                             VALUES (:cert_id, :profile_id, :issue_date, :image_path)'
                        );
                        $insStmt->execute([
                            ':cert_id' => $certId,
                            ':profile_id' => $row['profile_id'],
                            ':issue_date' => $issueDate,
                            ':image_path' => $imageRelPath,
                        ]);
                    }

                    $issuedCert = [
                        'cert_id' => $certId,
                        'issue_date' => $issueDate,
                        'fullname' => $row['fullname'],
                        'event_name' => $row['event_name'],
                        'image_path' => $imageRelPath,
                    ];
                    $verifyUrl = $baseUrl . '/verify.php?cert=' . urlencode($certId);
                    $linkedinShareUrl = 'https://www.linkedin.com/sharing/share-offsite/?url=' . urlencode($verifyUrl);
                    $imagePublicUrl = $baseUrl . '/download.php?cert=' . urlencode($certId) . '&inline=1';
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Claim Certificate</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-dark bg-dark mb-4">
    <div class="container">
        <a class="navbar-brand" href="index.php">CertPortal</a>
        <div class="d-flex gap-2">
            <a class="btn btn-outline-light btn-sm" href="verify.php">Verify Certificate</a>
        </div>
    </div>
</nav>

<main class="container pb-5">
    <div class="row justify-content-center">
        <div class="col-lg-6">
            <div class="card shadow-sm mb-4">
                <div class="card-body p-4">
                    <h1 class="h4 mb-3">Claim Your Certificate</h1>

                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-danger">
                            <ul class="mb-0">
                                <?php foreach ($errors as $err): ?>
                                    <li><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <form method="post" action="claim.php" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">

                        <div class="mb-3">
                            <label for="event_id" class="form-label">Event</label>
                            <select name="event_id" id="event_id" class="form-select" required>
                                <option value="">-- Select Event --</option>
                                <?php foreach ($allEvents as $ev): ?>
                                    <option value="<?= (int) $ev['id'] ?>" <?= $selectedEventId === (int) $ev['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($ev['name'] . ' (' . $ev['start_date'] . ')', ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="event_date" class="form-label">Event Date</label>
                            <input type="date" name="event_date" id="event_date" class="form-control"
                                   value="<?= htmlspecialchars($eventDateInput, ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>

                        <div class="mb-3">
                            <label for="email" class="form-label">Registered Email</label>
                            <input type="email" name="email" id="email" class="form-control"
                                   placeholder="you@example.com"
                                   value="<?= htmlspecialchars($emailInput, ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>

                        <button type="submit" class="btn btn-primary w-100">Generate &amp; View Certificate</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <?php if ($issuedCert !== null): ?>
        <?php $certQuery = urlencode((string) $issuedCert['cert_id']); ?>
        <div class="row justify-content-center">
            <div class="col-lg-9">
                <div class="card shadow-sm">
                    <div class="card-body p-4 text-center">
                        <h2 class="h5 mb-1"><?= htmlspecialchars($issuedCert['fullname'], ENT_QUOTES, 'UTF-8') ?></h2>
                        <p class="text-muted small mb-3">
                            <?= htmlspecialchars($issuedCert['event_name'], ENT_QUOTES, 'UTF-8') ?> —
                            ID: <strong><?= htmlspecialchars($issuedCert['cert_id'], ENT_QUOTES, 'UTF-8') ?></strong>
                        </p>

                        <img src="<?= htmlspecialchars($imagePublicUrl, ENT_QUOTES, 'UTF-8') ?>"
                             alt="Generated Certificate"
                             class="img-fluid border rounded mb-4">

                        <div class="d-flex flex-wrap justify-content-center gap-2">
                            <div class="btn-group">
                                <button type="button"
                                        class="btn btn-success dropdown-toggle"
                                        data-bs-toggle="dropdown"
                                        aria-expanded="false">
                                    Download Certificate
                                </button>
                                <ul class="dropdown-menu">
                                    <li>
                                        <a class="dropdown-item" href="download.php?cert=<?= $certQuery ?>&amp;format=pdf">
                                            Download as PDF
                                        </a>
                                    </li>
                                    <li>
                                        <a class="dropdown-item" href="download.php?cert=<?= $certQuery ?>&amp;format=png">
                                            Download as PNG
                                        </a>
                                    </li>
                                    <li>
                                        <a class="dropdown-item" href="download.php?cert=<?= $certQuery ?>&amp;format=jpg">
                                            Download as JPG
                                        </a>
                                    </li>
                                </ul>
                            </div>
                            <a href="<?= htmlspecialchars($linkedinShareUrl, ENT_QUOTES, 'UTF-8') ?>"
                               target="_blank" rel="noopener noreferrer" class="btn btn-primary">
                                Share to LinkedIn
                            </a>
                            <a href="<?= htmlspecialchars($verifyUrl, ENT_QUOTES, 'UTF-8') ?>"
                               target="_blank" rel="noopener noreferrer" class="btn btn-outline-secondary">
                                Open Verification Page
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>