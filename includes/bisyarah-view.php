<?php
if (!isset($sessions, $pdo)) return;
$catalog = bisyarahReleaseCatalog($pdo);
$jenisList = $catalog['jenis'] ?? [];
$kelasList = $catalog['kelas'] ?? [];

$honors = $pdo->query('SELECT b.*, t.tanggal AS dibayar FROM keuangan_bisyarah b
    LEFT JOIN keuangan_transaksi t ON t.id=b.transaksi_id ORDER BY b.tanggal DESC,b.id DESC')->fetchAll(PDO::FETCH_ASSOC);
$pending = $paid = 0;
$pendingCount = $paidCount = 0;
foreach ($honors as $h) {
    $rowTotal = bisyarahTotal($h);
    if ($h['transaksi_id']) {
        $paid += $rowTotal;
        $paidCount++;
    } else {
        $pending += $rowTotal;
        $pendingCount++;
    }
}
$today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
$token = csrfToken();
$legacy = array_filter($transactions, static fn($t) => $t['jenis'] === 'pengeluaran'
    && !isset($linkedPayments[$t['id']]) && strcasecmp(trim($t['kategori'] ?? ''), 'Bisyarah') === 0);
$legacyTotal = array_sum(array_column($legacy, 'jumlah'));
$notice = $_SESSION['bisyarah_notice'] ?? null;
unset($_SESSION['bisyarah_notice']);
$isErrorNotice = $notice !== null && preg_match('/^(Gagal|Periksa|Lengkapi|Presensi|Honor sudah|Honor tidak|Honor untuk|Tindakan|Total honor|Pilih kegiatan|Kegiatan tidak|Jumlah kelas)/i', trim($notice)) === 1;
$hasJenis = count($jenisList) > 0;
$hasKelas = count($kelasList) > 0;
?>
<style>
.bis-cards {display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,210px),1fr));gap:12px;margin:14px 0 20px}
.bis-card {padding:14px 16px;border-radius:10px;border:1px solid #e2e8f0;background:#f8fafc}
.bis-card.pending {background:#fffbeb;border-color:#fde68a;color:#92400e}
.bis-card.paid {background:#ecfdf5;border-color:#a7f3d0;color:#065f46}
.bis-card.total {background:#eff6ff;border-color:#bfdbfe;color:#1e40af}
.bis-card-label {font-size:12px;font-weight:600;text-transform:uppercase;letter-spacing:.03em;opacity:.85}
.bis-card-value {font-size:20px;font-weight:700;margin:4px 0 2px}
.bis-card-meta {font-size:12px;opacity:.85}
.bis-notice {padding:12px 14px;border-radius:8px;margin:0 0 16px;font-size:14px;font-weight:500;border:1px solid #a7f3d0;background:#ecfdf5;color:#065f46}
.bis-notice.error {border-color:#fecaca;background:#fef2f2;color:#991b1b}
.bis-panel {background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:16px;margin-bottom:22px}
.bis-panel-head {display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:14px}
.bis-panel-head h4 {margin:0}
.bis-mode {display:inline-flex;background:#e2e8f0;padding:3px;border-radius:8px;gap:4px;flex-wrap:wrap}
.bis-mode button {border:0;background:transparent;padding:7px 12px;border-radius:6px;font-size:13px;font-weight:600;color:#475569;cursor:pointer}
.bis-mode button.active {background:#fff;color:#0f172a;box-shadow:0 1px 2px rgba(15,23,42,.08)}
.bis-step {background:#fff;border:1px solid #e2e8f0;border-radius:8px;padding:14px;margin-bottom:12px}
.bis-step-title {font-size:13px;font-weight:700;color:#0f766e;text-transform:uppercase;letter-spacing:.03em;margin:0 0 10px}
.bis-grid {display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,210px),1fr));gap:12px}
.bis-grid label {display:grid;gap:5px;font-size:13px;font-weight:600;color:#334155}
.bis-grid input,.bis-grid select,.bis-toolbar input {box-sizing:border-box;width:100%;min-width:0;padding:9px 10px;border:1px solid #cbd5e1;border-radius:7px;font-size:14px;background:#fff;color:#0f172a}
.bis-filter-row {display:grid;grid-template-columns:150px 1fr;gap:8px;margin-bottom:10px}
@media (max-width:640px){.bis-filter-row{grid-template-columns:1fr}}
.bis-hint {font-size:12px;color:#64748b;margin:4px 0 0;font-weight:400}
.bis-preview-box {display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;background:#edf6f5;color:#134e4a;padding:12px 14px;border-radius:8px;margin:12px 0}
.bis-preview-total {font-size:18px;font-weight:700}
.bis-actions {display:flex;gap:8px;flex-wrap:wrap;align-items:center}
.bis-actions .btn,.bis-table .btn {width:auto;margin:0}
.bis-inline-err {display:none;padding:10px 12px;border-radius:7px;background:#fef2f2;border:1px solid #fecaca;color:#991b1b;font-size:13px;margin:10px 0}
.bis-toolbar {display:flex;gap:10px;flex-wrap:wrap;align-items:center;justify-content:space-between;margin:12px 0}
.bis-toolbar-controls {display:flex;gap:8px;flex-wrap:wrap;align-items:center;flex:1;min-width:240px}
.bis-toolbar-controls input {max-width:280px}
.bis-pills {display:inline-flex;gap:6px;flex-wrap:wrap}
.bis-pill {border:1px solid #cbd5e1;background:#fff;color:#334155;padding:6px 11px;border-radius:999px;font-size:13px;font-weight:600;cursor:pointer}
.bis-pill.active {background:#0f766e;border-color:#0f766e;color:#fff}
.bis-table {width:100%;border-collapse:collapse;text-align:left;font-size:14px}
.bis-table th {background:#f1f5f9;color:#334155;font-size:13px;padding:10px 8px;border-bottom:2px solid #cbd5e1;white-space:nowrap}
.bis-table td {padding:12px 8px;border-bottom:1px solid #e2e8f0;vertical-align:top}
.bis-table small {display:block;margin-top:4px;color:#64748b;font-size:12px}
.bis-badge {display:inline-block;padding:2px 9px;border-radius:999px;font-size:12px;font-weight:600}
.bis-badge.pending {background:#fef3c7;color:#92400e}
.bis-badge.paid {background:#d1fae5;color:#065f46}
.bis-row-actions {display:flex;gap:6px;flex-wrap:wrap;margin-top:6px}
.bis-link-btn {background:none;border:0;color:#0f766e;text-decoration:underline;cursor:pointer;padding:0;font-size:12px}
</style>

<?php if ($notice !== null): ?>
    <p role="status" class="bis-notice<?= $isErrorNotice ? ' error' : '' ?>"><?= sanitize($notice) ?></p>
<?php endif; ?>

<div class="bis-cards">
    <div class="bis-card pending">
        <div class="bis-card-label">Belum dibayar</div>
        <div class="bis-card-value"><?= formatCurrency($pending) ?></div>
        <div class="bis-card-meta"><?= $pendingCount ?> dosen/item menunggu pembayaran</div>
    </div>
    <div class="bis-card paid">
        <div class="bis-card-label">Sudah dibayar</div>
        <div class="bis-card-value"><?= formatCurrency($paid) ?></div>
        <div class="bis-card-meta"><?= $paidCount ?> dosen/item tercatat di pengeluaran</div>
    </div>
    <div class="bis-card total">
        <div class="bis-card-label">Total Bisyarah</div>
        <div class="bis-card-value"><?= formatCurrency($paid + $pending + $legacyTotal) ?></div>
        <div class="bis-card-meta"><?= ($pendingCount + $paidCount) ?> baris<?= $legacyTotal > 0 ? ' + transaksi lama' : '' ?></div>
    </div>
</div>

<div class="bis-panel">
    <div class="bis-panel-head">
        <div>
            <h4>Rencana Anggaran Bisyarah</h4>
            <p class="bis-hint">Pilih kegiatan, tentukan nominal bisyarah per pertemuan dan per mahasiswa, lalu klik Rilis untuk menampilkan daftar per dosen.</p>
        </div>
        <div class="bis-mode" role="group" aria-label="Pilih mode kegiatan">
            <button type="button" id="bis-tab-jenis" class="<?= $hasJenis ? 'active' : '' ?>"<?= $hasJenis ? '' : ' disabled title="Belum ada data presensi"' ?>>Per Jenis</button>
            <button type="button" id="bis-tab-kelas"<?= $hasKelas ? '' : ' disabled title="Belum ada data kelas"' ?>>Per Kelas</button>
            <button type="button" id="bis-tab-manual" class="<?= $hasJenis ? '' : 'active' ?>">Isi Manual</button>
        </div>
    </div>

    <form method="post" data-no-spa id="bis-form">
        <input type="hidden" name="csrf_token" value="<?= $token ?>">
        <input type="hidden" name="view" value="bisyarah">
        <input type="hidden" name="action" id="bis-action" value="<?= $hasJenis ? 'release' : 'save' ?>">
        <input type="hidden" name="release_mode" id="bis-release-mode" value="<?= $hasJenis ? 'jenis' : '' ?>">
        <input type="hidden" name="sumber" value="manual">

        <!-- Langkah 1: Pilih Kegiatan -->
        <div class="bis-step">
            <div class="bis-step-title">1. Pilih Kegiatan</div>

            <!-- Panel Per Jenis -->
            <div id="bis-panel-jenis" style="<?= $hasJenis ? '' : 'display:none;' ?>">
                <div class="bis-grid">
                    <label style="grid-column:1/-1">Jenis Kegiatan
                        <select id="bis-select-jenis">
                            <?php foreach ($jenisList as $key => $g): ?>
                                <option value="<?= sanitize($key) ?>"
                                    data-dosen="<?= (int)$g['jumlah_dosen'] ?>"
                                    data-hadir="<?= (int)$g['jumlah_hadir'] ?>"
                                    data-kelas="<?= (int)$g['jumlah_kelas'] ?>"
                                    data-mhs="<?= (int)$g['jumlah_mahasiswa'] ?>">
                                    <?= sanitize($g['label']) ?> · <?= (int)$g['jumlah_dosen'] ?> dosen · <?= (int)$g['jumlah_hadir'] ?> pertemuan · <?= (int)$g['jumlah_kelas'] ?> kelas · <?= (int)$g['jumlah_mahasiswa'] ?> mahasiswa
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </div>
            </div>

            <!-- Panel Per Kelas -->
            <div id="bis-panel-kelas" style="display:none;">
                <div class="bis-filter-row">
                    <select id="bis-kelas-type" aria-label="Filter jenis kelas">
                        <option value="">Semua jenis</option>
                        <option value="Tutorial">Tutorial</option>
                        <option value="Pretes">Pretes</option>
                    </select>
                    <input type="search" id="bis-kelas-search" placeholder="Cari nama kelas, ruangan, atau dosen..." aria-label="Cari kelas">
                </div>
                <div class="bis-grid">
                    <label style="grid-column:1/-1">Pilih Kelas <span id="bis-kelas-count" class="bis-hint" style="display:inline;margin-left:6px"></span>
                        <select id="bis-select-kelas">
                            <?php foreach ($kelasList as $key => $g): ?>
                                <option value="<?= sanitize($key) ?>"
                                    data-type="<?= sanitize($g['type']) ?>"
                                    data-dosen="<?= (int)$g['jumlah_dosen'] ?>"
                                    data-hadir="<?= (int)$g['jumlah_hadir'] ?>"
                                    data-kelas="<?= (int)$g['jumlah_kelas'] ?>"
                                    data-mhs="<?= (int)$g['jumlah_mahasiswa'] ?>">
                                    <?= sanitize($g['label']) ?> · <?= (int)$g['jumlah_dosen'] ?> dosen · <?= (int)$g['jumlah_hadir'] ?> pertemuan · <?= (int)$g['jumlah_mahasiswa'] ?> mahasiswa
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </div>
            </div>

            <!-- Panel Isi Manual -->
            <div id="bis-panel-manual" style="<?= $hasJenis ? 'display:none;' : '' ?>">
                <div class="bis-grid">
                    <label>Nama Dosen / Penerima
                        <input name="penerima" id="bis-manual-penerima" maxlength="150" list="bis-names" placeholder="Nama lengkap dosen">
                        <datalist id="bis-names">
                            <?php foreach ($pdo->query("SELECT DISTINCT nama_lengkap FROM users WHERE role='dosen' ORDER BY nama_lengkap") as $person): ?>
                                <option value="<?= sanitize($person['nama_lengkap'] ?? '') ?>"></option>
                            <?php endforeach; ?>
                        </datalist>
                    </label>
                    <label>Nama Kegiatan
                        <input name="kegiatan" id="bis-manual-kegiatan" maxlength="180" placeholder="Contoh: Rapat / Bimbingan / Tutorial">
                    </label>
                    <label>Tanggal Kegiatan
                        <input type="date" name="tanggal" id="bis-manual-tanggal" value="<?= $today ?>">
                    </label>
                    <label>Jumlah Kehadiran (Pertemuan)
                        <input type="number" name="hadir" id="bis-manual-hadir" min="1" max="100000" value="1">
                    </label>
                    <label>Jumlah Kelas
                        <input type="number" name="kelas" id="bis-manual-kelas" min="1" max="100000" value="1">
                    </label>
                    <label>Jumlah Mahasiswa
                        <input type="number" name="mahasiswa" id="bis-manual-mhs" min="0" max="100000" value="0">
                    </label>
                </div>
            </div>

            <input type="hidden" name="release_target" id="bis-release-target" value="">
        </div>

        <!-- Langkah 2: Nominal Bisyarah -->
        <div class="bis-step">
            <div class="bis-step-title">2. Tentukan Nominal Bisyarah</div>
            <div class="bis-grid">
                <label>Nominal per Pertemuan / Kehadiran (Rp)
                    <input type="number" name="tarif_hadir" id="bis-tarif-hadir" required min="0" max="9999999999999" value="0" step="1000">
                </label>
                <label>Nominal per Mahasiswa (Rp)
                    <input type="number" name="tarif_mahasiswa" id="bis-tarif-mhs" required min="0" max="9999999999999" value="0" step="500">
                </label>
            </div>
            <p class="bis-hint" id="bis-tarif-hint" style="display:none">
                Nominal terakhir diterapkan otomatis. <button type="button" id="bis-tarif-reset" class="bis-link-btn">Reset ke 0</button>
            </p>
        </div>

        <!-- Langkah 3: Ringkasan & Tombol Rilis -->
        <div class="bis-preview-box" aria-live="polite">
            <span id="bis-preview-detail">Pilih kegiatan dan isi nominal bisyarah.</span>
            <span class="bis-preview-total" id="bis-preview-total">Estimasi: Rp 0</span>
        </div>
        <div id="bis-form-error" class="bis-inline-err" role="alert"></div>

        <div class="bis-actions">
            <button type="submit" class="btn btn-primary" id="bis-btn-rilis">Rilis Rencana Anggaran Bisyarah</button>
        </div>
    </form>
</div>

<script>
(() => {
    const form = document.getElementById('bis-form');
    const actionInput = document.getElementById('bis-action');
    const modeInput = document.getElementById('bis-release-mode');
    const targetInput = document.getElementById('bis-release-target');

    const tabJenis = document.getElementById('bis-tab-jenis');
    const tabKelas = document.getElementById('bis-tab-kelas');
    const tabManual = document.getElementById('bis-tab-manual');

    const panelJenis = document.getElementById('bis-panel-jenis');
    const panelKelas = document.getElementById('bis-panel-kelas');
    const panelManual = document.getElementById('bis-panel-manual');

    const selJenis = document.getElementById('bis-select-jenis');
    const selKelas = document.getElementById('bis-select-kelas');
    const kelasType = document.getElementById('bis-kelas-type');
    const kelasSearch = document.getElementById('bis-kelas-search');
    const kelasCount = document.getElementById('bis-kelas-count');

    const mPenerima = document.getElementById('bis-manual-penerima');
    const mKegiatan = document.getElementById('bis-manual-kegiatan');
    const mTanggal = document.getElementById('bis-manual-tanggal');
    const mHadir = document.getElementById('bis-manual-hadir');
    const mKelas = document.getElementById('bis-manual-kelas');
    const mMhs = document.getElementById('bis-manual-mhs');

    const tHadir = document.getElementById('bis-tarif-hadir');
    const tMhs = document.getElementById('bis-tarif-mhs');
    const tarifHint = document.getElementById('bis-tarif-hint');
    const tarifReset = document.getElementById('bis-tarif-reset');

    const previewDetail = document.getElementById('bis-preview-detail');
    const previewTotal = document.getElementById('bis-preview-total');
    const formError = document.getElementById('bis-form-error');

    const rp = n => 'Rp ' + (Number(n) || 0).toLocaleString('id-ID');
    const allKelas = Array.from(selKelas.options).map(opt => ({
        value: opt.value,
        text: opt.textContent.trim(),
        type: opt.dataset.type || '',
        dosen: opt.dataset.dosen || '0',
        hadir: opt.dataset.hadir || '0',
        kelas: opt.dataset.kelas || '1',
        mhs: opt.dataset.mhs || '0',
        search: opt.textContent.toLowerCase()
    }));

    let currentTab = selJenis.options.length > 0 ? 'jenis' : 'manual';

    function updatePreview() {
        const th = Math.max(0, Number(tHadir.value) || 0);
        const tm = Math.max(0, Number(tMhs.value) || 0);

        if (currentTab === 'manual') {
            const h = Math.max(0, Number(mHadir.value) || 0);
            const k = Math.max(1, Number(mKelas.value) || 1);
            const m = Math.max(0, Number(mMhs.value) || 0);
            const tot = h * th + m * tm;
            previewDetail.textContent = `${h} pertemuan · ${k} kelas · ${m} mahasiswa`;
            previewTotal.textContent = 'Total: ' + rp(tot);
            if (tot > 0) formError.style.display = 'none';
            return tot;
        }

        const sel = currentTab === 'jenis' ? selJenis : selKelas;
        const opt = sel.selectedOptions[0];
        if (!opt) {
            targetInput.value = '';
            previewDetail.textContent = 'Tidak ada data kegiatan yang cocok.';
            previewTotal.textContent = 'Estimasi: Rp 0';
            return 0;
        }
        targetInput.value = opt.value;
        const d = Number(opt.dataset.dosen) || 0;
        const h = Number(opt.dataset.hadir) || 0;
        const k = Number(opt.dataset.kelas) || 0;
        const m = Number(opt.dataset.mhs) || 0;
        const tot = h * th + m * tm;
        previewDetail.textContent = `${d} dosen · ${h} kehadiran · ${k} kelas · ${m} mahasiswa`;
        previewTotal.textContent = 'Estimasi: ' + rp(tot);
        if (tot > 0) formError.style.display = 'none';
        return tot;
    }

    function filterKelas() {
        const q = kelasSearch.value.trim().toLowerCase();
        const tp = kelasType.value;
        const prev = selKelas.value;
        const matched = allKelas.filter(o => (!tp || o.type === tp) && (!q || o.search.includes(q)));
        selKelas.innerHTML = '';
        matched.forEach(o => {
            const opt = document.createElement('option');
            opt.value = o.value;
            opt.textContent = o.text;
            opt.dataset.type = o.type;
            opt.dataset.dosen = o.dosen;
            opt.dataset.hadir = o.hadir;
            opt.dataset.kelas = o.kelas;
            opt.dataset.mhs = o.mhs;
            selKelas.appendChild(opt);
        });
        kelasCount.textContent = `(${matched.length} dari ${allKelas.length} kelas)`;
        if (matched.some(o => o.value === prev)) selKelas.value = prev;
        updatePreview();
    }

    function setTab(tab) {
        if (tab === 'jenis' && selJenis.options.length === 0) tab = 'manual';
        if (tab === 'kelas' && allKelas.length === 0) tab = 'manual';
        currentTab = tab;

        tabJenis.classList.toggle('active', tab === 'jenis');
        tabKelas.classList.toggle('active', tab === 'kelas');
        tabManual.classList.toggle('active', tab === 'manual');

        panelJenis.style.display = tab === 'jenis' ? '' : 'none';
        panelKelas.style.display = tab === 'kelas' ? '' : 'none';
        panelManual.style.display = tab === 'manual' ? '' : 'none';

        const isManual = tab === 'manual';
        actionInput.value = isManual ? 'save' : 'release';
        modeInput.value = isManual ? '' : tab;
        mPenerima.required = isManual;
        mKegiatan.required = isManual;
        mTanggal.required = isManual;
        mHadir.required = isManual;
        mKelas.required = isManual;
        mMhs.required = isManual;

        if (tab === 'kelas') filterKelas();
        updatePreview();
    }

    function restoreTariffs() {
        try {
            const sh = localStorage.getItem('bis_tarif_hadir');
            const sm = localStorage.getItem('bis_tarif_mahasiswa');
            let applied = false;
            if (sh !== null && Number(sh) > 0 && tHadir.value === '0') { tHadir.value = sh; applied = true; }
            if (sm !== null && Number(sm) > 0 && tMhs.value === '0') { tMhs.value = sm; applied = true; }
            if (applied) tarifHint.style.display = 'block';
        } catch (e) {}
    }

    function saveTariffs() {
        try {
            localStorage.setItem('bis_tarif_hadir', String(Math.max(0, Number(tHadir.value) || 0)));
            localStorage.setItem('bis_tarif_mahasiswa', String(Math.max(0, Number(tMhs.value) || 0)));
        } catch (e) {}
    }

    tabJenis.addEventListener('click', () => setTab('jenis'));
    tabKelas.addEventListener('click', () => setTab('kelas'));
    tabManual.addEventListener('click', () => setTab('manual'));
    selJenis.addEventListener('change', updatePreview);
    selKelas.addEventListener('change', updatePreview);
    kelasType.addEventListener('change', filterKelas);
    kelasSearch.addEventListener('input', filterKelas);
    tHadir.addEventListener('input', () => { saveTariffs(); updatePreview(); });
    tMhs.addEventListener('input', () => { saveTariffs(); updatePreview(); });
    tarifReset.addEventListener('click', () => {
        tHadir.value = 0; tMhs.value = 0;
        tarifHint.style.display = 'none';
        saveTariffs(); updatePreview();
    });
    form.addEventListener('input', updatePreview);
    form.addEventListener('submit', e => {
        const tot = updatePreview();
        if (currentTab !== 'manual' && !targetInput.value) {
            e.preventDefault();
            formError.textContent = 'Pilih kegiatan terlebih dahulu sebelum merilis rencana anggaran.';
            formError.style.display = 'block';
            return;
        }
        if (tot < 1) {
            e.preventDefault();
            formError.textContent = 'Nominal total bisyarah masih Rp 0. Isi nominal per pertemuan atau per mahasiswa terlebih dahulu.';
            formError.style.display = 'block';
            tHadir.focus();
            return;
        }
        saveTariffs();
    });

    restoreTariffs();
    setTab(selJenis.options.length > 0 ? 'jenis' : 'manual');
})();
</script>

<h4 style="margin-top:24px;margin-bottom:4px">Tabel Rencana & Pembayaran Bisyarah</h4>
<p class="bis-hint" style="margin-bottom:10px">Tandai lunas setelah pembayaran dilakukan. Sistem mencatat pengeluaran hari ini tanpa mengirim uang. Catatan lunas terkunci.</p>

<?php if (!$honors): ?><p>Belum ada rencana anggaran bisyarah yang dirilis.</p><?php else: ?>
<div class="bis-toolbar">
    <div class="bis-toolbar-controls">
        <input type="search" id="bis-list-search" placeholder="Cari nama dosen, kegiatan, atau tanggal..." aria-label="Cari daftar bisyarah">
        <div class="bis-pills" role="group" aria-label="Filter status pembayaran">
            <button type="button" class="bis-pill active" data-filter="all">Semua (<?= count($honors) ?>)</button>
            <button type="button" class="bis-pill" data-filter="pending">Belum dibayar (<?= $pendingCount ?>)</button>
            <button type="button" class="bis-pill" data-filter="paid">Lunas (<?= $paidCount ?>)</button>
        </div>
    </div>
    <span class="bis-hint" id="bis-list-count"></span>
</div>

<div style="overflow-x:auto">
<table class="bis-table" id="bis-table">
    <thead>
        <tr>
            <th>Nama Dosen</th>
            <th>Jumlah Kehadiran</th>
            <th>Jumlah Kelas</th>
            <th>Jumlah Mahasiswa</th>
            <th>Jumlah Bisyarah</th>
            <th>Pembayaran</th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($honors as $h):
        $rowTotal = bisyarahTotal($h);
        $formattedTotal = formatCurrency($rowTotal);
        $isPaid = (bool)$h['transaksi_id'];
        $kelasCount = (int)($h['kelas'] ?? 1);
        $searchKey = mb_strtolower($h['penerima'] . ' ' . $h['kegiatan'] . ' ' . $h['tanggal']);
    ?>
        <tr data-row data-status="<?= $isPaid ? 'paid' : 'pending' ?>" data-search="<?= sanitize($searchKey) ?>">
            <td><strong><?= sanitize($h['penerima']) ?></strong><small><?= sanitize($h['kegiatan']) ?> · <?= sanitize($h['tanggal']) ?></small></td>
            <td><?= (int)$h['hadir'] ?> pertemuan<small>× <?= formatCurrency($h['tarif_hadir']) ?></small></td>
            <td><?= $kelasCount ?> kelas</td>
            <td><?= (int)$h['mahasiswa'] ?> mahasiswa<small>× <?= formatCurrency($h['tarif_mahasiswa']) ?></small></td>
            <td><strong><?= $formattedTotal ?></strong></td>
            <td>
            <?php if ($isPaid): ?>
                <span class="bis-badge paid">Lunas</span>
                <small><?= sanitize($h['dibayar']) ?> · Transaksi #<?= (int)$h['transaksi_id'] ?></small>
            <?php else: ?>
                <span class="bis-badge pending">Belum dibayar</span>
                <form method="post" data-no-spa class="bis-row-actions">
                    <input type="hidden" name="csrf_token" value="<?= $token ?>">
                    <input type="hidden" name="view" value="bisyarah">
                    <input type="hidden" name="id" value="<?= (int)$h['id'] ?>">
                    <button class="btn btn-primary btn-sm" name="action" value="pay" onclick="return confirm('Tandai lunas bisyarah untuk <?= sanitize($h['penerima']) ?> sebesar <?= sanitize($formattedTotal) ?>? Pengeluaran akan dicatat hari ini.')">Tandai lunas</button>
                    <button class="btn btn-danger btn-sm" name="action" value="remove" onclick="return confirm('Hapus bisyarah belum dibayar untuk <?= sanitize($h['penerima']) ?>?')">Hapus</button>
                </form>
            <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
        <tr id="bis-list-empty" style="display:none"><td colspan="6" style="text-align:center;color:#64748b;padding:20px">Tidak ada data bisyarah yang sesuai dengan filter.</td></tr>
    </tbody>
</table>
</div>
<script>
(() => {
    const search = document.getElementById('bis-list-search');
    const pills = Array.from(document.querySelectorAll('.bis-pill[data-filter]'));
    const rows = Array.from(document.querySelectorAll('#bis-table tbody tr[data-row]'));
    const emptyRow = document.getElementById('bis-list-empty');
    const countEl = document.getElementById('bis-list-count');
    let activeFilter = 'all';

    function applyFilter() {
        const q = search.value.trim().toLowerCase();
        let shown = 0;
        rows.forEach(row => {
            const matchStatus = activeFilter === 'all' || row.dataset.status === activeFilter;
            const matchSearch = !q || row.dataset.search.includes(q);
            const visible = matchStatus && matchSearch;
            row.style.display = visible ? '' : 'none';
            if (visible) shown++;
        });
        emptyRow.style.display = shown === 0 ? '' : 'none';
        countEl.textContent = (q || activeFilter !== 'all') ? `Menampilkan ${shown} dari ${rows.length} baris` : '';
    }

    search.addEventListener('input', applyFilter);
    pills.forEach(pill => pill.addEventListener('click', () => {
        activeFilter = pill.dataset.filter;
        pills.forEach(p => p.classList.toggle('active', p === pill));
        applyFilter();
    }));
})();
</script>
<?php endif; ?>

<?php if ($legacy): ?>
<details style="margin-top:16px">
    <summary>Pengeluaran Bisyarah dari menu Transaksi di luar rekap honor · <?= formatCurrency($legacyTotal) ?></summary>
    <?php foreach ($legacy as $t): ?>
        <p><?= sanitize($t['tanggal'].' · '.$t['nama'].' · '.($t['keterangan'] ?? '')) ?> · <?= formatCurrency($t['jumlah']) ?></p>
    <?php endforeach; ?>
</details>
<?php endif; ?>
