<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/csrf.php';

require_admin($pdo);
$pageTitle = 'Manage Events — CertPortal';
$activeNav = 'admin';

$flashSuccess = '';
$flashError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_event') {
    if (!verify_csrf_token((string) ($_POST['csrf_token'] ?? ''))) {
        $flashError = 'Invalid session token.';
    } else {
        $deleteId = (int) ($_POST['event_id'] ?? 0);
        if ($deleteId > 0) {
            $delStmt = $pdo->prepare('DELETE FROM events WHERE id = :id');
            $delStmt->execute([':id' => $deleteId]);
            $flashSuccess = 'Event deleted.';
        }
    }
}

$eventsStmt = $pdo->query(
    'SELECT e.*,
            (SELECT COUNT(*) FROM event_profiles ep WHERE ep.event_id = e.id) AS profile_count,
            (SELECT COUNT(*)
             FROM issued_certificates ic
             INNER JOIN event_profiles ep2 ON ep2.id = ic.profile_id
             WHERE ep2.event_id = e.id) AS cert_count
     FROM events e
     ORDER BY e.start_date DESC, e.id DESC'
);
$events = $eventsStmt->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="container py-5">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <h1 class="h3 mb-0">Events &amp; Certificate Templates</h1>
        <div class="d-flex gap-2">
            <a href="admin/dashboard.php" class="btn btn-outline-secondary">Dashboard</a>
            <a href="admin/event_form.php" class="btn btn-primary">+ Create Event</a>
        </div>
    </div>

    <?php if ($flashSuccess !== ''): ?>
        <div class="alert alert-success"><?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <?php if ($flashError !== ''): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Event</th>
                        <th>Dates &amp; Times</th>
                        <th>Organizer</th>
                        <th>Profiles / Certs</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($events)): ?>
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4">
                                No events found. Click <strong>+ Create Event</strong> to get started.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($events as $ev): ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold"><?= htmlspecialchars((string) $ev['name'], ENT_QUOTES, 'UTF-8') ?></div>
                                    <?php if (!empty($ev['event_caption'])): ?>
                                        <div class="small text-muted"><?= htmlspecialchars((string) $ev['event_caption'], ENT_QUOTES, 'UTF-8') ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="small">
                                    <div><strong>Start:</strong> <?= htmlspecialchars((string) $ev['start_date'], ENT_QUOTES, 'UTF-8') ?> <?= htmlspecialchars((string) ($ev['start_time'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                                    <?php if (!empty($ev['end_date']) || !empty($ev['end_time'])): ?>
                                        <div><strong>End:</strong> <?= htmlspecialchars((string) ($ev['end_date'] ?? ''), ENT_QUOTES, 'UTF-8') ?> <?= htmlspecialchars((string) ($ev['end_time'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars((string) $ev['organizer'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="small">
                                    <?= (int) $ev['profile_count'] ?> profiles /
                                    <strong><?= (int) $ev['cert_count'] ?></strong> certs
                                </td>
                                <td class="text-end">
                                    <div class="btn-group btn-group-sm">
                                        <a href="admin/canvas_builder.php?event_id=<?= (int) $ev['id'] ?>" class="btn btn-primary">
                                            Design Canvas
                                        </a>
                                        <a href="admin/event_form.php?id=<?= (int) $ev['id'] ?>" class="btn btn-outline-secondary">
                                            Edit
                                        </a>
                                        <a href="admin/profiles.php?event_id=<?= (int) $ev['id'] ?>" class="btn btn-outline-info">
                                            Profiles
                                        </a>
                                    </div>
                                    <form method="post" action="admin/events.php" class="d-inline"
                                          onsubmit="return confirm('Delete this event and related profiles/certificates?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_event">
                                        <input type="hidden" name="event_id" value="<?= (int) $ev['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>