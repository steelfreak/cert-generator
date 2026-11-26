<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';

$certIdInput = trim((string) ($_GET['cert'] ?? $_POST['cert'] ?? ''));
$record = null;
$notFound = false;

if ($certIdInput !== '') {
    $stmt = $pdo->prepare(
        'SELECT
            ic.cert_id,
            ic.issue_date,
            ic.image_path,
            u.fullname,
            ep.role AS profile_role,
            e.name AS event_name,
            e.organizer,
            e.event_caption,
            e.footer_note
         FROM issued_certificates ic
         INNER JOIN event_profiles ep ON ep.id = ic.profile_id
         INNER JOIN users u ON u.id = ep.user_id
         INNER JOIN events e ON e.id = ep.event_id
         WHERE ic.cert_id = :cert_id
         LIMIT 1'
    );
    $stmt->execute([':cert_id' => $certIdInput]);
    $record = $stmt->fetch();
    if (!$record) {
        $notFound = true;
    }
}

$baseUrl = rtrim((string) ($appConfig['base_url'] ?? 'http://localhost/cert-generator'), '/');
$canonicalUrl = $record
    ? $baseUrl . '/verify.php?cert=' . urlencode((string) $record['cert_id'])
    : $baseUrl . '/verify.php';

$ogTitle = $record
    ? 'Verified Certificate: ' . (string) $record['fullname'] . ' — ' . (string) $record['event_name']
    : 'Verify Certificate';

$ogDescription = $record
    ? trim(
        (string) ($record['event_caption'] ?? '') . ' ' .
        'Role: ' . (string) $record['profile_role'] . ' | Organizer: ' . (string) $record['organizer'] .
        (!empty($record['footer_note']) ? ' | ' . (string) $record['footer_note'] : '')
      )
    : 'Look up and verify an issued event certificate.';

// Point og:image to a public image URL (e.g., storage/certs/{cert_id}.png if web-accessible, or download inline route)
$ogImage = $record
    ? $baseUrl . '/download.php?cert=' . urlencode((string) $record['cert_id']) . '&inline=1'
    : $baseUrl . '/assets/img/og-default.png';

$linkedinShareUrl = $record
    ? 'https://www.linkedin.com/sharing/share-offsite/?url=' . urlencode($canonicalUrl)
    : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($ogTitle, ENT_QUOTES, 'UTF-8') ?></title>

    <meta property="og:type" content="website">
    <meta property="og:title" content="<?= htmlspecialchars($ogTitle, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:description" content="<?= htmlspecialchars($ogDescription, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:url" content="<?= htmlspecialchars($canonicalUrl, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:image" content="<?= htmlspecialchars($ogImage, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="twitter:card" content="summary_large_image">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-dark bg-dark mb-4">
    <div class="container">
        <a class="navbar-brand" href="index.php">CertPortal</a>
        <div class="d-flex gap-2">
            <a class="btn btn-outline-light btn-sm" href="claim.php">Claim Certificate</a>
        </div>
    </div>
</nav>

<main class="container pb-5">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="card shadow-sm mb-4">
                <div class="card-body p-4">
                    <h1 class="h4 mb-3">Certificate Verification</h1>
                    <form method="get" action="verify.php" class="row g-2">
                        <div class="col-sm-9">
                            <input type="text" name="cert" class="form-control"
                                   placeholder="Enter Certificate ID (e.g., CERT-2026-1A2B3C4D)"
                                   value="<?= htmlspecialchars($certIdInput, ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>
                        <div class="col-sm-3 d-grid">
                            <button type="submit" class="btn btn-primary">Verify</button>
                        </div>
                    </form>
                </div>
            </div>

            <?php if ($notFound): ?>
                <div class="alert alert-warning">
                    No issued certificate matched ID <strong><?= htmlspecialchars($certIdInput, ENT_QUOTES, 'UTF-8') ?></strong>.
                </div>
            <?php elseif ($record): ?>
                <div class="card shadow-sm">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
                            <div>
                                <span class="badge text-bg-success mb-1">Verified Authentic</span>
                                <h2 class="h5 mb-0"><?= htmlspecialchars((string) $record['fullname'], ENT_QUOTES, 'UTF-8') ?></h2>
                            </div>
                            <span class="text-muted small">
                                ID: <strong><?= htmlspecialchars((string) $record['cert_id'], ENT_QUOTES, 'UTF-8') ?></strong>
                            </span>
                        </div>

                        <dl class="row small mb-3">
                            <dt class="col-sm-4">Event</dt>
                            <dd class="col-sm-8"><?= htmlspecialchars((string) $record['event_name'], ENT_QUOTES, 'UTF-8') ?></dd>

                            <dt class="col-sm-4">Role</dt>
                            <dd class="col-sm-8"><?= htmlspecialchars((string) $record['profile_role'], ENT_QUOTES, 'UTF-8') ?></dd>

                            <dt class="col-sm-4">Organizer</dt>
                            <dd class="col-sm-8"><?= htmlspecialchars((string) $record['organizer'], ENT_QUOTES, 'UTF-8') ?></dd>

                            <dt class="col-sm-4">Issue Date</dt>
                            <dd class="col-sm-8"><?= htmlspecialchars((string) $record['issue_date'], ENT_QUOTES, 'UTF-8') ?></dd>

                            <?php if (!empty($record['event_caption'])): ?>
                                <dt class="col-sm-4">Caption</dt>
                                <dd class="col-sm-8"><?= htmlspecialchars((string) $record['event_caption'], ENT_QUOTES, 'UTF-8') ?></dd>
                            <?php endif; ?>
                        </dl>

                        <img src="<?= htmlspecialchars($ogImage, ENT_QUOTES, 'UTF-8') ?>"
                             alt="Verified Certificate"
                             class="img-fluid border rounded mb-3">

                        <div class="d-flex flex-wrap gap-2">
                            <a href="download.php?cert=<?= urlencode((string) $record['cert_id']) ?>" class="btn btn-success">
                                Download PNG
                            </a>
                            <a href="<?= htmlspecialchars($linkedinShareUrl, ENT_QUOTES, 'UTF-8') ?>"
                               target="_blank" rel="noopener noreferrer" class="btn btn-primary">
                                Share on LinkedIn
                            </a>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</main>
</body>
</html>