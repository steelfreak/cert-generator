<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/csrf.php';

$adminUser = require_admin($pdo);
$pageTitle = 'Event Profiles & Approvals — CertPortal';
$activeNav = 'admin';

$filterEventId = isset($_GET['event_id']) ? (int) $_GET['event_id'] : 0;
$filterStatus = (string) ($_GET['status'] ?? '');

$flashSuccess = '';
$flashError = '';

$allowedRoles = ['Organiser', 'Participant', 'Fellow'];
$allowedStatuses = ['Pending', 'Approved', 'Rejected'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token((string) ($_POST['csrf_token'] ?? ''))) {
        $flashError = 'Invalid session token.';
    } else {
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'assign_profile') {
            $usernameInput = trim((string) ($_POST['username'] ?? ''));
            $assignEventId = (int) ($_POST['event_id'] ?? 0);
            $assignRole = (string) ($_POST['role'] ?? 'Participant');
            $assignStatus = (string) ($_POST['status'] ?? 'Approved');

            if ($usernameInput === '' || $assignEventId <= 0) {
                $flashError = 'Username and event are required.';
            } elseif (!in_array($assignRole, $allowedRoles, true) || !in_array($assignStatus, $allowedStatuses, true)) {
                $flashError = 'Invalid role or status selection.';
            } else {
                $uStmt = $pdo->prepare('SELECT id FROM users WHERE username = :username LIMIT 1');
                $uStmt->execute([':username' => $usernameInput]);
                $targetUser = $uStmt->fetch();

                if (!$targetUser) {
                    $flashError = 'User with username "' . htmlspecialchars($usernameInput, ENT_QUOTES, 'UTF-8') . '" not found.';
                } else {
                    $ups = $pdo->prepare(
                        'INSERT INTO event_profiles (user_id, event_id, role, status, reviewed_by, reviewed_at)
                         VALUES (:user_id, :event_id, :role, :status, :reviewed_by, NOW())
                         ON DUPLICATE KEY UPDATE
                             role = VALUES(role),
                             status = VALUES(status),
                             reviewed_by = VALUES(reviewed_by),
                             reviewed_at = NOW()'
                    );
                    $ups->execute([
                        ':user_id' => (int) $targetUser['id'],
                        ':event_id' => $assignEventId,
                        ':role' => $assignRole,
                        ':status' => $assignStatus,
                        ':reviewed_by' => (int) $adminUser['id'],
                    ]);
                    $flashSuccess = 'Event profile saved.';
                }
            }
        } elseif ($action === 'update_profile') {
            $profileId = (int) ($_POST['profile_id'] ?? 0);
            $newRole = (string) ($_POST['role'] ?? 'Participant');
            $newStatus = (string) ($_POST['status'] ?? 'Pending');

            if ($profileId > 0 && in_array($newRole, $allowedRoles, true) && in_array($newStatus, $allowedStatuses, true)) {
                $upd = $pdo->prepare(
                    'UPDATE event_profiles
                     SET role = :role, status = :status, reviewed_by = :reviewed_by, reviewed_at = NOW()
                     WHERE id = :id'
                );
                $upd->execute([
                    ':role' => $newRole,
                    ':status' => $newStatus,
                    ':reviewed_by' => (int) $adminUser['id'],
                    ':id' => $profileId,
                ]);
                $flashSuccess = 'Profile status updated.';
            }
        }
    }
}

$events = $pdo->query('SELECT id, name, start_date FROM events ORDER BY start_date DESC, name ASC')->fetchAll();

$whereClauses = [];
$params = [];
if ($filterEventId > 0) {
    $whereClauses[] = 'ep.event_id = :filter_event_id';
    $params[':filter_event_id'] = $filterEventId;
}
if (in_array($filterStatus, $allowedStatuses, true)) {
    $whereClauses[] = 'ep.status = :filter_status';
    $params[':filter_status'] = $filterStatus;
}

$sql = 'SELECT ep.id, ep.role, ep.status, ep.reviewed_at,
               u.username, u.fullname, u.email, u.verified_email,
               e.name AS event_name
        FROM event_profiles ep
        INNER JOIN users u ON u.id = ep.user_id
        INNER JOIN events e ON e.id = ep.event_id';
if (!empty($whereClauses)) {
    $sql .= ' WHERE ' . implode(' AND ', $whereClauses);
}
$sql .= ' ORDER BY ep.id DESC';

$listStmt = $pdo->prepare($sql);
$listStmt->execute($params);
$profiles = $listStmt->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="container py-5">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <h1 class="h3 mb-0">Event Profiles &amp; Role Approvals</h1>
        <a href="admin/dashboard.php" class="btn btn-outline-secondary">Dashboard</a>
    </div>

    <?php if ($flashSuccess !== ''): ?>
        <div class="alert alert-success"><?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <?php if ($flashError !== ''): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <h2 class="h6 mb-3">Assign or Update User Event Profile</h2>
            <form method="post" action="admin/profiles.php" class="row g-2 align-items-end">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="assign_profile">

                <div class="col-md-3">
                    <label for="assign_username" class="form-label small">Username</label>
                    <input type="text" name="username" id="assign_username" class="form-control form-control-sm"
                           placeholder="e.g., kinenkey" required>
                </div>

                <div class="col-md-4">
                    <label for="assign_event_id" class="form-label small">Event</label>
                    <select name="event_id" id="assign_event_id" class="form-select form-select-sm" required>
                        <option value="">-- Select Event --</option>
                        <?php foreach ($events as $ev): ?>
                            <option value="<?= (int) $ev['id'] ?>" <?= $filterEventId === (int) $ev['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars((string) $ev['name'], ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-2">
                    <label for="assign_role" class="form-label small">Role</label>
                    <select name="role" id="assign_role" class="form-select form-select-sm">
                        <?php foreach ($allowedRoles as $r): ?>
                            <option value="<?= $r ?>"><?= $r ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-2">
                    <label for="assign_status" class="form-label small">Status</label>
                    <select name="status" id="assign_status" class="form-select form-select-sm">
                        <option value="Approved">Approved</option>
                        <option value="Pending">Pending</option>
                        <option value="Rejected">Rejected</option>
                    </select>
                </div>

                <div class="col-md-1 d-grid">
                    <button type="submit" class="btn btn-sm btn-primary">Save</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header bg-white">
            <form method="get" action="admin/profiles.php" class="row g-2 align-items-center">
                <div class="col-auto">
                    <select name="event_id" class="form-select form-select-sm">
                        <option value="0">All Events</option>
                        <?php foreach ($events as $ev): ?>
                            <option value="<?= (int) $ev['id'] ?>" <?= $filterEventId === (int) $ev['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars((string) $ev['name'], ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-auto">
                    <select name="status" class="form-select form-select-sm">
                        <option value="">All Statuses</option>
                        <?php foreach ($allowedStatuses as $st): ?>
                            <option value="<?= $st ?>" <?= $filterStatus === $st ? 'selected' : '' ?>><?= $st ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-sm btn-outline-dark">Filter</button>
                </div>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>User</th>
                        <th>Email Verified</th>
                        <th>Event</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th class="text-end">Update</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($profiles)): ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">No matching event profiles.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($profiles as $p): ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold"><?= htmlspecialchars((string) $p['fullname'], ENT_QUOTES, 'UTF-8') ?></div>
                                    <div class="small text-muted">@<?= htmlspecialchars((string) $p['username'], ENT_QUOTES, 'UTF-8') ?> — <?= htmlspecialchars((string) $p['email'], ENT_QUOTES, 'UTF-8') ?></div>
                                </td>
                                <td>
                                    <?php if ((int) $p['verified_email'] === 1): ?>
                                        <span class="badge text-bg-success">Verified</span>
                                    <?php else: ?>
                                        <span class="badge text-bg-secondary">Unverified</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars((string) $p['event_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td colspan="3">
                                    <form method="post" action="admin/profiles.php" class="d-flex justify-content-end align-items-center gap-2">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="update_profile">
                                        <input type="hidden" name="profile_id" value="<?= (int) $p['id'] ?>">

                                        <select name="role" class="form-select form-select-sm w-auto">
                                            <?php foreach ($allowedRoles as $r): ?>
                                                <option value="<?= $r ?>" <?= $p['role'] === $r ? 'selected' : '' ?>><?= $r ?></option>
                                            <?php endforeach; ?>
                                        </select>

                                        <select name="status" class="form-select form-select-sm w-auto">
                                            <?php foreach ($allowedStatuses as $st): ?>
                                                <option value="<?= $st ?>" <?= $p['status'] === $st ? 'selected' : '' ?>><?= $st ?></option>
                                            <?php endforeach; ?>
                                        </select>

                                        <button type="submit" class="btn btn-sm btn-outline-primary">Apply</button>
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