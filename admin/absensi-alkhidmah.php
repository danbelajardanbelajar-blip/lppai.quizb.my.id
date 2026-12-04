<?php
/**
 * Admin - Absensi Al Khidmah
 */
define('PAGE_TITLE', 'Absensi Al Khidmah');
require_once __DIR__ . '/../includes/auth.php';
requireAdmin();

$pdo = getDBConnection();
$nowWib = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
$today = $nowWib->format('Y-m-d');

// Load Config
$configFile = __DIR__ . '/../config_alkhidmah.json';
if (!file_exists($configFile)) {
    $defaultConfig = [
        'waktu_hadir_start' => '07:00:00',
        'waktu_hadir_end' => '10:00:00',
        'waktu_pulang_start' => '10:01:00',
        'waktu_pulang_end' => '12:00:00',
        'hari_aktif' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'],
        'latitude' => '-7.036009',
        'longitude' => '112.351515',
        'radius' => '100'
    ];
    file_put_contents($configFile, json_encode($defaultConfig, JSON_PRETTY_PRINT));
}
$config = json_decode(file_get_contents($configFile), true);

// Save Config
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_settings') {
    $config['waktu_hadir_start'] = $_POST['waktu_hadir_start'] ?? '07:00:00';
    $config['waktu_hadir_end'] = $_POST['waktu_hadir_end'] ?? '10:00:00';
    $config['waktu_pulang_start'] = $_POST['waktu_pulang_start'] ?? '10:01:00';
    $config['waktu_pulang_end'] = $_POST['waktu_pulang_end'] ?? '12:00:00';
    $config['hari_aktif'] = $_POST['hari_aktif'] ?? [];
    $config['latitude'] = $_POST['latitude'] ?? '-7.036009';
    $config['longitude'] = $_POST['longitude'] ?? '112.351515';
    $config['radius'] = $_POST['radius'] ?? '100';
    file_put_contents($configFile, json_encode($config, JSON_PRETTY_PRINT));
    header('Location: ' . BASE_URL . '/admin/absensi-alkhidmah.php?settings_saved=1');
    exit;
}

// Payload untuk QR Code hari ini (WIB)
$qrPayload = json_encode([
    'type' => 'alkhidmah',
    'date' => $today
]);

define('EXTRA_HEAD', '
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<style>
    @media print {
        body * { visibility: hidden; }
        #print-area, #print-area * { visibility: visible; }
        #print-area { position: absolute; left: 0; top: 0; width: 100%; text-align: center; }
        .no-print { display: none !important; }
    }
    .qr-container { display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 20px; background: #fff; border-radius: 8px; border: 1px solid #e5e7eb; }
    #qrcode img { margin: 0 auto; }
</style>
');

include __DIR__ . '/../includes/header.php';
?>

<!-- Settings Panel -->
<div class="card mb-4 no-print">
    <div class="card-header">⚙️ Pengaturan Absensi Al Khidmah</div>
    <div class="card-body">
        <?php if (isset($_GET['settings_saved'])): ?>
            <div style="padding: 10px; background-color: #d1fae5; color: #047857; border: 1px solid #34d399; border-radius: 6px; margin-bottom: 15px;">
                ✅ Pengaturan berhasil disimpan!
            </div>
        <?php endif; ?>
        <form method="POST" action="">
            <input type="hidden" name="action" value="save_settings">
            
            <div style="display:flex; flex-wrap:wrap; gap:20px; margin-bottom:15px;">
                <div style="flex:1; min-width:200px;">
                    <label style="font-weight:bold; margin-bottom:5px; display:block;">Jam Datang Mulai</label>
                    <input type="time" step="1" name="waktu_hadir_start" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:4px;" value="<?= htmlspecialchars($config['waktu_hadir_start']) ?>" required>
                </div>
                <div style="flex:1; min-width:200px;">
                    <label style="font-weight:bold; margin-bottom:5px; display:block;">Jam Datang Selesai</label>
                    <input type="time" step="1" name="waktu_hadir_end" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:4px;" value="<?= htmlspecialchars($config['waktu_hadir_end']) ?>" required>
                </div>
            </div>

            <div style="display:flex; flex-wrap:wrap; gap:20px; margin-bottom:15px;">
                <div style="flex:1; min-width:200px;">
                    <label style="font-weight:bold; margin-bottom:5px; display:block;">Jam Pulang Mulai</label>
                    <input type="time" step="1" name="waktu_pulang_start" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:4px;" value="<?= htmlspecialchars($config['waktu_pulang_start']) ?>" required>
                </div>
                <div style="flex:1; min-width:200px;">
                    <label style="font-weight:bold; margin-bottom:5px; display:block;">Jam Pulang Selesai</label>
                    <input type="time" step="1" name="waktu_pulang_end" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:4px;" value="<?= htmlspecialchars($config['waktu_pulang_end']) ?>" required>
                </div>
            </div>

            <div style="margin-bottom:15px;">
                <label style="font-weight:bold; margin-bottom:5px; display:block;">Hari Aktif</label>
                <div style="display:flex; gap:15px; flex-wrap:wrap; margin-top:5px;">
                    <?php 
                    $days = ['Monday'=>'Senin', 'Tuesday'=>'Selasa', 'Wednesday'=>'Rabu', 'Thursday'=>'Kamis', 'Friday'=>'Jumat', 'Saturday'=>'Sabtu', 'Sunday'=>'Minggu'];
                    foreach($days as $en => $id): 
                        $checked = in_array($en, $config['hari_aktif']) ? 'checked' : '';
                    ?>
                    <label style="display:flex; align-items:center; gap:5px;"><input type="checkbox" name="hari_aktif[]" value="<?= $en ?>" <?= $checked ?>> <?= $id ?></label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div style="display:flex; flex-wrap:wrap; gap:20px; margin-bottom:15px;">
                <div style="flex:1; min-width:150px;">
                    <label style="font-weight:bold; margin-bottom:5px; display:block;">Latitude</label>
                    <input type="text" name="latitude" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:4px;" value="<?= htmlspecialchars($config['latitude']) ?>" required>
                </div>
                <div style="flex:1; min-width:150px;">
                    <label style="font-weight:bold; margin-bottom:5px; display:block;">Longitude</label>
                    <input type="text" name="longitude" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:4px;" value="<?= htmlspecialchars($config['longitude']) ?>" required>
                </div>
                <div style="flex:1; min-width:150px;">
                    <label style="font-weight:bold; margin-bottom:5px; display:block;">Radius (Meter)</label>
                    <input type="number" name="radius" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:4px;" value="<?= htmlspecialchars($config['radius']) ?>" required>
                </div>
            </div>

            <button type="submit" class="btn btn-success" style="padding:10px 20px; border:none; border-radius:6px; cursor:pointer;">💾 Simpan Pengaturan</button>
        </form>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>🕌 QR Code Absensi Al Khidmah Hari Ini (<?= htmlspecialchars($nowWib->format('d F Y')) ?>)</span>
        <button class="btn btn-primary no-print" id="btnPrint" onclick="window.print()" style="display:none;">🖨️ Print QR Code</button>
    </div>
    <div class="card-body">
        <div class="text-center no-print" style="margin-bottom: 20px;">
            <button class="btn btn-primary" id="btnGenerate" onclick="generateQRCode()">Generate QR Code</button>
        </div>
        <div id="print-area" class="qr-container" style="display:none;">
            <h2 style="margin-bottom: 20px;">Absensi Al Khidmah</h2>
            <div id="qrcode"></div>
            <p style="margin-top: 20px; color: #6b7280; font-size: 14px;">Silakan scan QR Code ini menggunakan menu Absensi Al Khidmah di akun Mahasiswa Anda.</p>
        </div>
    </div>
</div>
<div class="card mb-4 no-print">
    <div class="card-body" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
        <span>📋 Data kehadiran mahasiswa kini tersedia di menu Rekap Kehadiran Al Khidmah.</span>
        <a href="<?= BASE_URL ?>/admin/rekap-alkhidmah.php" class="btn btn-sm btn-success" style="border-radius:20px;">Buka Rekap Kehadiran</a>
    </div>
</div>

<script>
    function generateQRCode() {
        var qrPayload = <?= json_encode($qrPayload) ?>;
        var qrcodeElement = document.getElementById("qrcode");
        
        // Cek jika belum ada gambar di dalamnya
        if (qrcodeElement.innerHTML === "") {
            new QRCode(qrcodeElement, {
                text: qrPayload,
                width: 256,
                height: 256,
                colorDark : "#000000",
                colorLight : "#ffffff",
                correctLevel : QRCode.CorrectLevel.H
            });
        }
        
        document.getElementById('btnGenerate').style.display = 'none';
        document.getElementById('print-area').style.display = 'flex';
        document.getElementById('btnPrint').style.display = 'inline-block';
    }
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
