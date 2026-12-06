<?php
/**
 * Kartu penjelasan saat pendaftaran tutorial tidak boleh dilanjutkan.
 * Variabel: $block (hasil tutorialRegulerRegistrationBlock). Pemanggil melakukan exit sesudahnya.
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    http_response_code(403);
}
header('Cache-Control: private, no-store');
include __DIR__ . '/header.php';
?>
<h2 class="page-title"><?= PAGE_TITLE ?></h2>
<section class="card" id="tutorial-registration-blocked" data-reason="<?= htmlspecialchars($block['reason'], ENT_QUOTES, 'UTF-8') ?>" style="border-top:4px solid #d97706;">
    <div class="card-body" style="text-align:center;padding:32px 24px;">
        <div style="font-size:36px;margin-bottom:12px;" aria-hidden="true"><?= $block['icon'] ?></div>
        <h3 style="color:#92400e;margin:0 0 12px;"><?= htmlspecialchars($block['title'], ENT_QUOTES, 'UTF-8') ?></h3>
        <p style="margin:0 0 24px;line-height:1.7;color:#475569;"><?= htmlspecialchars($block['message'], ENT_QUOTES, 'UTF-8') ?></p>
        <div style="display:flex;justify-content:center;flex-wrap:wrap;gap:12px;">
            <a href="<?= BASE_URL . $block['link'] ?>" class="btn btn-primary" style="width:auto;"><?= htmlspecialchars($block['label'], ENT_QUOTES, 'UTF-8') ?></a>
            <a href="<?= BASE_URL ?>/dashboard.php" class="btn btn-secondary" style="width:auto;">Kembali ke Dashboard</a>
        </div>
    </div>
</section>
<?php include __DIR__ . '/footer.php'; ?>
