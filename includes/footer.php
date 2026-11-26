<?php
declare(strict_types=1);

$extraScripts = is_array($extraScripts ?? null) ? $extraScripts : [];
?>
</main>

<footer class="bg-white border-top py-3 mt-5">
    <div class="container d-flex flex-wrap justify-content-between align-items-center small text-muted">
        <span><?= htmlspecialchars((string) ($appConfig['app_name'] ?? 'CertPortal'), ENT_QUOTES, 'UTF-8') ?></span>
        <span>&copy; <?= date('Y') ?> Event Certification &amp; Verification</span>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php foreach ($extraScripts as $scriptSrc): ?>
    <script src="<?= htmlspecialchars((string) $scriptSrc, ENT_QUOTES, 'UTF-8') ?>"></script>
<?php endforeach; ?>
</body>
</html>