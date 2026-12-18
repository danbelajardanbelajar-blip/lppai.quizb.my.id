<?php
if (!isset($sessions, $pdo)) return;
$honors = $pdo->query('SELECT b.*, t.tanggal AS dibayar FROM keuangan_bisyarah b
    LEFT JOIN keuangan_transaksi t ON t.id=b.transaksi_id ORDER BY b.tanggal DESC,b.id DESC')->fetchAll(PDO::FETCH_ASSOC);
$pending = $paid = 0;
foreach ($honors as $h) {
    if ($h['transaksi_id']) $paid += bisyarahTotal($h);
    else $pending += bisyarahTotal($h);
}
$today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
$token = csrfToken();
?>
<style>
.bis-grid {display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,225px),1fr));gap:14px;margin:16px 0}
.bis-grid label {display:grid;gap:6px;font-size:14px}
.bis-grid input,.bis-grid select {box-sizing:border-box;width:100%;min-width:0;padding:10px;border:1px solid #cbd5e1;border-radius:7px}
.bis-grid input:read-only {background:#eef2f7}
.bis-summary {background:#edf6f5;color:#134e4a;padding:14px;border-radius:8px}
.bis-table {width:100%;border-collapse:collapse;text-align:left;font-size:14px}
.bis-table td,.bis-table th {padding:12px 8px;border-bottom:1px solid #ddd;vertical-align:top}
.bis-table small {display:block;margin-top:5px}
.bis-table .btn,#bis-form .btn {width:auto;margin:4px 0}
</style>
<?php if (isset($_SESSION['bisyarah_notice'])): ?>
    <p role="status" class="bis-summary"><?= sanitize($_SESSION['bisyarah_notice']) ?></p>
    <?php unset($_SESSION['bisyarah_notice']); ?>
<?php endif; ?>
<div class="bis-grid">
    <div class="bis-summary">Belum dibayar<br><strong><?= formatCurrency($pending) ?></strong></div>
    <div class="bis-summary">Sudah dibayar<br><strong><?= formatCurrency($paid) ?></strong></div>
</div>
<h4>Hitung honor</h4>
<p>Pilih sesi atau isi rekap kegiatan sendiri. Pastikan penerima benar-benar hadir. Untuk rekap beberapa pertemuan, jumlahkan mahasiswa yang hadir di setiap pertemuan.</p>
<form method="post" data-no-spa id="bis-form">
    <input type="hidden" name="csrf_token" value="<?= $token ?>">
    <input type="hidden" name="view" value="bisyarah">
    <input type="hidden" name="action" value="save">
    <div class="bis-grid">
        <label style="grid-column:1/-1">Sumber presensi
            <select name="sumber">
                <option value="manual">Isi manual · semua kegiatan dan kegiatan tambahan</option>
                <?php foreach ($sessions as $key => $s): ?>
                    <option value="<?= sanitize($key) ?>" data-date="<?= sanitize($s['tanggal'] ?? '') ?>"
                        data-activity="<?= sanitize($s['kegiatan']) ?>" data-count="<?= $s['mahasiswa'] ?>">
                        <?= sanitize(($s['tanggal'] ?? '') . ' · ' . $s['kegiatan'] . ' · ' . str_replace('|||', ', ', $s['petugas'])) ?> · <?= $s['mahasiswa'] ?> hadir
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Dosen / tutor / penerima
            <input name="penerima" required maxlength="150" list="bis-names" placeholder="Nama lengkap">
            <datalist id="bis-names">
                <?php foreach ($pdo->query("SELECT DISTINCT nama_lengkap FROM users WHERE role='dosen' ORDER BY nama_lengkap") as $person): ?>
                    <option value="<?= sanitize($person['nama_lengkap'] ?? '') ?>"></option>
                <?php endforeach; ?>
            </datalist>
        </label>
        <label>Kegiatan<input name="kegiatan" required maxlength="180" placeholder="Nama kegiatan atau kelas"></label>
        <label>Tanggal kegiatan<input type="date" name="tanggal" required value="<?= $today ?>"></label>
    </div>
    <div class="bis-grid">
        <label>Jumlah hadir penerima<input type="number" name="hadir" required min="1" max="100000" value="1"></label>
        <label>Tarif per kehadiran (Rp)<input type="number" name="tarif_hadir" required min="0" max="9999999999999" value="0"></label>
        <label>Mahasiswa hadir<input type="number" name="mahasiswa" required min="0" max="100000" value="0"></label>
        <label>Tarif per mahasiswa (Rp)<input type="number" name="tarif_mahasiswa" required min="0" max="9999999999999" value="0"></label>
    </div>
    <p class="bis-summary" aria-live="polite" id="bis-total"></p>
    <button class="btn btn-primary">Simpan honor</button>
</form>
<script>
(() => {
    const form = document.getElementById('bis-form');
    const f = form.elements;
    const rp = n => 'Rp ' + n.toLocaleString('id-ID');
    function calculate() {
        const a = f.hadir.value * f.tarif_hadir.value;
        const b = f.mahasiswa.value * f.tarif_mahasiswa.value;
        document.getElementById('bis-total').textContent = 'Kehadiran ' + rp(a) + ' + mahasiswa ' + rp(b) + ' = ' + rp(a+b);
    }
    function selectSession() {
        const opt = f.sumber.selectedOptions[0];
        const manual = opt.value === 'manual';
        for (const key of ['kegiatan','tanggal','hadir','mahasiswa']) f[key].readOnly = !manual;
        f.kegiatan.value = opt.dataset.activity || '';
        f.tanggal.value = opt.dataset.date || f.tanggal.defaultValue;
        f.hadir.value = 1;
        f.mahasiswa.value = opt.dataset.count || 0;
        calculate();
    }
    f.sumber.addEventListener('change', selectSession);
    form.addEventListener('input', calculate);
    calculate();
})();
</script>
<h4 style="margin-top:24px">Daftar honor</h4>
<p>Tandai lunas setelah pembayaran dilakukan. Sistem mencatat pengeluaran hari ini tanpa mengirim uang. Catatan lunas terkunci.</p>
<?php if (!$honors): ?><p>Belum ada honor yang disimpan.</p><?php else: ?>
<div style="overflow-x:auto">
<table class="bis-table">
    <thead><tr><th>Penerima dan kegiatan</th><th>Perhitungan</th><th>Total</th><th>Pembayaran</th></tr></thead>
    <tbody>
    <?php foreach ($honors as $h): ?>
        <tr>
            <td><strong><?= sanitize($h['penerima']) ?></strong><small><?= sanitize($h['kegiatan']) ?> · <?= sanitize($h['tanggal']) ?></small></td>
            <td><?= $h['hadir'] ?> hadir × <?= formatCurrency($h['tarif_hadir']) ?><small><?= $h['mahasiswa'] ?> mahasiswa × <?= formatCurrency($h['tarif_mahasiswa']) ?></small></td>
            <td><?= formatCurrency(bisyarahTotal($h)) ?></td>
            <td>
            <?php if ($h['transaksi_id']): ?>
                Lunas<small><?= sanitize($h['dibayar']) ?> · Transaksi #<?= (int)$h['transaksi_id'] ?></small>
            <?php else: ?>
                Belum dibayar
                <form method="post" data-no-spa>
                    <input type="hidden" name="csrf_token" value="<?= $token ?>">
                    <input type="hidden" name="view" value="bisyarah">
                    <input type="hidden" name="id" value="<?= (int)$h['id'] ?>">
                    <button class="btn btn-primary" name="action" value="pay" onclick="return confirm('Pembayaran sudah dilakukan dan akan dicatat sebagai pengeluaran. Lanjutkan?')">Tandai lunas</button>
                    <button class="btn btn-danger" name="action" value="remove" onclick="return confirm('Hapus honor yang belum dibayar?')">Hapus</button>
                </form>
            <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php endif; ?>
<?php
$legacy = array_filter($transactions, static fn($t) => $t['jenis'] === 'pengeluaran'
    && !isset($linkedPayments[$t['id']]) && strcasecmp(trim($t['kategori'] ?? ''), 'Bisyarah') === 0);
if ($legacy): ?>
<details>
    <summary>Pengeluaran Bisyarah dari menu Transaksi di luar rekap honor · <?= formatCurrency(array_sum(array_column($legacy,'jumlah'))) ?></summary>
    <?php foreach ($legacy as $t): ?>
        <p><?= sanitize($t['tanggal'].' · '.$t['nama'].' · '.($t['keterangan'] ?? '')) ?> · <?= formatCurrency($t['jumlah']) ?></p>
    <?php endforeach; ?>
</details>
<?php endif; ?>
