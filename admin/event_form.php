<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/csrf.php';

$adminUser = require_admin($pdo);
$editId = isset($_GET['id']) ? (int) $_GET['id'] : (int) ($_POST['id'] ?? 0);
$isEdit = $editId > 0;

$pageTitle = ($isEdit ? 'Edit Event' : 'Create Event') . ' — CertPortal';
$activeNav = 'admin';

$defaultTemplateConfig = json_encode([
    'canvas' => [
        'width' => (int) ($appConfig['default_canvas']['width'] ?? 1600),
        'height' => (int) ($appConfig['default_canvas']['height'] ?? 1131),
        'bg_color' => (string) ($appConfig['default_canvas']['bg_color'] ?? '#ffffff'),
        'font_file' => (string) ($appConfig['default_canvas']['font_file'] ?? 'assets/fonts/DejaVuSans-Bold.ttf'),
    ],
    'fields' => [
        'fullname' => ['x_pct' => 50.0, 'y_pct' => 42.0, 'size' => 44, 'color' => '#111827', 'align' => 'center'],
        'profile_role' => ['x_pct' => 50.0, 'y_pct' => 50.0, 'size' => 22, 'color' => '#2563eb', 'align' => 'center'],
        'event_name' => ['x_pct' => 50.0, 'y_pct' => 58.0, 'size' => 26, 'color' => '#0f172a', 'align' => 'center'],
        'cert_body' => ['x_pct' => 50.0, 'y_pct' => 66.0, 'size' => 18, 'color' => '#334155', 'align' => 'center'],
        'organizer' => ['x_pct' => 28.0, 'y_pct' => 82.0, 'size' => 18, 'color' => '#111827', 'align' => 'center'],
        'issue_date' => ['x_pct' => 72.0, 'y_pct' => 82.0, 'size' => 18, 'color' => '#111827', 'align' => 'center'],
        'cert_id' => ['x_pct' => 50.0, 'y_pct' => 92.0, 'size' => 14, 'color' => '#6b7280', 'align' => 'center'],
    ],
], JSON_UNESCAPED_SLASHES);

$form = [
    'name' => '',
    'start_date' => date('Y-m-d'),
    'start_time' => '09:00',
    'end_date' => date('Y-m-d'),
    'end_time' => '17:00',
    'organizer' => '',
    'cert_body' => '',
    'background_image' => 'storage/backgrounds/default-cert.png',
    'event_caption' => '',
    'footer_note' => '',
    'template_config' => $defaultTemplateConfig,
];

if ($isEdit) {
    $stmt = $pdo->prepare('SELECT * FROM events WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $editId]);
    $existingEvent = $stmt->fetch();
    if (!$existingEvent) {
        http_response_code(404);
        exit('Event not found.');
    }
    $form = array_merge($form, $existingEvent);
    $form['start_time'] = substr((string) ($form['start_time'] ?? ''), 0, 5);
    $form['end_time'] = substr((string) ($form['end_time'] ?? ''), 0, 5);
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token((string) ($_POST['csrf_token'] ?? ''))) {
        $errors[] = 'Invalid session token. Please refresh and try again.';
    }

    $form['name'] = trim((string) ($_POST['name'] ?? ''));
    $form['start_date'] = trim((string) ($_POST['start_date'] ?? ''));
    $form['start_time'] = trim((string) ($_POST['start_time'] ?? ''));
    $form['end_date'] = trim((string) ($_POST['end_date'] ?? ''));
    $form['end_time'] = trim((string) ($_POST['end_time'] ?? ''));
    $form['organizer'] = trim((string) ($_POST['organizer'] ?? ''));
    $form['cert_body'] = trim((string) ($_POST['cert_body'] ?? ''));
    $form['event_caption'] = trim((string) ($_POST['event_caption'] ?? ''));
    $form['footer_note'] = trim((string) ($_POST['footer_note'] ?? ''));

    if ($form['name'] === '' || mb_strlen($form['name']) > 200) {
        $errors[] = 'Event name is required (maximum 200 characters).';
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $form['start_date'])) {
        $errors[] = 'Valid start date (YYYY-MM-DD) is required.';
    }
    if ($form['end_date'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $form['end_date'])) {
        $errors[] = 'End date must be YYYY-MM-DD.';
    }
    if ($form['organizer'] === '' || mb_strlen($form['organizer']) > 150) {
        $errors[] = 'Organizer name is required (maximum 150 characters).';
    }
    if ($form['cert_body'] === '') {
        $errors[] = 'Certificate body text is required.';
    }

    if (!empty($_FILES['background_file']['name'])) {
        $fileErr = (int) ($_FILES['background_file']['error'] ?? UPLOAD_ERR_NO_FILE);
        $tmpName = (string) ($_FILES['background_file']['tmp_name'] ?? '');
        $fileSize = (int) ($_FILES['background_file']['size'] ?? 0);

        if ($fileErr !== UPLOAD_ERR_OK || !is_uploaded_file($tmpName)) {
            $errors[] = 'Background image upload failed.';
        } elseif ($fileSize > 8 * 1024 * 1024) {
            $errors[] = 'Background image must be 8 MB or smaller.';
        } else {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($tmpName) ?: '';
            $ext = match ($mime) {
                'image/png' => 'png',
                'image/jpeg' => 'jpg',
                'image/webp' => 'webp',
                default => '',
            };
            if ($ext === '') {
                $errors[] = 'Background image must be PNG, JPG, or WebP.';
            } else {
                $bgDir = (string) ($appConfig['paths']['backgrounds'] ?? (__DIR__ . '/../storage/backgrounds'));
                if (!is_dir($bgDir)) {
                    mkdir($bgDir, 0755, true);
                }
                $filename = 'event-bg-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
                $destPath = rtrim($bgDir, '/\\') . '/' . $filename;
                if (!move_uploaded_file($tmpName, $destPath)) {
                    $errors[] = 'Could not save uploaded background image.';
                } else {
                    $form['background_image'] = 'storage/backgrounds/' . $filename;
                }
            }
        }
    }

    if (empty($errors)) {
        $startTimeDb = $form['start_time'] !== '' ? (strlen($form['start_time']) === 5 ? $form['start_time'] . ':00' : $form['start_time']) : null;
        $endDateDb = $form['end_date'] !== '' ? $form['end_date'] : null;
        $endTimeDb = $form['end_time'] !== '' ? (strlen($form['end_time']) === 5 ? $form['end_time'] . ':00' : $form['end_time']) : null;

        if ($isEdit) {
            $upd = $pdo->prepare(
                'UPDATE events
                 SET name = :name,
                     start_date = :start_date,
                     start_time = :start_time,
                     end_date = :end_date,
                     end_time = :end_time,
                     organizer = :organizer,
                     cert_body = :cert_body,
                     background_image = :background_image,
                     event_caption = :event_caption,
                     footer_note = :footer_note
                 WHERE id = :id'
            );
            $upd->execute([
                ':name' => $form['name'],
                ':start_date' => $form['start_date'],
                ':start_time' => $startTimeDb,
                ':end_date' => $endDateDb,
                ':end_time' => $endTimeDb,
                ':organizer' => $form['organizer'],
                ':cert_body' => $form['cert_body'],
                ':background_image' => $form['background_image'],
                ':event_caption' => $form['event_caption'] !== '' ? $form['event_caption'] : null,
                ':footer_note' => $form['footer_note'] !== '' ? $form['footer_note'] : null,
                ':id' => $editId,
            ]);
            redirect_to('admin/canvas_builder.php?event_id=' . $editId);
        } else {
            $ins = $pdo->prepare(
                'INSERT INTO events (
                    name, start_date, start_time, end_date, end_time,
                    organizer, cert_body, background_image, event_caption, footer_note,
                    template_config, created_by
                 ) VALUES (
                    :name, :start_date, :start_time, :end_date, :end_time,
                    :organizer, :cert_body, :background_image, :event_caption, :footer_note,
                    :template_config, :created_by
                 )'
            );
            $ins->execute([
                ':name' => $form['name'],
                ':start_date' => $form['start_date'],
                ':start_time' => $startTimeDb,
                ':end_date' => $endDateDb,
                ':end_time' => $endTimeDb,
                ':organizer' => $form['organizer'],
                ':cert_body' => $form['cert_body'],
                ':background_image' => $form['background_image'],
                ':event_caption' => $form['event_caption'] !== '' ? $form['event_caption'] : null,
                ':footer_note' => $form['footer_note'] !== '' ? $form['footer_note'] : null,
                ':template_config' => $defaultTemplateConfig,
                ':created_by' => (int) $adminUser['id'],
            ]);
            $newId = (int) $pdo->lastInsertId();
            redirect_to('admin/canvas_builder.php?event_id=' . $newId);
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h1 class="h4 mb-0"><?= $isEdit ? 'Edit Event' : 'Create Event' ?></h1>
                        <a href="admin/events.php" class="btn btn-sm btn-outline-secondary">Back to Events</a>
                    </div>

                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-danger">
                            <ul class="mb-0">
                                <?php foreach ($errors as $err): ?>
                                    <li><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <form method="post" action="admin/event_form.php<?= $isEdit ? '?id=' . $editId : '' ?>"
                          enctype="multipart/form-data" novalidate>
                        <?= csrf_field() ?>
                        <?php if ($isEdit): ?>
                            <input type="hidden" name="id" value="<?= $editId ?>">
                        <?php endif; ?>

                        <div class="mb-3">
                            <label for="name" class="form-label">Event Name</label>
                            <input type="text" name="name" id="name" class="form-control"
                                   value="<?= htmlspecialchars((string) $form['name'], ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-sm-6 col-md-3">
                                <label for="start_date" class="form-label">Start Date</label>
                                <input type="date" name="start_date" id="start_date" class="form-control"
                                       value="<?= htmlspecialchars((string) $form['start_date'], ENT_QUOTES, 'UTF-8') ?>" required>
                            </div>
                            <div class="col-sm-6 col-md-3">
                                <label for="start_time" class="form-label">Start Time</label>
                                <input type="time" name="start_time" id="start_time" class="form-control"
                                       value="<?= htmlspecialchars((string) $form['start_time'], ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="col-sm-6 col-md-3">
                                <label for="end_date" class="form-label">End Date</label>
                                <input type="date" name="end_date" id="end_date" class="form-control"
                                       value="<?= htmlspecialchars((string) $form['end_date'], ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="col-sm-6 col-md-3">
                                <label for="end_time" class="form-label">End Time</label>
                                <input type="time" name="end_time" id="end_time" class="form-control"
                                       value="<?= htmlspecialchars((string) $form['end_time'], ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="organizer" class="form-label">Organizer</label>
                            <input type="text" name="organizer" id="organizer" class="form-control"
                                   value="<?= htmlspecialchars((string) $form['organizer'], ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>

                        <div class="mb-3">
                            <label for="cert_body" class="form-label">Certificate Body Text</label>
                            <textarea name="cert_body" id="cert_body" rows="3" class="form-control" required><?= htmlspecialchars((string) $form['cert_body'], ENT_QUOTES, 'UTF-8') ?></textarea>
                        </div>

                        <div class="mb-3">
                            <label for="background_file" class="form-label">Background Image (PNG, JPG, WebP)</label>
                            <input type="file" name="background_file" id="background_file" class="form-control" accept="image/png,image/jpeg,image/webp">
                            <div class="form-text">
                                Current path: <code><?= htmlspecialchars((string) $form['background_image'], ENT_QUOTES, 'UTF-8') ?></code>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="event_caption" class="form-label">Event / LinkedIn Share Caption</label>
                            <input type="text" name="event_caption" id="event_caption" class="form-control"
                                   value="<?= htmlspecialchars((string) $form['event_caption'], ENT_QUOTES, 'UTF-8') ?>">
                        </div>

                        <div class="mb-4">
                            <label for="footer_note" class="form-label">Footer Note</label>
                            <input type="text" name="footer_note" id="footer_note" class="form-control"
                                   value="<?= htmlspecialchars((string) $form['footer_note'], ENT_QUOTES, 'UTF-8') ?>">
                        </div>

                        <button type="submit" class="btn btn-primary">
                            <?= $isEdit ? 'Save & Open Canvas Builder' : 'Create & Open Canvas Builder' ?>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>