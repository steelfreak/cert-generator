<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';

$adminUser = require_admin($pdo);
$pageTitle = 'Admin Dashboard — CertPortal';
$activeNav = 'admin';

$stats = [
    'events' => 0,
    'pending_profiles' => 0,
    'approved_profiles' => 0,
    'issued_certs' => 0,
    'users' => 0,
];

$stats['events'] = (int) $pdo->query('SELECT COUNT(*) FROM events')->fetchColumn();
$stats['pending_profiles'] = (int) $pdo->query("SELECT COUNT(*) FROM event_profiles WHERE status = 'Pending'")->fetchColumn();
$stats['approved_profiles'] = (int) $pdo->query("SELECT COUNT(*) FROM event_profiles WHERE status = 'Approved'")->fetchColumn();
$stats['issued_certs'] = (int) $pdo->query('SELECT COUNT(*) FROM issued_certificates')->fetchColumn();
$stats['users'] = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();

$recentProfilesStmt = $pdo->query(
    'SELECT ep.id, ep.role, ep.status, ep.created_at,
            u.username, u.fullname, u.email,
            e.name AS event_name
     FROM event_profiles ep
     INNER JOIN users u ON u.id = ep.user_id
     INNER JOIN events e ON e.id = ep.event_id
     ORDER BY ep.id DESC
     LIMIT 8'
);
$recentProfiles = $recentProfilesStmt->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="container py-5">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h3 mb-1">Admin Dashboard</h1>
            <p class="text-muted small mb-0">
                Signed in as <?= htmlspecialchars((string) $adminUser['fullname'], ENT_QUOTES, 'UTF-8') ?>
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="admin/event_form.php" class="btn btn-primary">+ New Event</a>
            <a href="admin/events.php" class="btn btn-outline-dark">Manage Events &amp; Canvas</a>
            <a href="admin/profiles.php" class="btn btn-outline-primary">
                Profile Approvals
                <?php if ($stats['pending_profiles'] > 0): ?>
                    <span class="badge text-bg-warning ms-1"><?= $stats['pending_profiles'] ?></span>
                <?php endif; ?>
            </a>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Total Events</div>
                    <div class="fs-3 fw-bold"><?= $stats['events'] ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Pending Profiles</div>
                    <div class="fs-3 fw-bold text-warning"><?= $stats['pending_profiles'] ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Approved Profiles</div>
                    <div class="fs-3 fw-bold text-success"><?= $stats['approved_profiles'] ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Issued Certificates</div>
                    <div class="fs-3 fw-bold text-primary"><?= $stats['issued_certs'] ?></div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <h2 class="h6 mb-0">Recent Event Profile Requests</h2>
            <a href="admin/profiles.php" class="small">View all</a>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>User</th>
                        <th>Event</th>
                        <th>Role</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recentProfiles)): ?>
                        <tr>
                            <td colspan="4" class="text-center text-muted py-4">No event profiles yet.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($recentProfiles as $rp): ?>
                            <?php
                            $badge = match ($rp['status']) {
                                'Approved' => 'text-bg-success',
                                'Rejected' => 'text-bg-danger',
                                default => 'text-bg-warning',
                            };
                            ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold"><?= htmlspecialchars((string) $rp['fullname'], ENT_QUOTES, 'UTF-8') ?></div>
                                    <div class="small text-muted"><?= htmlspecialchars((string) $rp['email'], ENT_QUOTES, 'UTF-8') ?></div>
                                </td>
                                <td><?= htmlspecialchars((string) $rp['event_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><span class="badge text-bg-secondary"><?= htmlspecialchars((string) $rp['role'], ENT_QUOTES, 'UTF-8') ?></span></td>
                                <td><span class="badge <?= $badge ?>"><?= htmlspecialchars((string) $rp['status'], ENT_QUOTES, 'UTF-8') ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>