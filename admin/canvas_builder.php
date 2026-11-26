<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/csrf.php';

require_admin($pdo);

$eventId = isset($_GET['event_id']) ? (int) $_GET['event_id'] : 0;
$eventsList = $pdo->query('SELECT id, name, start_date FROM events ORDER BY start_date DESC, id DESC')->fetchAll();

if ($eventId <= 0 && !empty($eventsList)) {
    $eventId = (int) $eventsList[0]['id'];
}

if ($eventId <= 0) {
    redirect_to('admin/event_form.php');
}

$stmt = $pdo->prepare('SELECT * FROM events WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $eventId]);
$event = $stmt->fetch();

if (!$event) {
    http_response_code(404);
    exit('Event not found.');
}

$pageTitle = 'Canvas Builder — ' . (string) $event['name'];
$activeNav = 'admin';
$extraScripts = ['assets/js/canvas_builder.js'];

$decodedConfig = is_string($event['template_config'])
    ? json_decode($event['template_config'], true)
    : [];

if (!is_array($decodedConfig)) {
    $decodedConfig = [];
}

$canvasCfg = is_array($decodedConfig['canvas'] ?? null) ? $decodedConfig['canvas'] : [];
$fieldsCfg = is_array($decodedConfig['fields'] ?? null) ? $decodedConfig['fields'] : [];

$sampleTexts = [
    'fullname' => 'Amina Okello',
    'profile_role' => 'Fellow',
    'event_name' => (string) $event['name'],
    'cert_body' => (string) $event['cert_body'],
    'organizer' => (string) $event['organizer'],
    'issue_date' => date('Y-m-d'),
    'cert_id' => 'CERT-2026-SAMPLE01',
];

$defaultFields = [
    'fullname' => ['x_pct' => 50.0, 'y_pct' => 42.0, 'size' => 44, 'color' => '#111827', 'align' => 'center'],
    'profile_role' => ['x_pct' => 50.0, 'y_pct' => 50.0, 'size' => 22, 'color' => '#2563eb', 'align' => 'center'],
    'event_name' => ['x_pct' => 50.0, 'y_pct' => 58.0, 'size' => 26, 'color' => '#0f172a', 'align' => 'center'],
    'cert_body' => ['x_pct' => 50.0, 'y_pct' => 66.0, 'size' => 18, 'color' => '#334155', 'align' => 'center'],
    'organizer' => ['x_pct' => 28.0, 'y_pct' => 82.0, 'size' => 18, 'color' => '#111827', 'align' => 'center'],
    'issue_date' => ['x_pct' => 72.0, 'y_pct' => 82.0, 'size' => 18, 'color' => '#111827', 'align' => 'center'],
    'cert_id' => ['x_pct' => 50.0, 'y_pct' => 92.0, 'size' => 14, 'color' => '#6b7280', 'align' => 'center'],
];

foreach ($defaultFields as $k => $def) {
    if (!isset($fieldsCfg[$k]) || !is_array($fieldsCfg[$k])) {
        $fieldsCfg[$k] = $def;
    } else {
        $fieldsCfg[$k] = array_merge($def, $fieldsCfg[$k]);
    }
}

$normalizedConfig = [
    'canvas' => [
        'width' => max(400, min(5000, (int) ($canvasCfg['width'] ?? 1600))),
        'height' => max(300, min(5000, (int) ($canvasCfg['height'] ?? 1131))),
        'bg_color' => (string) ($canvasCfg['bg_color'] ?? '#ffffff'),
        'font_file' => (string) ($canvasCfg['font_file'] ?? 'assets/fonts/DejaVuSans-Bold.ttf'),
    ],
    'fields' => $fieldsCfg,
];

$savedFlag = isset($_GET['saved']) && $_GET['saved'] === '1';

require_once __DIR__ . '/../includes/header.php';
?>
<div class="container-fluid py-4 px-lg-5">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h1 class="h4 mb-0">Certificate Canvas Builder</h1>
            <div class="small text-muted">Event: <strong><?= htmlspecialchars((string) $event['name'], ENT_QUOTES, 'UTF-8') ?></strong></div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="admin/events.php" class="btn btn-sm btn-outline-secondary">Back to Events</a>
            <a href="claim.php?event_id=<?= (int) $event['id'] ?>" class="btn btn-sm btn-outline-primary">Preview Claim Flow</a>
        </div>
    </div>

    <?php if ($savedFlag): ?>
        <div class="alert alert-success">Canvas configuration saved to MySQL. User certificates will now use this layout.</div>
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card shadow-sm">
                <div class="card-body">
                    <div class="small text-muted mb-2">
                        Drag fields on the canvas to position them. Coordinates are stored as percentages so layouts scale across screen and print sizes.
                    </div>
                    <div id="certCanvasStage"
                         class="position-relative border rounded overflow-hidden mx-auto user-select-none"
                         style="width: 100%; max-width: 900px; aspect-ratio: <?= (int) $normalizedConfig['canvas']['width'] ?> / <?= (int) $normalizedConfig['canvas']['height'] ?>; background-color: <?= htmlspecialchars($normalizedConfig['canvas']['bg_color'], ENT_QUOTES, 'UTF-8') ?>;">
                        <?php if (!empty($event['background_image'])): ?>
                            <img id="certCanvasBg"
                                 src="<?= htmlspecialchars((string) $event['background_image'], ENT_QUOTES, 'UTF-8') ?>"
                                 alt="Certificate Background"
                                 class="w-100 h-100 object-fit-fill position-absolute top-0 start-0 pe-none">
                        <?php endif; ?>

                        <?php foreach ($fieldsCfg as $fieldKey => $fStyle): ?>
                            <?php
                            $xPct = (float) $fStyle['x_pct'];
                            $yPct = (float) $fStyle['y_pct'];
                            $size = (int) $fStyle['size'];
                            $color = (string) $fStyle['color'];
                            $align = (string) $fStyle['align'];
                            $tx = $align === 'center' ? '-50%' : ($align === 'right' ? '-100%' : '0%');
                            ?>
                            <div class="cert-draggable position-absolute px-2 py-1"
                                 data-field="<?= htmlspecialchars($fieldKey, ENT_QUOTES, 'UTF-8') ?>"
                                 style="left: <?= $xPct ?>%; top: <?= $yPct ?>%; transform: translate(<?= $tx ?>, 0); color: <?= htmlspecialchars($color, ENT_QUOTES, 'UTF-8') ?>; font-size: <?= max(12, min(64, (int) round($size * 0.6))) ?>px; text-align: <?= htmlspecialchars($align, ENT_QUOTES, 'UTF-8') ?>; cursor: grab; border: 1px dashed rgba(13,110,253,0.65); background: rgba(255,255,255,0.72); border-radius: 4px; white-space: nowrap;">
                                <?= htmlspecialchars((string) ($sampleTexts[$fieldKey] ?? $fieldKey), ENT_QUOTES, 'UTF-8') ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card shadow-sm">
                <div class="card-body">
                    <form id="canvasForm" method="post" action="admin/save_canvas.php">
                        <?= csrf_field() ?>
                        <input type="hidden" name="event_id" value="<?= (int) $event['id'] ?>">
                        <input type="hidden" name="template_config_json" id="templateConfigJson"
                               value="<?= htmlspecialchars((string) json_encode($normalizedConfig, JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>">

                        <h2 class="h6 mb-3">Canvas Settings</h2>
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label for="canvasWidth" class="form-label small">Width (px)</label>
                                <input type="number" id="canvasWidth" class="form-control form-control-sm"
                                       min="400" max="5000" value="<?= (int) $normalizedConfig['canvas']['width'] ?>">
                            </div>
                            <div class="col-6">
                                <label for="canvasHeight" class="form-label small">Height (px)</label>
                                <input type="number" id="canvasHeight" class="form-control form-control-sm"
                                       min="300" max="5000" value="<?= (int) $normalizedConfig['canvas']['height'] ?>">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="canvasBgColor" class="form-label small">Canvas Background Color</label>
                            <input type="color" id="canvasBgColor" class="form-control form-control-color w-100"
                                   value="<?= htmlspecialchars($normalizedConfig['canvas']['bg_color'], ENT_QUOTES, 'UTF-8') ?>">
                        </div>

                        <div class="mb-4">
                            <label for="canvasFontFile" class="form-label small">GD Font File</label>
                            <select id="canvasFontFile" class="form-select form-select-sm">
                                <?php
                                $fontOptions = [
                                    'assets/fonts/DejaVuSans-Bold.ttf' => 'DejaVu Sans Bold',
                                    'assets/fonts/DejaVuSans.ttf' => 'DejaVu Sans Regular',
                                    'assets/fonts/PlayfairDisplay-Bold.ttf' => 'Playfair Display Bold',
                                ];
                                foreach ($fontOptions as $fPath => $fLabel):
                                ?>
                                    <option value="<?= htmlspecialchars($fPath, ENT_QUOTES, 'UTF-8') ?>"
                                        <?= $normalizedConfig['canvas']['font_file'] === $fPath ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($fLabel, ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <hr>
                        <h2 class="h6 mb-2">Selected Entity Styling</h2>
                        <div class="mb-2">
                            <label for="activeFieldSelect" class="form-label small">Entity</label>
                            <select id="activeFieldSelect" class="form-select form-select-sm">
                                <?php foreach (array_keys($fieldsCfg) as $fKey): ?>
                                    <option value="<?= htmlspecialchars($fKey, ENT_QUOTES, 'UTF-8') ?>">
                                        <?= htmlspecialchars($fKey, ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label for="fieldFontSize" class="form-label small">Font Size (px)</label>
                                <input type="number" id="fieldFontSize" class="form-control form-control-sm" min="8" max="200" value="24">
                            </div>
                            <div class="col-6">
                                <label for="fieldAlign" class="form-label small">Alignment</label>
                                <select id="fieldAlign" class="form-select form-select-sm">
                                    <option value="left">Left</option>
                                    <option value="center">Center</option>
                                    <option value="right">Right</option>
                                </select>
                            </div>
                        </div>

                        <div class="mb-4">
                            <label for="fieldColor" class="form-label small">Text Color</label>
                            <input type="color" id="fieldColor" class="form-control form-control-color w-100" value="#111827">
                        </div>

                        <button type="submit" class="btn btn-success w-100">Save Canvas Layout</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>