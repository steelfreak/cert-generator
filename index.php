<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';

$events = [];
try {
    $stmt = $pdo->query(
        'SELECT id, name, start_date, end_date, organizer, event_caption, background_image
         FROM events
         ORDER BY start_date DESC, id DESC
         LIMIT 12'
    );
    $events = $stmt->fetchAll();
} catch (Throwable $e) {
    $events = [];
}

$currentUser = $_SESSION['user'] ?? null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Certificate Portal — Issue &amp; Verify Credentials</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/app.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container">
        <a class="navbar-brand fw-semibold" href="index.php">CertPortal</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav me-auto">
                <li class="nav-item"><a class="nav-link active" href="index.php">Home</a></li>
                <li class="nav-item"><a class="nav-link" href="apply.php">Apply</a></li>
                <li class="nav-item"><a class="nav-link" href="claim.php">Claim Certificate</a></li>
                <li class="nav-item"><a class="nav-link" href="verify.php">Verify Certificate</a></li>
            </ul>
            <div class="d-flex gap-2">
                <?php if ($currentUser): ?>
                    <?php if (($currentUser['user_status'] ?? '') === 'Admin'): ?>
                        <a class="btn btn-warning btn-sm" href="admin/dashboard.php">Admin Panel</a>
                    <?php endif; ?>
                    <a class="btn btn-outline-light btn-sm" href="auth/logout.php">Logout</a>
                <?php else: ?>
                    <a class="btn btn-outline-light btn-sm" href="auth/login.php">Login</a>
                    <a class="btn btn-primary btn-sm" href="auth/register.php">Register</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>

<header class="py-5 bg-white border-bottom">
    <div class="container">
        <div class="row align-items-center g-4">
            <div class="col-lg-8">
                <h1 class="display-6 fw-bold mb-2">Event Certificates &amp; Instant Verification</h1>
                <p class="text-secondary mb-4">
                    Apply for an event certificate profile, claim your customized credential once approved,
                    or share a verified link directly to LinkedIn.
                </p>
                <div class="d-flex flex-wrap gap-2">
                    <a href="apply.php" class="btn btn-primary btn-lg">Apply for Certificate</a>
                    <a href="claim.php" class="btn btn-outline-primary btn-lg">Claim My Certificate</a>
                    <a href="verify.php" class="btn btn-outline-secondary btn-lg">Verify a Certificate ID</a>
                </div>
            </div>
        </div>
    </div>
</header>

<main class="container py-5">
    <h2 class="h4 mb-3">Events</h2>
    <?php if (empty($events)): ?>
        <div class="alert alert-info">No events have been published yet.</div>
    <?php else: ?>
        <div class="row g-4">
            <?php foreach ($events as $ev): ?>
                <div class="col-md-6 col-lg-4">
                    <div class="card h-100 shadow-sm">
                        <div class="card-body d-flex flex-column">
                            <span class="badge text-bg-secondary align-self-start mb-2">
                                <?= htmlspecialchars($ev['start_date'], ENT_QUOTES, 'UTF-8') ?>
                            </span>
                            <h3 class="h5 card-title"><?= htmlspecialchars($ev['name'], ENT_QUOTES, 'UTF-8') ?></h3>
                            <p class="text-muted small mb-2">
                                Organizer: <?= htmlspecialchars($ev['organizer'], ENT_QUOTES, 'UTF-8') ?>
                            </p>
                            <p class="card-text small flex-grow-1">
                                <?= htmlspecialchars($ev['event_caption'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                            </p>
                            <div class="d-flex flex-wrap gap-2 mt-3">
                                <a href="apply.php?event_id=<?= (int) $ev['id'] ?>" class="btn btn-sm btn-primary">
                                    Apply for This Event
                                </a>
                                <a href="claim.php?event_id=<?= (int) $ev['id'] ?>" class="btn btn-sm btn-outline-primary">
                                    Claim Certificate
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>