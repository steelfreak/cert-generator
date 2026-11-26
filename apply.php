<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth_guard.php';
require_once __DIR__ . '/includes/csrf.php';

$currentUser = require_login($pdo);
$userId = (int) $currentUser['id'];

$pageTitle = 'Apply for Event Certificate — CertPortal';
$activeNav = 'apply';

$selectedEventId = isset($_REQUEST['event_id']) ? (int) $_REQUEST['event_id'] : 0;
$selectedRole = (string) ($_POST['role'] ?? 'Participant');
$allowedRoles = ['Organiser', 'Participant', 'Fellow'];

$errors = [];
$flashSuccess = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token((string) ($_POST['csrf_token'] ?? ''))) {
        $errors[] = 'Invalid session token. Please refresh and try again.';
    }

    if ($selectedEventId <= 0) {
        $errors[] = 'Please select an event.';
    }

    if (!in_array($selectedRole, $allowedRoles, true)) {
        $errors[] = 'Please select a valid role.';
    }

    if ((int) ($currentUser['verified_email'] ?? 0) !== 1) {
        $errors[] = 'Please verify your email address before applying for an event certificate.';
    }

    if (empty($errors)) {
        $evStmt = $pdo->prepare('SELECT id, name FROM events WHERE id = :id LIMIT 1');
        $evStmt->execute([':id' => $selectedEventId]);
        $targetEvent = $evStmt->fetch();

        if (!$targetEvent) {
            $errors[] = 'Selected event does not exist.';
        } else {
            $checkStmt = $pdo->prepare(
                'SELECT id, role, status FROM event_profiles WHERE user_id = :uid AND event_id = :eid LIMIT 1'
            );
            $checkStmt->execute([
                ':uid' => $userId,
                ':eid' => $selectedEventId,
            ]);
            $existing = $checkStmt->fetch();

            if ($existing) {
                if ($existing['status'] === 'Approved') {
                    $errors[] = 'You are already approved for this event. You can claim your certificate now.';
                } elseif ($existing['status'] === 'Pending') {
                    $upd = $pdo->prepare(
                        'UPDATE event_profiles SET role = :role WHERE id = :id'
                    );
                    $upd->execute([
                        ':role' => $selectedRole,
                        ':id' => (int) $existing['id'],
                    ]);
                    $flashSuccess = 'Your pending application role was updated and is awaiting admin approval.';
                } else {
                    // Allow re-applying if previously Rejected
                    $upd = $pdo->prepare(
                        "UPDATE event_profiles
                         SET role = :role, status = 'Pending', reviewed_by = NULL, reviewed_at = NULL
                         WHERE id = :id"
                    );
                    $upd->execute([
                        ':role' => $selectedRole,
                        ':id' => (int) $existing['id'],
                    ]);
                    $flashSuccess = 'Your re-application has been submitted and is pending admin approval.';
                }
            } else {
                $ins = $pdo->prepare(
                    "INSERT INTO event_profiles (user_id, event_id, role, status)
                     VALUES (:uid, :eid, :role, 'Pending')"
                );
                $ins->execute([
                    ':uid' => $userId,
                    ':eid' => $selectedEventId,
                    ':role' => $selectedRole,
                ]);
                $flashSuccess = 'Application submitted! An administrator will review and approve your profile.';
            }
        }
    }
}

$events = $pdo->query('SELECT id, name, start_date, organizer FROM events ORDER BY start_date DESC, name ASC')->fetchAll();

$myAppsStmt = $pdo->prepare(
    'SELECT ep.id, ep.role, ep.status, ep.created_at,
            e.id AS event_id, e.name AS event_name, e.start_date,
            ic.cert_id
     FROM event_profiles ep
     INNER JOIN events e ON e.id = ep.event_id
     LEFT JOIN issued_certificates ic ON ic.profile_id = ep.id
     WHERE ep.user_id = :uid
     ORDER BY ep.id DESC'
);
$myAppsStmt->execute([':uid' => $userId]);
$myApplications = $myAppsStmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>
<div class="container py-5">
    <div class="row g-4">
        <div class="col-lg-5">
            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <h1 class="h4 mb-3">Apply for Event Certificate</h1>
                    <p class="small text-muted">
                        Applying as <strong><?= htmlspecialchars((string) $currentUser['fullname'], ENT_QUOTES, 'UTF-8') ?></strong>
                        (<?= htmlspecialchars((string) $currentUser['email'], ENT_QUOTES, 'UTF-8') ?>)
                    </p>

                    <?php if ($flashSuccess !== ''): ?>
                        <div class="alert alert-success"><?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?></div>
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

                    <form method="post" action="apply.php" novalidate>
                        <?= csrf_field() ?>

                        <div class="mb-3">
                            <label for="event_id" class="form-label">Event</label>
                            <select name="event_id" id="event_id" class="form-select" required>
                                <option value="">-- Select Event --</option>
                                <?php foreach ($events as $ev): ?>
                                    <option value="<?= (int) $ev['id'] ?>" <?= $selectedEventId === (int) $ev['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($ev['name'] . ' (' . $ev['start_date'] . ')', ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-4">
                            <label for="role" class="form-label">Your Event Role</label>
                            <select name="role" id="role" class="form-select" required>
                                <?php foreach ($allowedRoles as $r): ?>
                                    <option value="<?= $r ?>" <?= $selectedRole === $r ? 'selected' : '' ?>><?= $r ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <button type="submit" class="btn btn-primary w-100">Submit Application</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card shadow-sm">
                <div class="card-header bg-white">
                    <h2 class="h6 mb-0">My Applications &amp; Certificates</h2>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Event</th>
                                <th>Role</th>
                                <th>Status</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($myApplications)): ?>
                                <tr>
                                    <td colspan="4" class="text-center text-muted py-4">
                                        You have not applied for any events yet.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($myApplications as $app): ?>
                                    <?php
                                    $badge = match ($app['status']) {
                                        'Approved' => 'text-bg-success',
                                        'Rejected' => 'text-bg-danger',
                                        default => 'text-bg-warning',
                                    };
                                    ?>
                                    <tr>
                                        <td>
                                            <div class="fw-semibold"><?= htmlspecialchars((string) $app['event_name'], ENT_QUOTES, 'UTF-8') ?></div>
                                            <div class="small text-muted"><?= htmlspecialchars((string) $app['start_date'], ENT_QUOTES, 'UTF-8') ?></div>
                                        </td>
                                        <td><?= htmlspecialchars((string) $app['role'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><span class="badge <?= $badge ?>"><?= htmlspecialchars((string) $app['status'], ENT_QUOTES, 'UTF-8') ?></span></td>
                                        <td class="text-end">
                                            <?php if ($app['status'] === 'Approved'): ?>
                                                <a href="claim.php?event_id=<?= (int) $app['event_id'] ?>" class="btn btn-sm btn-success">
                                                    <?= !empty($app['cert_id']) ? 'View / Download' : 'Claim Certificate' ?>
                                                </a>
                                            <?php elseif ($app['status'] === 'Pending'): ?>
                                                <span class="small text-muted">Awaiting approval</span>
                                            <?php else: ?>
                                                <span class="small text-danger">Rejected</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>