<?php
if (!isset($sessions, $pdo)) return;
$catalog = bisyarahReleaseCatalog($pdo);
$jenisList = $catalog['jenis'] ?? [];

$honors = $pdo->query('SELECT b.*, t.tanggal AS dibayar FROM keuangan_bisyarah b
    LEFT JOIN keuangan_transaksi t ON t.id=b.transaksi_id ORDER BY b.tanggal DESC,b.id DESC')->fetchAll(PDO::FETCH_ASSOC);

$pending = $paid = 0;
$pendingCount = $paidCount = 0;
$activities = [];

foreach ($honors as $h) {
    $rowTotal = bisyarahTotal($h);
    $isPaid = (bool)$h['transaksi_id'];
    if ($isPaid) {
        $paid += $rowTotal;
        $paidCount++;
    } else {
        $pending += $rowTotal;
        $pendingCount++;
    }

    $keg = (string)$h['kegiatan'];
    if (!isset($activities[$keg])) {
        $activities[$keg] = [
            'kegiatan' => $keg,
            'tanggal' => (string)$h['tanggal'],
            'dosen' => [],
            'hadir' => 0,
            'kelas' => 0,
            'mahasiswa' => 0,
            'total' => 0,
            'paid_total' => 0,
            'pending_total' => 0,
            'paid_count' => 0,
            'pending_count' => 0,
            'tx_ids' => [],
            'rows' => [],
        ];
    }
    $act = &$activities[$keg];
    $act['rows'][] = $h;
    $act['dosen'][$h['penerima']] = true;
    $act['hadir'] += (int)$h['hadir'];
    $act['kelas'] += (int)($h['kelas'] ?? 1);
    $act['mahasiswa'] += (int)$h['mahasiswa'];
    $act['total'] += $rowTotal;
    if (strcmp((string)$h['tanggal'], $act['tanggal']) > 0) {
        $act['tanggal'] = (string)$h['tanggal'];
    }
    if ($isPaid) {
        $act['paid_total'] += $rowTotal;
        $act['paid_count']++;
        $act['tx_ids'][] = 'Transaksi #' . (int)$h['transaksi_id'];
    } else {
        $act['pending_total'] += $rowTotal;
        $act['pending_count']++;
    }
    unset($act);
}

$selectedKegiatan = trim((string)($_GET['kegiatan'] ?? ''));
$activeActivity = ($selectedKegiatan !== '' && isset($activities[$selectedKegiatan])) ? $activities[$selectedKegiatan] : null;

$today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
$token = csrfToken();
$legacy = array_filter($transactions, static fn($t) => $t['jenis'] === 'pengeluaran'
    && !isset($linkedPayments[$t['id']]) && strcasecmp(trim($t['kategori'] ?? ''), 'Bisyarah') === 0);
$legacyTotal = array_sum(array_column($legacy, 'jumlah'));
$notice = $_SESSION['bisyarah_notice'] ?? null;
unset($_SESSION['bisyarah_notice']);
$isErrorNotice = $notice !== null && preg_match('/^(Gagal|Periksa|Lengkapi|Presensi|Honor sudah|Honor tidak|Honor untuk|Tindakan|Total honor|Pilih kegiatan|Kegiatan tidak|Jumlah kelas)/i', trim($notice)) === 1;
$hasJenis = count($jenisList) > 0;
$baseBisyarahUrl = (defined('BASE_URL') ? BASE_URL : '') . '/admin/keuangan.php?view=bisyarah';
?>
<style>
.bis-cards {display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,210px),1fr));gap:12px;margin:14px 0 18px}
.bis-card {padding:14px 16px;border-radius:10px;border:1px solid #e2e8f0;background:#f8fafc}
.bis-card.pending {background:#fffbeb;border-color:#fde68a;color:#92400e}
.bis-card.paid {background:#ecfdf5;border-color:#a7f3d0;color:#065f46}
.bis-card.total {background:#eff6ff;border-color:#bfdbfe;color:#1e40af}
.bis-card-label {font-size:12px;font-weight:600;text-transform:uppercase;letter-spacing:.03em;opacity:.85}
.bis-card-value {font-size:20px;font-weight:700;margin:4px 0 2px}
.bis-card-meta {font-size:12px;opacity:.85}
.bis-notice {padding:12px 14px;border-radius:8px;margin:0 0 16px;font-size:14px;font-weight:500;border:1px solid #a7f3d0;background:#ecfdf5;color:#065f46}
.bis-notice.error {border-color:#fecaca;background:#fef2f2;color:#991b1b}
.bis-top-bar {display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin:6px 0 12px}
.bis-top-bar h4 {margin:0}
.bis-top-bar .btn {width:auto;margin:0}
.bis-toolbar {display:flex;gap:10px;flex-wrap:wrap;align-items:center;justify-content:space-between;margin:10px 0 12px}
.bis-toolbar-controls {display:flex;gap:8px;flex-wrap:wrap;align-items:center;flex:1;min-width:240px}
.bis-toolbar-controls input {box-sizing:border-box;padding:8px 10px;border:1px solid #cbd5e1;border-radius:7px;font-size:14px;background:#fff;color:#0f172a;max-width:280px;flex:1;min-width:180px}
.bis-pills {display:inline-flex;gap:6px;flex-wrap:wrap}
.bis-pill {border:1px solid #cbd5e1;background:#fff;color:#334155;padding:6px 11px;border-radius:999px;font-size:13px;font-weight:600;cursor:pointer}
.bis-pill.active {background:#0f766e;border-color:#0f766e;color:#fff}
.bis-table {width:100%;border-collapse:collapse;text-align:left;font-size:14px}
.bis-table th {background:#f1f5f9;color:#334155;font-size:13px;padding:10px 8px;border-bottom:2px solid #cbd5e1;white-space:nowrap}
.bis-table td {padding:12px 8px;border-bottom:1px solid #e2e8f0;vertical-align:top}
.bis-table small {display:block;margin-top:4px;color:#64748b;font-size:12px}
.bis-table .btn {width:auto;margin:0}
.bis-keg-link {color:#0f172a;font-weight:700;text-decoration:none}
.bis-keg-link:hover {color:#0f766e;text-decoration:underline}
.bis-badge {display:inline-block;padding:2px 9px;border-radius:999px;font-size:12px;font-weight:600}
.bis-badge.pending {background:#fef3c7;color:#92400e}
.bis-badge.paid {background:#d1fae5;color:#065f46}
.bis-row-actions {display:flex;gap:6px;flex-wrap:wrap;margin-top:6px}
.bis-modal-backdrop {display:none;position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:1050;align-items:center;justify-content:center;padding:16px}
.bis-modal {background:#fff;border-radius:12px;width:100%;max-width:680px;max-height:92vh;overflow-y:auto;padding:20px;box-shadow:0 20px 45px rgba(15,23,42,.25)}
.bis-modal-head {display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:14px;padding-bottom:10px;border-bottom:1px solid #e2e8f0}
.bis-modal-head h4 {margin:0}
.bis-close {border:0;background:#f1f5f9;color:#334155;width:32px;height:32px;border-radius:8px;font-size:18px;line-height:1;cursor:pointer}
.bis-step {background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:14px;margin-bottom:12px}
.bis-step-title {font-size:12px;font-weight:700;color:#0f766e;text-transform:uppercase;letter-spacing:.03em;margin:0 0 10px}
.bis-grid {display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,200px),1fr));gap:12px}
.bis-grid label {display:grid;gap:5px;font-size:13px;font-weight:600;color:#334155}
.bis-grid input,.bis-grid select {box-sizing:border-box;width:100%;min-width:0;padding:9px 10px;border:1px solid #cbd5e1;border-radius:7px;font-size:14px;background:#fff;color:#0f172a}
.bis-hint {font-size:12px;color:#64748b;margin:4px 0 0;font-weight:400}
.bis-preview-box {display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;background:#edf6f5;color:#134e4a;padding:12px 14px;border-radius:8px;margin:12px 0}
.bis-preview-total {font-size:18px;font-weight:700}
.bis-inline-err {display:none;padding:10px 12px;border-radius:7px;background:#fef2f2;border:1px solid #fecaca;color:#991b1b;font-size:13px;margin:10px 0}
.bis-actions {display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end;margin-top:12px}
.bis-actions .btn {width:auto;margin:0}
.bis-link-btn {background:none;border:0;color:#0f766e;text-decoration:underline;cursor:pointer;padding:0;font-size:12px}
</style>

<?php if ($notice !== null): ?>
    <p role="status" class="bis-notice<?= $isErrorNotice ? ' error' : '' ?>"><?= sanitize($notice) ?></p>
<?php endif; ?>

<?php if ($activeActivity !== null): ?>
    <!-- LEVEL 2: DETAIL KEGIATAN (Daftar Nama Dosen & Bisyarah) -->
    <div class="bis-top-bar">
        <div>
            <h4><?= sanitize($activeActivity['kegiatan']) ?></h4>
            <p class="bis-hint">Daftar nama dosen dan rincian bisyarah untuk kegiatan ini. Tandai lunas setelah pembayaran dilakukan.</p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <a href="<?= sanitize($baseBisyarahUrl) ?>" class="btn btn-secondary">← Kembali ke Daftar Kegiatan</a>
            <button type="button" class="btn btn-success" id="bis-open-modal">+ Tambah Anggaran Bisyarah</button>
        </div>
    </div>

    <div class="bis-cards">
        <div class="bis-card pending">
            <div class="bis-card-label">Belum dibayar</div>
            <div class="bis-card-value"><?= formatCurrency($activeActivity['pending_total']) ?></div>
            <div class="bis-card-meta"><?= $activeActivity['pending_count'] ?> dosen menunggu pembayaran</div>
        </div>
        <div class="bis-card paid">
            <div class="bis-card-label">Sudah dibayar</div>
            <div class="bis-card-value"><?= formatCurrency($activeActivity['paid_total']) ?></div>
            <div class="bis-card-meta"><?= $activeActivity['paid_count'] ?> dosen lunas</div>
        </div>
        <div class="bis-card total">
            <div class="bis-card-label">Total Kegiatan</div>
            <div class="bis-card-value"><?= formatCurrency($activeActivity['total']) ?></div>
            <div class="bis-card-meta"><?= count($activeActivity['dosen']) ?> dosen · <?= $activeActivity['hadir'] ?> pertemuan · <?= $activeActivity['mahasiswa'] ?> mahasiswa</div>
        </div>
    </div>

    <div class="bis-toolbar">
        <div class="bis-toolbar-controls">
            <input type="search" id="bis-list-search" placeholder="Cari nama dosen atau tanggal..." aria-label="Cari nama dosen">
            <div class="bis-pills" role="group" aria-label="Filter status pembayaran">
                <button type="button" class="bis-pill active" data-filter="all">Semua (<?= count($activeActivity['rows']) ?>)</button>
                <button type="button" class="bis-pill" data-filter="pending">Belum dibayar (<?= $activeActivity['pending_count'] ?>)</button>
                <button type="button" class="bis-pill" data-filter="paid">Lunas (<?= $activeActivity['paid_count'] ?>)</button>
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
        <?php foreach ($activeActivity['rows'] as $h):
            $rowTotal = bisyarahTotal($h);
            $formattedTotal = formatCurrency($rowTotal);
            $isPaid = (bool)$h['transaksi_id'];
            $kelasCount = (int)($h['kelas'] ?? 1);
            $searchKey = mb_strtolower($h['penerima'] . ' ' . $h['tanggal']);
        ?>
            <tr data-row data-status="<?= $isPaid ? 'paid' : 'pending' ?>" data-search="<?= sanitize($searchKey) ?>">
                <td><strong><?= sanitize($h['penerima']) ?></strong><small><?= sanitize($h['tanggal']) ?></small></td>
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
                        <input type="hidden" name="return_kegiatan" value="<?= sanitize($activeActivity['kegiatan']) ?>">
                        <input type="hidden" name="id" value="<?= (int)$h['id'] ?>">
                        <button class="btn btn-primary btn-sm" name="action" value="pay" onclick="return confirm('Tandai lunas bisyarah untuk <?= sanitize($h['penerima']) ?> sebesar <?= sanitize($formattedTotal) ?>? Pengeluaran akan dicatat hari ini.')">Tandai lunas</button>
                        <button class="btn btn-danger btn-sm" name="action" value="remove" onclick="return confirm('Hapus bisyarah belum dibayar untuk <?= sanitize($h['penerima']) ?>?')">Hapus</button>
                    </form>
                <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
            <tr id="bis-list-empty" style="display:none"><td colspan="6" style="text-align:center;color:#64748b;padding:20px">Tidak ada nama dosen yang sesuai dengan filter.</td></tr>
        </tbody>
    </table>
    </div>
<?php else: ?>
    <!-- LEVEL 1: LIST KEGIATAN BISYARAH -->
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
            <div class="bis-card-meta"><?= count($activities) ?> jenis kegiatan<?= $legacyTotal > 0 ? ' + transaksi lama' : '' ?></div>
        </div>
    </div>

    <div class="bis-top-bar">
        <div>
            <h4>Daftar Kegiatan Bisyarah</h4>
            <p class="bis-hint">Pilih kegiatan untuk melihat daftar nama dosen dan rincian bisyarahnya, atau tambah jenis anggaran bisyarah baru.</p>
        </div>
        <button type="button" class="btn btn-success" id="bis-open-modal">+ Tambah Anggaran Bisyarah</button>
    </div>

    <?php if (!$activities): ?>
        <p>Belum ada rencana anggaran bisyarah. Klik <strong>+ Tambah Anggaran Bisyarah</strong> di atas untuk membuat atau merilis anggaran.</p>
    <?php else: ?>
    <div class="bis-toolbar">
        <div class="bis-toolbar-controls">
            <input type="search" id="bis-list-search" placeholder="Cari nama kegiatan atau tanggal..." aria-label="Cari daftar kegiatan">
            <div class="bis-pills" role="group" aria-label="Filter status kegiatan">
                <button type="button" class="bis-pill active" data-filter="all">Semua (<?= count($activities) ?>)</button>
                <button type="button" class="bis-pill" data-filter="pending">Ada belum dibayar</button>
                <button type="button" class="bis-pill" data-filter="paid">Semua lunas</button>
            </div>
        </div>
        <span class="bis-hint" id="bis-list-count"></span>
    </div>

    <div style="overflow-x:auto">
    <table class="bis-table" id="bis-table">
        <thead>
            <tr>
                <th>Kegiatan</th>
                <th>Jumlah Dosen</th>
                <th>Kehadiran &amp; Kelas</th>
                <th>Total Mahasiswa</th>
                <th>Total Bisyarah</th>
                <th>Status</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($activities as $act):
            $detailUrl = $baseBisyarahUrl . '&kegiatan=' . urlencode($act['kegiatan']);
            $allPaid = $act['pending_count'] === 0 && $act['paid_count'] > 0;
            $statusKey = $allPaid ? 'paid' : 'pending';
            $searchKey = mb_strtolower($act['kegiatan'] . ' ' . $act['tanggal']);
        ?>
            <tr data-row data-status="<?= $statusKey ?>" data-search="<?= sanitize($searchKey) ?>">
                <td>
                    <a href="<?= sanitize($detailUrl) ?>" class="bis-keg-link"><?= sanitize($act['kegiatan']) ?></a>
                    <small>Update: <?= sanitize($act['tanggal']) ?></small>
                </td>
                <td><strong><?= count($act['dosen']) ?></strong> dosen</td>
                <td><?= (int)$act['hadir'] ?> pertemuan<small><?= (int)$act['kelas'] ?> kelas</small></td>
                <td><?= (int)$act['mahasiswa'] ?> mahasiswa</td>
                <td><strong><?= formatCurrency($act['total']) ?></strong></td>
                <td>
                    <?php if ($allPaid): ?>
                        <span class="bis-badge paid">Lunas (<?= $act['paid_count'] ?>)</span>
                    <?php elseif ($act['paid_count'] > 0): ?>
                        <span class="bis-badge pending"><?= $act['pending_count'] ?> belum · <?= $act['paid_count'] ?> lunas</span>
                    <?php else: ?>
                        <span class="bis-badge pending">Belum dibayar (<?= $act['pending_count'] ?>)</span>
                    <?php endif; ?>
                    <?php if ($act['tx_ids']): ?>
                        <small><?= sanitize(implode(', ', $act['tx_ids'])) ?></small>
                    <?php endif; ?>
                </td>
                <td>
                    <div class="bis-row-actions" style="margin-top:0">
                        <a href="<?= sanitize($detailUrl) ?>" class="btn btn-primary btn-sm">Lihat Detail</a>
                        <?php if ($act['pending_count'] > 0): ?>
                            <form method="post" data-no-spa style="margin:0">
                                <input type="hidden" name="csrf_token" value="<?= $token ?>">
                                <input type="hidden" name="view" value="bisyarah">
                                <input type="hidden" name="kegiatan" value="<?= sanitize($act['kegiatan']) ?>">
                                <button class="btn btn-danger btn-sm" name="action" value="remove-activity" onclick="return confirm('Hapus <?= (int)$act['pending_count'] ?> bisyarah belum dibayar pada kegiatan <?= sanitize($act['kegiatan']) ?>?')">Delete</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
            <tr id="bis-list-empty" style="display:none"><td colspan="7" style="text-align:center;color:#64748b;padding:20px">Tidak ada kegiatan yang sesuai dengan filter.</td></tr>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
<?php endif; ?>

<?php if ($activeActivity !== null || $activities): ?>
<script>
(() => {
    const search = document.getElementById('bis-list-search');
    const pills = Array.from(document.querySelectorAll('.bis-pill[data-filter]'));
    const rows = Array.from(document.querySelectorAll('#bis-table tbody tr[data-row]'));
    const emptyRow = document.getElementById('bis-list-empty');
    const countEl = document.getElementById('bis-list-count');
    if (!search || !emptyRow) return;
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

<!-- Modal Tambah Anggaran Bisyarah -->
<div class="bis-modal-backdrop" id="bis-modal-backdrop" aria-hidden="true">
    <div class="bis-modal" role="dialog" aria-modal="true" aria-labelledby="bis-modal-title">
        <div class="bis-modal-head">
            <h4 id="bis-modal-title">Tambah Anggaran Bisyarah</h4>
            <button type="button" class="bis-close" id="bis-close-modal" aria-label="Tutup">&times;</button>
        </div>

        <form method="post" data-no-spa id="bis-form">
            <input type="hidden" name="csrf_token" value="<?= $token ?>">
            <input type="hidden" name="view" value="bisyarah">
            <input type="hidden" name="action" id="bis-action" value="<?= $hasJenis ? 'release' : 'save' ?>">
            <input type="hidden" name="release_mode" id="bis-release-mode" value="<?= $hasJenis ? 'jenis' : '' ?>">
            <input type="hidden" name="release_target" id="bis-release-target" value="">
            <input type="hidden" name="sumber" value="manual">
            <?php if ($activeActivity !== null): ?>
                <input type="hidden" name="return_kegiatan" value="<?= sanitize($activeActivity['kegiatan']) ?>">
            <?php endif; ?>

            <div class="bis-step">
                <div class="bis-step-title">1. Pilih / Tambah Jenis Bisyarah</div>
                <div class="bis-grid">
                    <label style="grid-column:1/-1">Jenis Bisyarah
                        <select id="bis-select-jenis">
                            <?php foreach ($jenisList as $key => $g): ?>
                                <option value="<?= sanitize($key) ?>"
                                    data-dosen="<?= (int)$g['jumlah_dosen'] ?>"
                                    data-hadir="<?= (int)$g['jumlah_hadir'] ?>"
                                    data-kelas="<?= (int)$g['jumlah_kelas'] ?>"
                                    data-mhs="<?= (int)$g['jumlah_mahasiswa'] ?>">
                                    <?= sanitize($g['label']) ?> (Presensi) · <?= (int)$g['jumlah_dosen'] ?> dosen · <?= (int)$g['jumlah_hadir'] ?> pertemuan · <?= (int)$g['jumlah_kelas'] ?> kelas · <?= (int)$g['jumlah_mahasiswa'] ?> mahasiswa
                                </option>
                            <?php endforeach; ?>
                            <option value="__custom__">+ Jenis Bisyarah Lainnya (Isi Sendiri)</option>
                        </select>
                    </label>
                </div>

                <div id="bis-custom-fields" class="bis-grid" style="margin-top:12px;<?= $hasJenis ? 'display:none;' : '' ?>">
                    <label>Nama Jenis Bisyarah / Kegiatan
                        <input name="kegiatan" id="bis-custom-kegiatan" maxlength="180" value="<?= $activeActivity !== null ? sanitize($activeActivity['kegiatan']) : '' ?>" placeholder="Contoh: Rapat / Pengawas / Panitia">
                    </label>
                    <label>Nama Dosen / Penerima
                        <input name="penerima" id="bis-custom-penerima" maxlength="150" list="bis-names" placeholder="Nama lengkap penerima">
                        <datalist id="bis-names">
                            <?php foreach ($pdo->query("SELECT DISTINCT nama_lengkap FROM users WHERE role='dosen' ORDER BY nama_lengkap") as $person): ?>
                                <option value="<?= sanitize($person['nama_lengkap'] ?? '') ?>"></option>
                            <?php endforeach; ?>
                        </datalist>
                    </label>
                    <label>Tanggal
                        <input type="date" name="tanggal" id="bis-custom-tanggal" value="<?= $today ?>">
                    </label>
                    <label>Jumlah Kehadiran (Pertemuan)
                        <input type="number" name="hadir" id="bis-custom-hadir" min="1" max="100000" value="1">
                    </label>
                    <label>Jumlah Kelas
                        <input type="number" name="kelas" id="bis-custom-kelas" min="1" max="100000" value="1">
                    </label>
                    <label>Jumlah Mahasiswa
                        <input type="number" name="mahasiswa" id="bis-custom-mhs" min="0" max="100000" value="0">
                    </label>
                </div>
            </div>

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

            <div class="bis-preview-box" aria-live="polite">
                <span id="bis-preview-detail">Pilih jenis bisyarah dan isi nominal.</span>
                <span class="bis-preview-total" id="bis-preview-total">Estimasi: Rp 0</span>
            </div>
            <div id="bis-form-error" class="bis-inline-err" role="alert"></div>

            <div class="bis-actions">
                <button type="button" class="btn btn-secondary" id="bis-cancel-modal">Batal</button>
                <button type="submit" class="btn btn-primary" id="bis-btn-rilis">Rilis Rencana Anggaran Bisyarah</button>
            </div>
        </form>
    </div>
</div>

<script>
(() => {
    const backdrop = document.getElementById('bis-modal-backdrop');
    const openBtn = document.getElementById('bis-open-modal');
    const closeBtn = document.getElementById('bis-close-modal');
    const cancelBtn = document.getElementById('bis-cancel-modal');

    const form = document.getElementById('bis-form');
    const actionInput = document.getElementById('bis-action');
    const modeInput = document.getElementById('bis-release-mode');
    const targetInput = document.getElementById('bis-release-target');
    const selJenis = document.getElementById('bis-select-jenis');
    const customBox = document.getElementById('bis-custom-fields');

    const cKegiatan = document.getElementById('bis-custom-kegiatan');
    const cPenerima = document.getElementById('bis-custom-penerima');
    const cTanggal = document.getElementById('bis-custom-tanggal');
    const cHadir = document.getElementById('bis-custom-hadir');
    const cKelas = document.getElementById('bis-custom-kelas');
    const cMhs = document.getElementById('bis-custom-mhs');

    const tHadir = document.getElementById('bis-tarif-hadir');
    const tMhs = document.getElementById('bis-tarif-mhs');
    const tarifHint = document.getElementById('bis-tarif-hint');
    const tarifReset = document.getElementById('bis-tarif-reset');
    const previewDetail = document.getElementById('bis-preview-detail');
    const previewTotal = document.getElementById('bis-preview-total');
    const formError = document.getElementById('bis-form-error');

    const rp = n => 'Rp ' + (Number(n) || 0).toLocaleString('id-ID');

    function openModal() {
        backdrop.style.display = 'flex';
        backdrop.setAttribute('aria-hidden', 'false');
        syncMode();
    }

    function closeModal() {
        backdrop.style.display = 'none';
        backdrop.setAttribute('aria-hidden', 'true');
        formError.style.display = 'none';
    }

    function syncMode() {
        const isCustom = selJenis.value === '__custom__';
        customBox.style.display = isCustom ? 'grid' : 'none';
        actionInput.value = isCustom ? 'save' : 'release';
        modeInput.value = isCustom ? '' : 'jenis';
        targetInput.value = isCustom ? '' : selJenis.value;

        cKegiatan.required = isCustom;
        cPenerima.required = isCustom;
        cTanggal.required = isCustom;
        cHadir.required = isCustom;
        cKelas.required = isCustom;
        cMhs.required = isCustom;
        updatePreview();
    }

    function updatePreview() {
        const th = Math.max(0, Number(tHadir.value) || 0);
        const tm = Math.max(0, Number(tMhs.value) || 0);
        if (selJenis.value === '__custom__') {
            const h = Math.max(0, Number(cHadir.value) || 0);
            const k = Math.max(1, Number(cKelas.value) || 1);
            const m = Math.max(0, Number(cMhs.value) || 0);
            const tot = h * th + m * tm;
            previewDetail.textContent = `${h} pertemuan · ${k} kelas · ${m} mahasiswa`;
            previewTotal.textContent = 'Total: ' + rp(tot);
            if (tot > 0) formError.style.display = 'none';
            return tot;
        }
        const opt = selJenis.selectedOptions[0];
        if (!opt) return 0;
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

    if (openBtn) openBtn.addEventListener('click', openModal);
    closeBtn.addEventListener('click', closeModal);
    cancelBtn.addEventListener('click', closeModal);
    backdrop.addEventListener('click', e => { if (e.target === backdrop) closeModal(); });

    selJenis.addEventListener('change', syncMode);
    form.addEventListener('input', () => { saveTariffs(); updatePreview(); });
    tarifReset.addEventListener('click', () => {
        tHadir.value = 0; tMhs.value = 0;
        tarifHint.style.display = 'none';
        saveTariffs(); updatePreview();
    });
    form.addEventListener('submit', e => {
        if (updatePreview() < 1) {
            e.preventDefault();
            formError.textContent = 'Nominal total bisyarah masih Rp 0. Isi nominal per pertemuan atau per mahasiswa terlebih dahulu.';
            formError.style.display = 'block';
            tHadir.focus();
            return;
        }
        saveTariffs();
    });

    restoreTariffs();
    syncMode();
})();
</script>

<?php if ($legacy): ?>
<details style="margin-top:16px">
    <summary>Pengeluaran Bisyarah dari menu Transaksi di luar rekap honor · <?= formatCurrency($legacyTotal) ?></summary>
    <?php foreach ($legacy as $t): ?>
        <p><?= sanitize($t['tanggal'].' · '.$t['nama'].' · '.($t['keterangan'] ?? '')) ?> · <?= formatCurrency($t['jumlah']) ?></p>
    <?php endforeach; ?>
</details>
<?php endif; ?>
