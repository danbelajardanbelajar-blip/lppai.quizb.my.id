<?php
if (!isset($sessions, $pdo)) return;
$honors = $pdo->query('SELECT b.*, t.tanggal AS dibayar FROM keuangan_bisyarah b
    LEFT JOIN keuangan_transaksi t ON t.id=b.transaksi_id ORDER BY b.tanggal DESC,b.id DESC')->fetchAll(PDO::FETCH_ASSOC);
$pending = $paid = 0;
$pendingCount = $paidCount = 0;
$recordedKeys = [];
foreach ($honors as $h) {
    $rowTotal = bisyarahTotal($h);
    if ($h['transaksi_id']) {
        $paid += $rowTotal;
        $paidCount++;
    } else {
        $pending += $rowTotal;
        $pendingCount++;
    }
    if (($h['sumber'] ?? '') !== '' && $h['sumber'] !== 'manual') {
        $recordedKeys[$h['sumber']][] = $h['penerima'];
    }
}
$today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
$token = csrfToken();
$legacy = array_filter($transactions, static fn($t) => $t['jenis'] === 'pengeluaran'
    && !isset($linkedPayments[$t['id']]) && strcasecmp(trim($t['kategori'] ?? ''), 'Bisyarah') === 0);
$legacyTotal = array_sum(array_column($legacy, 'jumlah'));
$notice = $_SESSION['bisyarah_notice'] ?? null;
unset($_SESSION['bisyarah_notice']);
$isErrorNotice = $notice !== null && preg_match('/^(Gagal|Periksa|Lengkapi|Presensi|Honor sudah|Honor tidak|Honor untuk|Tindakan|Total honor)/i', trim($notice)) === 1;
$jenisSessions = array_filter($sessions, static fn($_, $k) => str_starts_with($k, 'Jenis-'), ARRAY_FILTER_USE_BOTH);
$detailSessions = array_filter($sessions, static fn($_, $k) => !str_starts_with($k, 'Jenis-'), ARRAY_FILTER_USE_BOTH);
$hasJenis = count($jenisSessions) > 0;
$hasDetails = count($detailSessions) > 0;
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
.bis-panel-head {display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:12px}
.bis-panel-head h4 {margin:0}
.bis-mode {display:inline-flex;background:#e2e8f0;padding:3px;border-radius:8px;gap:4px}
.bis-mode button {border:0;background:transparent;padding:7px 12px;border-radius:6px;font-size:13px;font-weight:600;color:#475569;cursor:pointer}
.bis-mode button.active {background:#fff;color:#0f172a;box-shadow:0 1px 2px rgba(15,23,42,.08)}
.bis-grid {display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,215px),1fr));gap:12px;margin:12px 0}
.bis-grid label {display:grid;gap:5px;font-size:13px;font-weight:600;color:#334155}
.bis-grid input,.bis-grid select,.bis-toolbar input,.bis-toolbar select {box-sizing:border-box;width:100%;min-width:0;padding:9px 10px;border:1px solid #cbd5e1;border-radius:7px;font-size:14px;background:#fff;color:#0f172a}
.bis-grid input:read-only {background:#eef2f7;color:#475569}
.bis-session-filter {display:grid;grid-template-columns:150px 1fr;gap:8px;margin-bottom:8px}
@media (max-width:640px){.bis-session-filter{grid-template-columns:1fr}}
.bis-hint {font-size:12px;color:#64748b;margin:4px 0 0;font-weight:400}
.bis-chips {display:flex;flex-wrap:wrap;gap:6px;margin-top:4px;align-items:center}
.bis-chip {border:1px solid #cbd5e1;background:#fff;color:#1e293b;border-radius:999px;padding:3px 10px;font-size:12px;cursor:pointer}
.bis-chip:hover {background:#e2e8f0}
.bis-total-bar {display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;background:#edf6f5;color:#134e4a;padding:12px 14px;border-radius:8px;margin:12px 0}
.bis-total-amount {font-size:18px;font-weight:700}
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
.bis-table th {background:#f1f5f9;color:#334155;font-size:13px;padding:10px 8px;border-bottom:2px solid #cbd5e1}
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
        <div class="bis-card-meta"><?= $pendingCount ?> honor menunggu pembayaran</div>
    </div>
    <div class="bis-card paid">
        <div class="bis-card-label">Sudah dibayar</div>
        <div class="bis-card-value"><?= formatCurrency($paid) ?></div>
        <div class="bis-card-meta"><?= $paidCount ?> honor tercatat di pengeluaran</div>
    </div>
    <div class="bis-card total">
        <div class="bis-card-label">Total Bisyarah</div>
        <div class="bis-card-value"><?= formatCurrency($paid + $pending + $legacyTotal) ?></div>
        <div class="bis-card-meta"><?= ($pendingCount + $paidCount) ?> rekap<?= $legacyTotal > 0 ? ' + transaksi lama' : '' ?></div>
    </div>
</div>

<div class="bis-panel">
    <div class="bis-panel-head">
        <div>
            <h4>Hitung honor</h4>
            <p class="bis-hint">Buat anggaran Bisyarah sekaligus per jenis kegiatan (Tutorial / Pretes), per kelas, atau isi manual.</p>
        </div>
        <div class="bis-mode" role="group" aria-label="Mode input honor">
            <button type="button" id="bis-mode-jenis" class="<?= $hasJenis ? 'active' : '' ?>"<?= $hasJenis ? '' : ' disabled title="Belum ada data presensi"' ?>>Per Jenis Kegiatan</button>
            <button type="button" id="bis-mode-session" class=""<?= $hasDetails ? '' : ' disabled title="Belum ada data presensi"' ?>>Per Kelas / Sesi</button>
            <button type="button" id="bis-mode-manual" class="<?= $hasJenis ? '' : 'active' ?>">Isi Manual</button>
        </div>
    </div>

    <form method="post" data-no-spa id="bis-form">
        <input type="hidden" name="csrf_token" value="<?= $token ?>">
        <input type="hidden" name="view" value="bisyarah">
        <input type="hidden" name="action" value="save">

        <div id="bis-session-box" style="<?= $hasJenis ? '' : 'display:none;' ?>">
            <div class="bis-session-filter" id="bis-session-filter-row" style="display:none">
                <select id="bis-session-type" aria-label="Filter jenis sesi">
                    <option value="">Semua jenis</option>
                    <option value="Tutorial">Tutorial</option>
                    <option value="Pretes">Pretes</option>
                </select>
                <input type="search" id="bis-session-search" placeholder="Cari kelas, ruangan, tanggal, atau dosen..." aria-label="Cari sesi presensi">
            </div>
            <div class="bis-grid" style="margin-top:0">
                <label style="grid-column:1/-1"><span id="bis-sumber-label">Pilih jenis kegiatan</span> <span id="bis-session-count" class="bis-hint" style="display:inline;margin-left:6px"></span>
                    <select name="sumber" id="bis-sumber">
                        <option value="manual">Isi manual · semua kegiatan dan kegiatan tambahan</option>
                        <?php foreach ($sessions as $key => $s):
                            $isJenis = str_starts_with($key, 'Jenis-');
                            $petugasLabel = str_replace('|||', ', ', $s['petugas']);
                            $recordedTag = isset($recordedKeys[$key]) ? ' · [Sudah dicatat: ' . implode(', ', $recordedKeys[$key]) . ']' : '';
                            $hadirVal = (int)($s['hadir'] ?? 1);
                            $typeVal = $isJenis ? 'Jenis' : (str_starts_with($key, 'Tutorial-') ? 'Tutorial' : 'Pretes');
                        ?>
                            <option value="<?= sanitize($key) ?>"
                                data-date="<?= sanitize($s['tanggal'] ?? '') ?>"
                                data-activity="<?= sanitize($s['kegiatan']) ?>"
                                data-hadir="<?= $hadirVal ?>"
                                data-count="<?= (int)$s['mahasiswa'] ?>"
                                data-petugas="<?= sanitize($s['petugas']) ?>"
                                data-type="<?= $typeVal ?>">
                                <?php if ($isJenis): ?>
                                    <?= sanitize($s['kegiatan'] . ' · ' . (int)$s['mahasiswa'] . ' mahasiswa hadir · s.d. ' . ($s['tanggal'] ?? '')) . sanitize($recordedTag) ?>
                                <?php else: ?>
                                    <?= sanitize(($s['tanggal'] ?? '') . ' · ' . $s['kegiatan'] . ($petugasLabel !== '' ? ' · ' . $petugasLabel : '')) ?> · <?= (int)$s['mahasiswa'] ?> hadir<?= sanitize($recordedTag) ?>
                                <?php endif; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
        </div>

        <div class="bis-grid">
            <label>Dosen / tutor / penerima
                <input name="penerima" id="bis-penerima" required maxlength="150" list="bis-names" placeholder="Nama lengkap penerima">
                <datalist id="bis-names">
                    <?php foreach ($pdo->query("SELECT DISTINCT nama_lengkap FROM users WHERE role='dosen' ORDER BY nama_lengkap") as $person): ?>
                        <option value="<?= sanitize($person['nama_lengkap'] ?? '') ?>"></option>
                    <?php endforeach; ?>
                </datalist>
                <div id="bis-petugas-chips" class="bis-chips" style="display:none"></div>
            </label>
            <label>Kegiatan
                <input name="kegiatan" required maxlength="180" placeholder="Nama kegiatan atau kelas">
            </label>
            <label>Tanggal kegiatan
                <input type="date" name="tanggal" required value="<?= $today ?>">
            </label>
        </div>

        <div class="bis-grid">
            <label>Jumlah hadir penerima
                <input type="number" name="hadir" required min="1" max="100000" value="1">
            </label>
            <label>Tarif per kehadiran (Rp)
                <input type="number" name="tarif_hadir" required min="0" max="9999999999999" value="0" step="1000">
            </label>
            <label>Mahasiswa hadir
                <input type="number" name="mahasiswa" required min="0" max="100000" value="0">
            </label>
            <label>Tarif per mahasiswa (Rp)
                <input type="number" name="tarif_mahasiswa" required min="0" max="9999999999999" value="0" step="500">
            </label>
        </div>
        <p class="bis-hint" id="bis-tarif-hint" style="display:none">
            Tarif terakhir diterapkan otomatis. <button type="button" id="bis-tarif-reset" class="bis-link-btn">Reset tarif ke 0</button>
        </p>

        <div class="bis-total-bar" aria-live="polite">
            <span id="bis-total-detail">Kehadiran Rp 0 + mahasiswa Rp 0</span>
            <span class="bis-total-amount" id="bis-total">Total: Rp 0</span>
        </div>
        <div id="bis-form-error" class="bis-inline-err" role="alert"></div>

        <div class="bis-actions">
            <button type="submit" class="btn btn-primary">Simpan honor</button>
            <button type="button" id="bis-reset-form" class="btn btn-secondary">Reset formulir</button>
        </div>
    </form>
</div>

<script>
(() => {
    const form = document.getElementById('bis-form');
    const f = form.elements;
    const modeJenisBtn = document.getElementById('bis-mode-jenis');
    const modeSessionBtn = document.getElementById('bis-mode-session');
    const modeManualBtn = document.getElementById('bis-mode-manual');
    const sessionBox = document.getElementById('bis-session-box');
    const sessionFilterRow = document.getElementById('bis-session-filter-row');
    const sumberLabel = document.getElementById('bis-sumber-label');
    const sessionType = document.getElementById('bis-session-type');
    const sessionSearch = document.getElementById('bis-session-search');
    const sessionCount = document.getElementById('bis-session-count');
    const chipsBox = document.getElementById('bis-petugas-chips');
    const totalDetail = document.getElementById('bis-total-detail');
    const totalMain = document.getElementById('bis-total');
    const formError = document.getElementById('bis-form-error');
    const tarifHint = document.getElementById('bis-tarif-hint');
    const tarifReset = document.getElementById('bis-tarif-reset');
    const resetBtn = document.getElementById('bis-reset-form');

    const rp = n => 'Rp ' + (Number(n) || 0).toLocaleString('id-ID');
    const allOptions = Array.from(f.sumber.options).map(opt => ({
        value: opt.value,
        text: opt.textContent.trim(),
        date: opt.dataset.date || '',
        activity: opt.dataset.activity || '',
        hadir: opt.dataset.hadir || '1',
        count: opt.dataset.count || '0',
        petugas: opt.dataset.petugas || '',
        type: opt.dataset.type || '',
        search: opt.textContent.toLowerCase()
    }));
    const jenisOptions = allOptions.filter(o => o.type === 'Jenis');
    const detailOptions = allOptions.filter(o => o.value !== 'manual' && o.type !== 'Jenis');
    let activeMode = jenisOptions.length > 0 ? 'jenis' : 'manual';

    function calcValues() {
        const h = Math.max(0, Number(f.hadir.value) || 0);
        const th = Math.max(0, Number(f.tarif_hadir.value) || 0);
        const m = Math.max(0, Number(f.mahasiswa.value) || 0);
        const tm = Math.max(0, Number(f.tarif_mahasiswa.value) || 0);
        return { a: h * th, b: m * tm, total: h * th + m * tm };
    }

    function calculate() {
        const { a, b, total } = calcValues();
        totalDetail.textContent = 'Kehadiran ' + rp(a) + ' + mahasiswa ' + rp(b);
        totalMain.textContent = 'Total: ' + rp(total);
        if (total > 0) formError.style.display = 'none';
    }

    function renderPetugasChips(raw) {
        const names = raw.split('|||').map(s => s.trim()).filter((v, i, arr) => v !== '' && arr.indexOf(v) === i);
        chipsBox.innerHTML = '';
        if (names.length === 0) {
            chipsBox.style.display = 'none';
            return;
        }
        const label = document.createElement('span');
        label.className = 'bis-hint';
        label.style.margin = '0';
        label.textContent = activeMode === 'jenis' ? 'Saran penerima:' : 'Petugas sesi:';
        chipsBox.appendChild(label);
        names.forEach(name => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'bis-chip';
            btn.textContent = name;
            btn.addEventListener('click', () => {
                f.penerima.value = name;
                f.penerima.dataset.autofilled = '1';
            });
            chipsBox.appendChild(btn);
        });
        chipsBox.style.display = 'flex';
        if (f.penerima.value.trim() === '' || f.penerima.dataset.autofilled === '1') {
            f.penerima.value = names[0];
            f.penerima.dataset.autofilled = '1';
        }
    }

    function selectSession() {
        const opt = f.sumber.selectedOptions[0];
        const manual = !opt || opt.value === 'manual';
        for (const key of ['kegiatan', 'tanggal', 'hadir', 'mahasiswa']) f[key].readOnly = !manual;
        if (manual) {
            f.kegiatan.value = '';
            f.tanggal.value = f.tanggal.defaultValue;
            f.hadir.value = 1;
            f.mahasiswa.value = 0;
            if (f.penerima.dataset.autofilled === '1') {
                f.penerima.value = '';
                f.penerima.dataset.autofilled = '';
            }
            chipsBox.style.display = 'none';
            chipsBox.innerHTML = '';
        } else {
            f.kegiatan.value = opt.dataset.activity || '';
            f.tanggal.value = opt.dataset.date || f.tanggal.defaultValue;
            f.hadir.value = opt.dataset.hadir || '1';
            f.mahasiswa.value = opt.dataset.count || 0;
            renderPetugasChips(opt.dataset.petugas || '');
        }
        calculate();
    }

    function rebuildSumberOptions() {
        const currentVal = f.sumber.value;
        const pool = activeMode === 'jenis' ? jenisOptions : detailOptions;
        const q = activeMode === 'session' ? sessionSearch.value.trim().toLowerCase() : '';
        const type = activeMode === 'session' ? sessionType.value : '';
        const matched = pool.filter(o => (!type || o.type === type) && (!q || o.search.includes(q)));

        f.sumber.innerHTML = '';
        const manualOpt = document.createElement('option');
        manualOpt.value = 'manual';
        manualOpt.textContent = allOptions[0].text;
        f.sumber.appendChild(manualOpt);

        matched.forEach(o => {
            const opt = document.createElement('option');
            opt.value = o.value;
            opt.textContent = o.text;
            opt.dataset.date = o.date;
            opt.dataset.activity = o.activity;
            opt.dataset.hadir = o.hadir;
            opt.dataset.count = o.count;
            opt.dataset.petugas = o.petugas;
            opt.dataset.type = o.type;
            f.sumber.appendChild(opt);
        });

        sessionCount.textContent = activeMode === 'session'
            ? `(${matched.length} dari ${detailOptions.length} sesi)`
            : `(${matched.length} jenis kegiatan)`;

        if (matched.some(o => o.value === currentVal)) {
            f.sumber.value = currentVal;
        } else if (activeMode !== 'manual' && matched.length > 0) {
            f.sumber.value = matched[0].value;
            selectSession();
        } else {
            f.sumber.value = 'manual';
            selectSession();
        }
    }

    function setMode(mode) {
        if (mode === 'jenis' && jenisOptions.length === 0) mode = 'manual';
        if (mode === 'session' && detailOptions.length === 0) mode = 'manual';
        activeMode = mode;

        modeJenisBtn.classList.toggle('active', mode === 'jenis');
        modeSessionBtn.classList.toggle('active', mode === 'session');
        modeManualBtn.classList.toggle('active', mode === 'manual');
        sessionBox.style.display = mode === 'manual' ? 'none' : '';
        sessionFilterRow.style.display = mode === 'session' ? '' : 'none';
        sumberLabel.textContent = mode === 'jenis' ? 'Pilih jenis kegiatan' : 'Pilih sesi presensi';

        if (mode === 'manual') {
            f.sumber.value = 'manual';
            selectSession();
        } else {
            rebuildSumberOptions();
            if (f.sumber.value === 'manual' && f.sumber.options.length > 1) {
                f.sumber.selectedIndex = 1;
                selectSession();
            }
        }
    }

    function restoreTariffs() {
        try {
            const savedHadir = localStorage.getItem('bis_tarif_hadir');
            const savedMhs = localStorage.getItem('bis_tarif_mahasiswa');
            let applied = false;
            if (savedHadir !== null && Number(savedHadir) > 0 && f.tarif_hadir.value === '0') {
                f.tarif_hadir.value = savedHadir;
                applied = true;
            }
            if (savedMhs !== null && Number(savedMhs) > 0 && f.tarif_mahasiswa.value === '0') {
                f.tarif_mahasiswa.value = savedMhs;
                applied = true;
            }
            if (applied) tarifHint.style.display = 'block';
        } catch (e) {}
    }

    function saveTariffs() {
        try {
            localStorage.setItem('bis_tarif_hadir', String(Math.max(0, Number(f.tarif_hadir.value) || 0)));
            localStorage.setItem('bis_tarif_mahasiswa', String(Math.max(0, Number(f.tarif_mahasiswa.value) || 0)));
        } catch (e) {}
    }

    modeJenisBtn.addEventListener('click', () => setMode('jenis'));
    modeSessionBtn.addEventListener('click', () => setMode('session'));
    modeManualBtn.addEventListener('click', () => setMode('manual'));
    sessionType.addEventListener('change', rebuildSumberOptions);
    sessionSearch.addEventListener('input', rebuildSumberOptions);
    f.sumber.addEventListener('change', selectSession);
    f.penerima.addEventListener('input', () => { f.penerima.dataset.autofilled = ''; });
    f.tarif_hadir.addEventListener('input', saveTariffs);
    f.tarif_mahasiswa.addEventListener('input', saveTariffs);
    tarifReset.addEventListener('click', () => {
        f.tarif_hadir.value = 0;
        f.tarif_mahasiswa.value = 0;
        tarifHint.style.display = 'none';
        saveTariffs();
        calculate();
    });
    resetBtn.addEventListener('click', () => {
        f.penerima.value = '';
        f.penerima.dataset.autofilled = '';
        sessionSearch.value = '';
        sessionType.value = '';
        setMode(jenisOptions.length > 0 ? 'jenis' : 'manual');
        formError.style.display = 'none';
    });
    form.addEventListener('input', calculate);
    form.addEventListener('submit', e => {
        const { total } = calcValues();
        if (total < 1) {
            e.preventDefault();
            formError.textContent = 'Total honor masih Rp 0. Isi tarif per kehadiran atau tarif per mahasiswa terlebih dahulu.';
            formError.style.display = 'block';
            f.tarif_hadir.focus();
            return;
        }
        saveTariffs();
    });

    restoreTariffs();
    setMode(jenisOptions.length > 0 ? 'jenis' : 'manual');
    calculate();
})();
</script>

<h4 style="margin-top:24px;margin-bottom:4px">Daftar honor</h4>
<p class="bis-hint" style="margin-bottom:10px">Tandai lunas setelah pembayaran dilakukan. Sistem mencatat pengeluaran hari ini tanpa mengirim uang. Catatan lunas terkunci.</p>

<?php if (!$honors): ?><p>Belum ada honor yang disimpan.</p><?php else: ?>
<div class="bis-toolbar">
    <div class="bis-toolbar-controls">
        <input type="search" id="bis-list-search" placeholder="Cari penerima, kegiatan, atau tanggal..." aria-label="Cari daftar honor">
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
    <thead><tr><th>Penerima dan kegiatan</th><th>Perhitungan</th><th>Total</th><th>Pembayaran</th></tr></thead>
    <tbody>
    <?php foreach ($honors as $h):
        $rowTotal = bisyarahTotal($h);
        $formattedTotal = formatCurrency($rowTotal);
        $isPaid = (bool)$h['transaksi_id'];
        $searchKey = mb_strtolower($h['penerima'] . ' ' . $h['kegiatan'] . ' ' . $h['tanggal']);
    ?>
        <tr data-row data-status="<?= $isPaid ? 'paid' : 'pending' ?>" data-search="<?= sanitize($searchKey) ?>">
            <td><strong><?= sanitize($h['penerima']) ?></strong><small><?= sanitize($h['kegiatan']) ?> · <?= sanitize($h['tanggal']) ?></small></td>
            <td><?= (int)$h['hadir'] ?> hadir × <?= formatCurrency($h['tarif_hadir']) ?><small><?= (int)$h['mahasiswa'] ?> mahasiswa × <?= formatCurrency($h['tarif_mahasiswa']) ?></small></td>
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
                    <button class="btn btn-primary btn-sm" name="action" value="pay" onclick="return confirm('Tandai lunas honor untuk <?= sanitize($h['penerima']) ?> sebesar <?= sanitize($formattedTotal) ?>? Pengeluaran akan dicatat hari ini.')">Tandai lunas</button>
                    <button class="btn btn-danger btn-sm" name="action" value="remove" onclick="return confirm('Hapus honor belum dibayar untuk <?= sanitize($h['penerima']) ?>?')">Hapus</button>
                </form>
            <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
        <tr id="bis-list-empty" style="display:none"><td colspan="4" style="text-align:center;color:#64748b;padding:20px">Tidak ada honor yang sesuai dengan filter.</td></tr>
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
        countEl.textContent = (q || activeFilter !== 'all') ? `Menampilkan ${shown} dari ${rows.length} honor` : '';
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
