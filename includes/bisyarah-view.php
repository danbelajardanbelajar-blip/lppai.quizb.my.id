<?php
if (!isset($sessions, $pdo)) return;
$catalog = bisyarahReleaseCatalog($pdo);
$jenisList = $catalog['jenis'] ?? [];

$honors = $pdo->query('SELECT b.*, t.tanggal AS dibayar FROM keuangan_bisyarah b
    LEFT JOIN keuangan_transaksi t ON t.id=b.transaksi_id ORDER BY b.id ASC')->fetchAll(PDO::FETCH_ASSOC);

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
            'k1_nama' => (string)($h['k1_nama'] ?? 'Koreksi Soal'),
            'k1_tarif' => (int)($h['tarif_mahasiswa'] ?? 0),
            'k2_nama' => (string)($h['k2_nama'] ?? 'Konsumsi tes'),
            'k2_tarif' => (int)($h['k2_tarif'] ?? 0),
            'k3_nama' => (string)($h['k3_nama'] ?? 'Tutorial'),
            'k3_tarif' => (int)($h['k3_tarif'] ?? ($h['tarif_hadir'] ?? 0)),
            'dosen' => [],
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
    $act['mahasiswa'] += (int)$h['mahasiswa'];
    $act['total'] += $rowTotal;
    if (strcmp((string)$h['tanggal'], $act['tanggal']) > 0) {
        $act['tanggal'] = (string)$h['tanggal'];
    }
    if ((int)($h['k2_tarif'] ?? 0) > 0) $act['k2_tarif'] = (int)$h['k2_tarif'];
    if ((int)($h['k3_tarif'] ?? 0) > 0) $act['k3_tarif'] = (int)$h['k3_tarif'];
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

$activities = array_reverse($activities, true);
$selectedKegiatan = trim((string)($_GET['kegiatan'] ?? ''));
$activeActivity = ($selectedKegiatan !== '' && isset($activities[$selectedKegiatan])) ? $activities[$selectedKegiatan] : null;

$today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
$token = csrfToken();
$legacy = array_filter($transactions, static fn($t) => $t['jenis'] === 'pengeluaran'
    && !isset($linkedPayments[$t['id']]) && strcasecmp(trim($t['kategori'] ?? ''), 'Bisyarah') === 0);
$legacyTotal = array_sum(array_column($legacy, 'jumlah'));
$notice = $_SESSION['bisyarah_notice'] ?? null;
unset($_SESSION['bisyarah_notice']);
$isErrorNotice = $notice !== null && preg_match('/^(Gagal|Periksa|Lengkapi|Presensi|Honor sudah|Honor tidak|Honor untuk|Tindakan|Total honor|Pilih kegiatan|Kegiatan tidak|Jumlah kelas|Sumber presensi|Data tidak|Nama penerima|Tidak ada)/i', trim($notice)) === 1;
$hasJenis = count($jenisList) > 0;
$baseBisyarahUrl = (defined('BASE_URL') ? BASE_URL : '') . '/admin/keuangan.php?view=bisyarah';

$indoMonths = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','Nopember','Desember'];
$dtNow = new DateTimeImmutable($activeActivity['tanggal'] ?? $today);
$tglCetak = (int)$dtNow->format('j') . ' ' . ($indoMonths[(int)$dtNow->format('n')] ?? $dtNow->format('F')) . ' ' . $dtNow->format('Y');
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
.bis-table td {padding:10px 8px;border-bottom:1px solid #e2e8f0;vertical-align:top}
.bis-table small {display:block;margin-top:3px;color:#64748b;font-size:12px}
.bis-table .btn {width:auto;margin:0}
.bis-sheet {width:100%;border-collapse:collapse;font-size:13px;background:#fff}
.bis-sheet th,.bis-sheet td {border:1px solid #475569;padding:7px 8px;vertical-align:middle}
.bis-sheet thead th {background:#f8fafc;color:#0f172a;text-align:center;font-weight:700}
.bis-sheet .num {text-align:right;white-space:nowrap}
.bis-sheet .ctr {text-align:center;white-space:nowrap}
.bis-sheet tfoot td {font-weight:700;background:#f8fafc}
.bis-print-banner {background:#f59e0b;color:#0f172a;text-align:center;font-weight:700;padding:8px 12px;margin-bottom:8px;border:1px solid #d97706;font-size:15px}
.bis-keg-link {color:#0f172a;font-weight:700;text-decoration:none}
.bis-keg-link:hover {color:#0f766e;text-decoration:underline}
.bis-badge {display:inline-block;padding:2px 9px;border-radius:999px;font-size:12px;font-weight:600}
.bis-badge.pending {background:#fef3c7;color:#92400e}
.bis-badge.paid {background:#d1fae5;color:#065f46}
.bis-row-actions {display:flex;gap:5px;flex-wrap:wrap;margin-top:4px}
.bis-modal-backdrop {display:none;position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:1050;align-items:center;justify-content:center;padding:16px}
.bis-modal {background:#fff;border-radius:12px;width:100%;max-width:740px;max-height:92vh;overflow-y:auto;padding:20px;box-shadow:0 20px 45px rgba(15,23,42,.25)}
.bis-modal-head {display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:14px;padding-bottom:10px;border-bottom:1px solid #e2e8f0}
.bis-modal-head h4 {margin:0}
.bis-close {border:0;background:#f1f5f9;color:#334155;width:32px;height:32px;border-radius:8px;font-size:18px;line-height:1;cursor:pointer}
.bis-step {background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:12px 14px;margin-bottom:12px}
.bis-step-title {font-size:12px;font-weight:700;color:#0f766e;text-transform:uppercase;letter-spacing:.03em;margin:0 0 10px}
.bis-grid {display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,180px),1fr));gap:10px}
.bis-grid label {display:grid;gap:4px;font-size:12px;font-weight:600;color:#334155}
.bis-grid input,.bis-grid select {box-sizing:border-box;width:100%;min-width:0;padding:8px 10px;border:1px solid #cbd5e1;border-radius:7px;font-size:14px;background:#fff;color:#0f172a}
.bis-hint {font-size:12px;color:#64748b;margin:4px 0 0;font-weight:400}
.bis-actions {display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end;margin-top:12px}
.bis-actions .btn {width:auto;margin:0}
.bis-modal-tabs {display:inline-flex;background:#e2e8f0;padding:3px;border-radius:8px;gap:4px;margin-bottom:14px}
.bis-modal-tabs button {border:0;background:transparent;padding:7px 13px;border-radius:6px;font-size:13px;font-weight:600;color:#475569;cursor:pointer}
.bis-modal-tabs button.active {background:#fff;color:#0f172a;box-shadow:0 1px 2px rgba(15,23,42,.08)}
.bis-chk-list {max-height:170px;overflow-y:auto;border:1px solid #cbd5e1;border-radius:7px;background:#fff;padding:8px;display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:6px}
.bis-chk-item {display:flex;gap:7px;align-items:center;font-size:13px;font-weight:400;color:#1e293b;cursor:pointer}
.bis-chk-item input {width:auto;margin:0}
.bis-print-sign {display:none;margin-top:20px;font-size:13px}
@media print {
    body * {visibility:hidden !important}
    #bis-print-area, #bis-print-area * {visibility:visible !important}
    #bis-print-area {position:fixed;left:0;top:0;width:100%;padding:10px;background:#fff}
    #bis-print-area .no-print {display:none !important}
    #bis-print-area .print-only {display:table-cell !important}
    #bis-print-area .bis-print-sign {display:block !important}
    #bis-print-area .bis-print-banner {-webkit-print-color-adjust:exact;print-color-adjust:exact}
}
</style>

<?php if ($notice !== null): ?>
    <p role="status" class="bis-notice<?= $isErrorNotice ? ' error' : '' ?>"><?= sanitize($notice) ?></p>
<?php endif; ?>

<?php if ($activeActivity !== null): ?>
    <div class="bis-top-bar no-print">
        <div>
            <h4><?= sanitize($activeActivity['kegiatan']) ?></h4>
            <p class="bis-hint">Format 3 komponen LPPAI. Anda bisa mengedit rincian per baris, menambah petugas Input Nilai, menandai lunas, atau mencetak daftar tanda tangan.</p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <a href="<?= sanitize($baseBisyarahUrl) ?>" class="btn btn-secondary">← Kembali ke Daftar Kegiatan</a>
            <button type="button" class="btn btn-warning" onclick="window.print()">Cetak Daftar Tanda Tangan</button>
            <button type="button" class="btn btn-success" id="bis-open-add-row">+ Tambah Baris / Petugas</button>
        </div>
    </div>

    <div class="bis-cards no-print">
        <div class="bis-card pending">
            <div class="bis-card-label">Belum dibayar</div>
            <div class="bis-card-value"><?= formatCurrency($activeActivity['pending_total']) ?></div>
            <div class="bis-card-meta"><?= $activeActivity['pending_count'] ?> penerima menunggu pembayaran</div>
        </div>
        <div class="bis-card paid">
            <div class="bis-card-label">Sudah dibayar</div>
            <div class="bis-card-value"><?= formatCurrency($activeActivity['paid_total']) ?></div>
            <div class="bis-card-meta"><?= $activeActivity['paid_count'] ?> penerima lunas</div>
        </div>
        <div class="bis-card total">
            <div class="bis-card-label">Total Kegiatan</div>
            <div class="bis-card-value"><?= formatCurrency($activeActivity['total']) ?></div>
            <div class="bis-card-meta"><?= count($activeActivity['rows']) ?> baris penerima</div>
        </div>
    </div>

    <div class="bis-toolbar no-print">
        <div class="bis-toolbar-controls">
            <input type="search" id="bis-list-search" placeholder="Cari nama dosen atau petugas..." aria-label="Cari nama penerima">
            <div class="bis-pills" role="group" aria-label="Filter status pembayaran">
                <button type="button" class="bis-pill active" data-filter="all">Semua (<?= count($activeActivity['rows']) ?>)</button>
                <button type="button" class="bis-pill" data-filter="pending">Belum dibayar (<?= $activeActivity['pending_count'] ?>)</button>
                <button type="button" class="bis-pill" data-filter="paid">Lunas (<?= $activeActivity['paid_count'] ?>)</button>
            </div>
        </div>
        <span class="bis-hint" id="bis-list-count"></span>
    </div>

    <div id="bis-print-area">
        <div class="bis-print-banner"><?= sanitize($activeActivity['kegiatan']) ?></div>
        <div style="overflow-x:auto">
        <table class="bis-sheet" id="bis-table">
            <thead>
                <tr>
                    <th rowspan="2">NO</th>
                    <th rowspan="2">NAMA</th>
                    <th colspan="2"><?= sanitize($activeActivity['k1_nama']) ?><br><small>(<?= formatCurrency($activeActivity['k1_tarif']) ?>)</small></th>
                    <th colspan="3"><?= sanitize($activeActivity['k2_nama']) ?><br><small>(<?= formatCurrency($activeActivity['k2_tarif']) ?>)</small></th>
                    <th colspan="3"><?= sanitize($activeActivity['k3_nama']) ?><br><small>(<?= formatCurrency($activeActivity['k3_tarif']) ?>)</small></th>
                    <th rowspan="2">JUMLAH</th>
                    <th rowspan="2" class="no-print">PEMBAYARAN &amp; AKSI</th>
                    <th rowspan="2" class="print-only" style="display:none;min-width:110px">TANDA TANGAN</th>
                </tr>
                <tr>
                    <th>mhsw</th><th>Nominal</th>
                    <th>kelas</th><th>hari</th><th>Nominal</th>
                    <th>kelas</th><th>hari</th><th>Nominal</th>
                </tr>
            </thead>
            <tbody>
            <?php
            $no = 1;
            $grandTotal = 0;
            foreach ($activeActivity['rows'] as $h):
                $isThree = bisyarahIsThreeComponent($h);
                $mhs = (int)$h['mahasiswa'];
                $t1 = (int)$h['tarif_mahasiswa'];
                $sub1 = $mhs * $t1;

                if ($isThree) {
                    $k2k = (int)$h['k2_kelas']; $k2h = (int)$h['k2_hari']; $t2 = (int)$h['k2_tarif'];
                    $k3k = (int)$h['k3_kelas']; $k3h = (int)$h['k3_hari']; $t3 = (int)$h['k3_tarif'];
                } else {
                    $k2k = 0; $k2h = 0; $t2 = 0;
                    $k3k = (int)($h['kelas'] ?? 1); $k3h = (int)$h['hadir']; $t3 = (int)$h['tarif_hadir'];
                }
                $sub2 = $k2h * $t2;
                $sub3 = $k3h * $t3;
                $rowTotal = $sub1 + $sub2 + $sub3;
                $grandTotal += $rowTotal;
                $formattedTotal = formatCurrency($rowTotal);
                $isPaid = (bool)$h['transaksi_id'];
                $searchKey = mb_strtolower($h['penerima'] . ' ' . $h['tanggal']);
            ?>
                <tr data-row data-status="<?= $isPaid ? 'paid' : 'pending' ?>" data-search="<?= sanitize($searchKey) ?>">
                    <td class="ctr"><?= $no ?></td>
                    <td>
                        <strong><?= sanitize($h['penerima']) ?></strong>
                        <span class="no-print" style="margin-left:6px">
                            <?php if ($isPaid): ?>
                                <span class="bis-badge paid">Lunas</span>
                            <?php else: ?>
                                <span class="bis-badge pending">Belum dibayar</span>
                            <?php endif; ?>
                        </span>
                    </td>
                    <td class="ctr"><?= $mhs > 0 ? $mhs : '' ?></td>
                    <td class="num"><?= $sub1 > 0 ? formatCurrency($sub1) : '-' ?></td>
                    <td class="ctr"><?= $k2k > 0 ? $k2k : '' ?></td>
                    <td class="ctr"><?= $k2h > 0 ? $k2h : '' ?></td>
                    <td class="num"><?= $sub2 > 0 ? formatCurrency($sub2) : '-' ?></td>
                    <td class="ctr"><?= $k3k > 0 ? $k3k : '' ?></td>
                    <td class="ctr"><?= $k3h > 0 ? $k3h : '' ?></td>
                    <td class="num"><?= $sub3 > 0 ? formatCurrency($sub3) : '-' ?></td>
                    <td class="num"><strong><?= $formattedTotal ?></strong></td>
                    <td class="no-print">
                    <?php if ($isPaid): ?>
                        <small><?= sanitize($h['dibayar']) ?> · Transaksi #<?= (int)$h['transaksi_id'] ?></small>
                    <?php else: ?>
                        <div class="bis-row-actions">
                            <button type="button" class="btn btn-secondary btn-sm bis-edit-btn"
                                data-id="<?= (int)$h['id'] ?>"
                                data-penerima="<?= sanitize($h['penerima']) ?>"
                                data-mhs="<?= $mhs ?>"
                                data-t1="<?= $t1 ?>"
                                data-k2k="<?= $k2k ?>" data-k2h="<?= $k2h ?>" data-t2="<?= $t2 ?>"
                                data-k3k="<?= $k3k ?>" data-k3h="<?= $k3h ?>" data-t3="<?= $t3 ?>">Edit</button>
                            <form method="post" data-no-spa style="display:inline-flex;gap:5px">
                                <input type="hidden" name="csrf_token" value="<?= $token ?>">
                                <input type="hidden" name="view" value="bisyarah">
                                <input type="hidden" name="return_kegiatan" value="<?= sanitize($activeActivity['kegiatan']) ?>">
                                <input type="hidden" name="id" value="<?= (int)$h['id'] ?>">
                                <button class="btn btn-primary btn-sm" name="action" value="pay" onclick="return confirm('Tandai lunas bisyarah untuk <?= sanitize($h['penerima']) ?> sebesar <?= sanitize($formattedTotal) ?>?')">Tandai lunas</button>
                                <button class="btn btn-danger btn-sm" name="action" value="remove" onclick="return confirm('Hapus baris <?= sanitize($h['penerima']) ?>?')">Hapus</button>
                            </form>
                        </div>
                    <?php endif; ?>
                    </td>
                    <td class="print-only" style="display:none;height:36px"><?= $no ?>.</td>
                </tr>
            <?php $no++; endforeach; ?>
                <tr id="bis-list-empty" class="no-print" style="display:none"><td colspan="12" style="text-align:center;color:#64748b;padding:20px">Tidak ada penerima yang sesuai dengan filter.</td></tr>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="10" class="ctr">TOTAL</td>
                    <td class="num"><?= formatCurrency($grandTotal) ?></td>
                    <td class="no-print"></td>
                    <td class="print-only" style="display:none"></td>
                </tr>
            </tfoot>
        </table>
        </div>
        <div class="bis-print-sign">
            <div>Lamongan, <?= sanitize($tglCetak) ?></div>
            <div style="margin-top:4px;font-weight:700">Kepala LPPAI,</div>
            <div style="height:54px"></div>
            <div>___________________________</div>
        </div>
    </div>

    <!-- Modal Edit Baris -->
    <div class="bis-modal-backdrop" id="bis-edit-backdrop" aria-hidden="true">
        <div class="bis-modal" role="dialog" aria-modal="true" aria-labelledby="bis-edit-title">
            <div class="bis-modal-head">
                <h4 id="bis-edit-title">Edit Baris Bisyarah</h4>
                <button type="button" class="bis-close" id="bis-edit-close" aria-label="Tutup">&times;</button>
            </div>
            <form method="post" data-no-spa id="bis-edit-form">
                <input type="hidden" name="csrf_token" value="<?= $token ?>">
                <input type="hidden" name="view" value="bisyarah">
                <input type="hidden" name="action" value="update-row">
                <input type="hidden" name="return_kegiatan" value="<?= sanitize($activeActivity['kegiatan']) ?>">
                <input type="hidden" name="id" id="bis-edit-id">
                <div class="bis-step">
                    <div class="bis-grid">
                        <label style="grid-column:1/-1">Nama Dosen / Petugas
                            <input name="penerima" id="bis-edit-penerima" required maxlength="150">
                        </label>
                    </div>
                </div>
                <div class="bis-step">
                    <div class="bis-step-title"><?= sanitize($activeActivity['k1_nama']) ?></div>
                    <div class="bis-grid">
                        <label>Jumlah mhsw<input type="number" name="mahasiswa" id="bis-edit-mhs" min="0" required></label>
                        <label>Tarif / mhsw (Rp)<input type="number" name="tarif_mahasiswa" id="bis-edit-t1" min="0" required></label>
                    </div>
                </div>
                <div class="bis-step">
                    <div class="bis-step-title"><?= sanitize($activeActivity['k2_nama']) ?></div>
                    <div class="bis-grid">
                        <label>Kelas<input type="number" name="k2_kelas" id="bis-edit-k2k" min="0" required></label>
                        <label>Hari<input type="number" name="k2_hari" id="bis-edit-k2h" min="0" required></label>
                        <label>Tarif / hari (Rp)<input type="number" name="k2_tarif" id="bis-edit-t2" min="0" required></label>
                    </div>
                </div>
                <div class="bis-step">
                    <div class="bis-step-title"><?= sanitize($activeActivity['k3_nama']) ?></div>
                    <div class="bis-grid">
                        <label>Kelas<input type="number" name="k3_kelas" id="bis-edit-k3k" min="0" required></label>
                        <label>Hari<input type="number" name="k3_hari" id="bis-edit-k3h" min="0" required></label>
                        <label>Tarif / hari (Rp)<input type="number" name="k3_tarif" id="bis-edit-t3" min="0" required></label>
                    </div>
                </div>
                <div class="bis-actions">
                    <button type="button" class="btn btn-secondary" id="bis-edit-cancel">Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>
<?php else: ?>
    <!-- LEVEL 1: DAFTAR KEGIATAN BISYARAH -->
    <div class="bis-cards">
        <div class="bis-card pending">
            <div class="bis-card-label">Belum dibayar</div>
            <div class="bis-card-value"><?= formatCurrency($pending) ?></div>
            <div class="bis-card-meta"><?= $pendingCount ?> penerima menunggu pembayaran</div>
        </div>
        <div class="bis-card paid">
            <div class="bis-card-label">Sudah dibayar</div>
            <div class="bis-card-value"><?= formatCurrency($paid) ?></div>
            <div class="bis-card-meta"><?= $paidCount ?> penerima tercatat di pengeluaran</div>
        </div>
        <div class="bis-card total">
            <div class="bis-card-label">Total Bisyarah</div>
            <div class="bis-card-value"><?= formatCurrency($paid + $pending + $legacyTotal) ?></div>
            <div class="bis-card-meta"><?= count($activities) ?> daftar kegiatan<?= $legacyTotal > 0 ? ' + transaksi lama' : '' ?></div>
        </div>
    </div>

    <div class="bis-top-bar">
        <div>
            <h4>Daftar Kegiatan Bisyarah</h4>
            <p class="bis-hint">Pilih kegiatan untuk membuka tabel rincian 3 komponen per dosen dan cetak daftar tanda tangan.</p>
        </div>
        <button type="button" class="btn btn-success" id="bis-open-modal">+ Tambah Anggaran Bisyarah</button>
    </div>

    <?php if (!$activities): ?>
        <p>Belum ada daftar bisyarah. Klik <strong>+ Tambah Anggaran Bisyarah</strong> di atas untuk membuat kegiatan baru.</p>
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
                <th>Penerima</th>
                <th>Skema Komponen</th>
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
                    <small>Tanggal: <?= sanitize($act['tanggal']) ?></small>
                </td>
                <td><strong><?= count($act['rows']) ?></strong> penerima</td>
                <td>
                    <small style="margin-top:0">1. <?= sanitize($act['k1_nama']) ?> (<?= formatCurrency($act['k1_tarif']) ?>)</small>
                    <?php if ($act['k2_tarif'] > 0): ?><small>2. <?= sanitize($act['k2_nama']) ?> (<?= formatCurrency($act['k2_tarif']) ?>)</small><?php endif; ?>
                    <?php if ($act['k3_tarif'] > 0): ?><small>3. <?= sanitize($act['k3_nama']) ?> (<?= formatCurrency($act['k3_tarif']) ?>)</small><?php endif; ?>
                </td>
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
            <tr id="bis-list-empty" style="display:none"><td colspan="6" style="text-align:center;color:#64748b;padding:20px">Tidak ada kegiatan yang sesuai dengan filter.</td></tr>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
<?php endif; ?>

<!-- Modal Tambah Anggaran / Tambah Baris -->
<div class="bis-modal-backdrop" id="bis-modal-backdrop" aria-hidden="true">
    <div class="bis-modal" role="dialog" aria-modal="true" aria-labelledby="bis-modal-title">
        <div class="bis-modal-head">
            <h4 id="bis-modal-title">Tambah Anggaran Bisyarah</h4>
            <button type="button" class="bis-close" id="bis-close-modal" aria-label="Tutup">&times;</button>
        </div>

        <form method="post" data-no-spa id="bis-form">
            <input type="hidden" name="csrf_token" value="<?= $token ?>">
            <input type="hidden" name="view" value="bisyarah">
            <input type="hidden" name="action" id="bis-action" value="<?= $hasJenis ? 'release-scheme' : 'save' ?>">
            <input type="hidden" name="sumber" value="manual">
            <?php if ($activeActivity !== null): ?>
                <input type="hidden" name="return_kegiatan" value="<?= sanitize($activeActivity['kegiatan']) ?>">
            <?php endif; ?>

            <?php $dosenNames = $pdo->query("SELECT DISTINCT nama_lengkap FROM users WHERE role='dosen' AND TRIM(COALESCE(nama_lengkap,''))<>'' ORDER BY nama_lengkap")->fetchAll(PDO::FETCH_COLUMN); ?>

            <div class="bis-modal-tabs" id="bis-modal-tabs" role="group" aria-label="Kategori kegiatan bisyarah">
                <button type="button" id="bis-mtab-sistem" class="active">Dari Data Sistem</button>
                <button type="button" id="bis-mtab-nonkur">Kegiatan Non-Kurikulum</button>
            </div>

            <div id="bis-system-box">
            <div class="bis-step">
                <div class="bis-step-title">1. Sumber &amp; Identitas Kegiatan</div>
                <div class="bis-grid">
                    <label style="grid-column:1/-1" id="bis-source-wrap">Sumber Kegiatan (Database)
                        <select name="source_type" id="bis-source-type">
                            <?php foreach ($jenisList as $key => $g): ?>
                                <option value="<?= sanitize($key) ?>">
                                    <?= sanitize($g['label']) ?> · <?= (int)$g['jumlah_dosen'] ?> dosen/penguji · <?= (int)$g['jumlah_kelas'] ?> kelas · <?= (int)$g['jumlah_mahasiswa'] ?> mhsw
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label style="grid-column:1/-1">Judul / Nama Kegiatan
                        <input name="kegiatan" id="bis-kegiatan" required maxlength="180" value="<?= $activeActivity !== null ? sanitize($activeActivity['kegiatan']) : '' ?>" placeholder="Contoh: BISYAROH TUTORIAL MANDIRI LPPAI TAHUN 2026">
                    </label>
                    <label>Tanggal
                        <input type="date" name="tanggal" id="bis-tanggal" required value="<?= $activeActivity['tanggal'] ?? $today ?>">
                    </label>
                </div>
            </div>

            <div class="bis-step" id="bis-manual-row-box" style="display:none">
                <div class="bis-step-title">Data Penerima (Baris Manual)</div>
                <div class="bis-grid">
                    <label style="grid-column:1/-1">Nama Dosen / Petugas
                        <input name="penerima" id="bis-manual-penerima" maxlength="150" list="bis-names" placeholder="Contoh: ZAINUL UMAMI, S.Pd.I (Input Nilai)">
                        <datalist id="bis-names">
                            <?php foreach ($dosenNames as $dn): ?>
                                <option value="<?= sanitize($dn) ?>"></option>
                            <?php endforeach; ?>
                        </datalist>
                    </label>
                    <label>Jumlah mhsw (Komp. 1)<input type="number" name="mahasiswa" id="bis-m-mhs" min="0" value="<?= $activeActivity ? (int)$activeActivity['mahasiswa'] : 0 ?>"></label>
                    <label>Komp. 2 Kelas<input type="number" name="k2_kelas" id="bis-m-k2k" min="0" value="0"></label>
                    <label>Komp. 2 Hari<input type="number" name="k2_hari" id="bis-m-k2h" min="0" value="0"></label>
                    <label>Komp. 3 Kelas<input type="number" name="k3_kelas" id="bis-m-k3k" min="0" value="0"></label>
                    <label>Komp. 3 Hari<input type="number" name="k3_hari" id="bis-m-k3h" min="0" value="0"></label>
                </div>
            </div>

            <div class="bis-step">
                <div class="bis-step-title">2. Atur Nama &amp; Tarif 3 Komponen</div>
                <div class="bis-grid">
                    <label>Nama Komponen 1 (per mhsw)
                        <input name="k1_nama" id="bis-k1-nama" value="<?= $activeActivity ? sanitize($activeActivity['k1_nama']) : 'Koreksi Soal' ?>" maxlength="80" required>
                    </label>
                    <label>Tarif Komponen 1 (Rp)
                        <input type="number" name="k1_tarif" id="bis-k1-tarif" value="<?= $activeActivity ? (int)$activeActivity['k1_tarif'] : 2000 ?>" min="0" required>
                        <input type="hidden" name="tarif_mahasiswa" id="bis-k1-tarif-hidden" value="<?= $activeActivity ? (int)$activeActivity['k1_tarif'] : 2000 ?>">
                    </label>
                </div>
                <div class="bis-grid" style="margin-top:8px">
                    <label>Nama Komponen 2
                        <input name="k2_nama" id="bis-k2-nama" value="<?= $activeActivity ? sanitize($activeActivity['k2_nama']) : 'Konsumsi tes' ?>" maxlength="80" required>
                    </label>
                    <label>Tarif Komponen 2 (Rp)
                        <input type="number" name="k2_tarif" id="bis-k2-tarif" value="<?= $activeActivity ? (int)$activeActivity['k2_tarif'] : 25000 ?>" min="0" required>
                    </label>
                    <label id="bis-k2-def-wrap">Default Hari Komp. 2 (0 = ikut presensi)
                        <input type="number" name="k2_default_hari" id="bis-k2-def" value="3" min="0">
                    </label>
                </div>
                <div class="bis-grid" style="margin-top:8px">
                    <label>Nama Komponen 3
                        <input name="k3_nama" id="bis-k3-nama" value="<?= $activeActivity ? sanitize($activeActivity['k3_nama']) : 'Tutorial' ?>" maxlength="80" required>
                    </label>
                    <label>Tarif Komponen 3 (Rp)
                        <input type="number" name="k3_tarif" id="bis-k3-tarif" value="<?= $activeActivity ? (int)$activeActivity['k3_tarif'] : 50000 ?>" min="0" required>
                    </label>
                </div>
            </div>

            <div class="bis-step" id="bis-input-nilai-box">
                <div class="bis-grid" style="align-items:center">
                    <label style="display:flex;gap:8px;align-items:center;font-size:13px">
                        <input type="checkbox" name="include_input_nilai" value="1" checked style="width:auto">
                        Sertakan baris Petugas Input Nilai (total seluruh mahasiswa)
                    </label>
                    <label>Nama Petugas Input Nilai
                        <input name="input_nilai_nama" value="ZAINUL UMAMI, S.Pd.I (Input Nilai)" maxlength="150">
                    </label>
                </div>
            </div>
            </div>

            <div id="bis-nonkurikulum-box" style="display:none">
                <div class="bis-step">
                    <div class="bis-step-title">1. Detail Kegiatan Non-Kurikulum</div>
                    <div class="bis-grid">
                        <label style="grid-column:1/-1">Judul Kegiatan
                            <input name="kegiatan" id="bis-nk-kegiatan" maxlength="180" placeholder="Contoh: Bisyarah Rapat Koordinasi / Pembuatan Modul / Ceramah" disabled>
                        </label>
                        <label>Tanggal
                            <input type="date" name="tanggal" id="bis-nk-tanggal" value="<?= $today ?>" disabled>
                        </label>
                        <label>Nama Komponen Honor
                            <input name="komponen_nama" id="bis-nk-komp" value="Honor Kegiatan" maxlength="80" disabled>
                        </label>
                        <label>Jumlah (Pertemuan / Paket)
                            <input type="number" name="jumlah" id="bis-nk-jumlah" value="1" min="1" max="100000" disabled>
                        </label>
                        <label>Nominal per Satuan (Rp)
                            <input type="number" name="tarif" id="bis-nk-tarif" value="100000" min="1" step="5000" disabled>
                        </label>
                    </div>
                </div>
                <div class="bis-step">
                    <div class="bis-step-title">2. Pilih Penerima Sekaligus</div>
                    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:8px;align-items:center">
                        <input type="search" id="bis-nk-search" placeholder="Cari nama dosen..." style="flex:1;min-width:160px;padding:7px 10px;border:1px solid #cbd5e1;border-radius:7px" disabled>
                        <button type="button" class="btn btn-secondary btn-sm" id="bis-nk-all">Pilih Semua</button>
                        <button type="button" class="btn btn-secondary btn-sm" id="bis-nk-none">Hapus Pilihan</button>
                        <span class="bis-hint" id="bis-nk-count" style="margin:0">0 dipilih</span>
                    </div>
                    <div class="bis-chk-list" id="bis-nk-list">
                        <?php foreach ($dosenNames as $dn): ?>
                            <label class="bis-chk-item" data-nk-name="<?= sanitize(mb_strtolower($dn)) ?>">
                                <input type="checkbox" name="penerima_pilih[]" value="<?= sanitize($dn) ?>" disabled>
                                <span><?= sanitize($dn) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div class="bis-grid" style="margin-top:10px">
                        <label style="grid-column:1/-1">Penerima Tambahan (opsional, pisahkan dengan baris baru atau koma)
                            <textarea name="penerima_tambahan" id="bis-nk-extra" rows="2" placeholder="Contoh: Ustadz Ahmad (Penceramah Tamu)" style="box-sizing:border-box;width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:7px;font-size:13px" disabled></textarea>
                        </label>
                    </div>
                </div>
            </div>

            <div class="bis-actions">
                <button type="button" class="btn btn-secondary" id="bis-cancel-modal">Batal</button>
                <button type="submit" class="btn btn-primary" id="bis-submit-btn">Rilis Rencana Anggaran Bisyarah</button>
            </div>
        </form>
    </div>
</div>

<script>
(() => {
    const search = document.getElementById('bis-list-search');
    const pills = Array.from(document.querySelectorAll('.bis-pill[data-filter]'));
    const rows = Array.from(document.querySelectorAll('#bis-table tbody tr[data-row]'));
    const emptyRow = document.getElementById('bis-list-empty');
    const countEl = document.getElementById('bis-list-count');
    if (search && emptyRow) {
        let activeFilter = 'all';
        const applyFilter = () => {
            const q = search.value.trim().toLowerCase();
            let shown = 0;
            rows.forEach(row => {
                const ok = (activeFilter === 'all' || row.dataset.status === activeFilter) && (!q || row.dataset.search.includes(q));
                row.style.display = ok ? '' : 'none';
                if (ok) shown++;
            });
            emptyRow.style.display = shown === 0 ? '' : 'none';
            countEl.textContent = (q || activeFilter !== 'all') ? `Menampilkan ${shown} dari ${rows.length} baris` : '';
        };
        search.addEventListener('input', applyFilter);
        pills.forEach(pill => pill.addEventListener('click', () => {
            activeFilter = pill.dataset.filter;
            pills.forEach(p => p.classList.toggle('active', p === pill));
            applyFilter();
        }));
    }

    const backdrop = document.getElementById('bis-modal-backdrop');
    const openBtn = document.getElementById('bis-open-modal');
    const addRowBtn = document.getElementById('bis-open-add-row');
    const closeBtn = document.getElementById('bis-close-modal');
    const cancelBtn = document.getElementById('bis-cancel-modal');
    const sourceWrap = document.getElementById('bis-source-wrap');
    const sourceSel = document.getElementById('bis-source-type');
    const actionInput = document.getElementById('bis-action');
    const manualBox = document.getElementById('bis-manual-row-box');
    const inputNilaiBox = document.getElementById('bis-input-nilai-box');
    const k2DefWrap = document.getElementById('bis-k2-def-wrap');
    const mPenerima = document.getElementById('bis-manual-penerima');
    const kegInput = document.getElementById('bis-kegiatan');
    const k1Nama = document.getElementById('bis-k1-nama');
    const k1Tarif = document.getElementById('bis-k1-tarif');
    const k1Hidden = document.getElementById('bis-k1-tarif-hidden');
    const k2Nama = document.getElementById('bis-k2-nama');
    const k2Tarif = document.getElementById('bis-k2-tarif');
    const k2Def = document.getElementById('bis-k2-def');
    const k3Nama = document.getElementById('bis-k3-nama');
    const k3Tarif = document.getElementById('bis-k3-tarif');
    const submitBtn = document.getElementById('bis-submit-btn');

    let manualMode = false;
    let nonKurMode = false;
    const modalTabs = document.getElementById('bis-modal-tabs');
    const tabSistem = document.getElementById('bis-mtab-sistem');
    const tabNonKur = document.getElementById('bis-mtab-nonkur');
    const systemBox = document.getElementById('bis-system-box');
    const nonKurBox = document.getElementById('bis-nonkurikulum-box');
    const nkSearch = document.getElementById('bis-nk-search');
    const nkCount = document.getElementById('bis-nk-count');
    const nkItems = Array.from(document.querySelectorAll('#bis-nk-list .bis-chk-item'));
    const autoTitles = ['BISYAROH TUTORIAL LPPAI', 'BISYAROH TUTORIAL RPL LPPAI', 'BISYAROH PRETES LPPAI', 'BISYAROH PRETES RPL LPPAI'];

    function setBoxDisabled(box, disabled) {
        box.querySelectorAll('input, select, textarea').forEach(el => { el.disabled = disabled; });
    }

    function updateNkCount() {
        const checked = nkItems.filter(it => it.querySelector('input').checked).length;
        if (nkCount) nkCount.textContent = `${checked} dosen dipilih`;
    }

    function setCategoryTab(isNonKur) {
        nonKurMode = Boolean(isNonKur) && !manualMode;
        if (tabSistem) tabSistem.classList.toggle('active', !nonKurMode);
        if (tabNonKur) tabNonKur.classList.toggle('active', nonKurMode);
        systemBox.style.display = nonKurMode ? 'none' : 'block';
        nonKurBox.style.display = nonKurMode ? 'block' : 'none';
        setBoxDisabled(systemBox, nonKurMode);
        setBoxDisabled(nonKurBox, !nonKurMode);
        document.getElementById('bis-nk-kegiatan').required = nonKurMode;
        document.getElementById('bis-nk-tanggal').required = nonKurMode;
        document.getElementById('bis-nk-komp').required = nonKurMode;
        document.getElementById('bis-nk-jumlah').required = nonKurMode;
        document.getElementById('bis-nk-tarif').required = nonKurMode;
        if (nonKurMode) {
            actionInput.value = 'release-non-kurikulum';
            submitBtn.textContent = 'Rilis Anggaran Non-Kurikulum';
            updateNkCount();
        } else {
            applyPreset(sourceSel.value, !manualMode);
        }
    }

    function applyPreset(val, forceText) {
        const isManual = manualMode;
        actionInput.value = isManual ? 'save' : 'release-scheme';
        if (sourceWrap) sourceWrap.style.display = isManual ? 'none' : 'grid';
        manualBox.style.display = isManual ? 'block' : 'none';
        inputNilaiBox.style.display = isManual ? 'none' : 'block';
        k2DefWrap.style.display = (!isManual && (val === 'Tutorial' || val === 'Tutorial RPL')) ? 'grid' : 'none';
        mPenerima.required = isManual;
        submitBtn.textContent = isManual ? 'Simpan Baris' : 'Rilis Rencana Anggaran Bisyarah';

        if (!forceText || isManual) return;
        const canReplaceTitle = !kegInput.value || autoTitles.includes(kegInput.value);
        if (val === 'Tutorial') {
            if (canReplaceTitle) kegInput.value = 'BISYAROH TUTORIAL LPPAI';
            k1Nama.value = 'Koreksi Soal'; k1Tarif.value = 2000;
            k2Nama.value = 'Konsumsi tes'; k2Tarif.value = 25000; k2Def.value = 3;
            k3Nama.value = 'Tutorial'; k3Tarif.value = 50000;
        } else if (val === 'Tutorial RPL') {
            if (canReplaceTitle) kegInput.value = 'BISYAROH TUTORIAL RPL LPPAI';
            k1Nama.value = 'Koreksi Soal'; k1Tarif.value = 2000;
            k2Nama.value = 'Konsumsi tes'; k2Tarif.value = 25000; k2Def.value = 3;
            k3Nama.value = 'Tutorial'; k3Tarif.value = 50000;
        } else if (val === 'Pretes') {
            if (canReplaceTitle) kegInput.value = 'BISYAROH PRETES LPPAI';
            k1Nama.value = 'Pengawas Tes LPPAI'; k1Tarif.value = 3000;
            k2Nama.value = 'Penguji Tes LPPAI'; k2Tarif.value = 65000; k2Def.value = 0;
            k3Nama.value = 'Konsumsi Tes LPPAI'; k3Tarif.value = 25000;
        } else if (val === 'Pretes RPL') {
            if (canReplaceTitle) kegInput.value = 'BISYAROH PRETES RPL LPPAI';
            k1Nama.value = 'Pengawas Tes LPPAI'; k1Tarif.value = 2000;
            k2Nama.value = 'Penguji Tes LPPAI'; k2Tarif.value = 60000; k2Def.value = 0;
            k3Nama.value = 'Konsumsi Tes LPPAI'; k3Tarif.value = 25000;
        }
    }

    function openModal(forceManual) {
        manualMode = Boolean(forceManual);
        if (modalTabs) modalTabs.style.display = manualMode ? 'none' : 'inline-flex';
        backdrop.style.display = 'flex';
        backdrop.setAttribute('aria-hidden', 'false');
        setCategoryTab(false);
    }
    const closeModal = () => { backdrop.style.display = 'none'; backdrop.setAttribute('aria-hidden', 'true'); };

    if (tabSistem) tabSistem.addEventListener('click', () => setCategoryTab(false));
    if (tabNonKur) tabNonKur.addEventListener('click', () => setCategoryTab(true));
    if (nkSearch) nkSearch.addEventListener('input', () => {
        const q = nkSearch.value.trim().toLowerCase();
        nkItems.forEach(it => { it.style.display = !q || it.dataset.nkName.includes(q) ? 'flex' : 'none'; });
    });
    const nkAll = document.getElementById('bis-nk-all');
    const nkNone = document.getElementById('bis-nk-none');
    if (nkAll) nkAll.addEventListener('click', () => {
        nkItems.forEach(it => { if (it.style.display !== 'none') it.querySelector('input').checked = true; });
        updateNkCount();
    });
    if (nkNone) nkNone.addEventListener('click', () => {
        nkItems.forEach(it => { it.querySelector('input').checked = false; });
        updateNkCount();
    });
    nkItems.forEach(it => it.querySelector('input').addEventListener('change', updateNkCount));

    if (openBtn) openBtn.addEventListener('click', () => openModal(false));
    if (addRowBtn) addRowBtn.addEventListener('click', () => openModal(true));
    closeBtn.addEventListener('click', closeModal);
    cancelBtn.addEventListener('click', closeModal);
    backdrop.addEventListener('click', e => { if (e.target === backdrop) closeModal(); });
    sourceSel.addEventListener('change', () => applyPreset(sourceSel.value, true));
    k1Tarif.addEventListener('input', () => { k1Hidden.value = k1Tarif.value; });
    document.getElementById('bis-form').addEventListener('submit', () => { k1Hidden.value = k1Tarif.value; });

    const editBackdrop = document.getElementById('bis-edit-backdrop');
    if (editBackdrop) {
        const closeEdit = () => { editBackdrop.style.display = 'none'; editBackdrop.setAttribute('aria-hidden', 'true'); };
        document.getElementById('bis-edit-close').addEventListener('click', closeEdit);
        document.getElementById('bis-edit-cancel').addEventListener('click', closeEdit);
        editBackdrop.addEventListener('click', e => { if (e.target === editBackdrop) closeEdit(); });
        document.querySelectorAll('.bis-edit-btn').forEach(btn => btn.addEventListener('click', () => {
            document.getElementById('bis-edit-id').value = btn.dataset.id;
            document.getElementById('bis-edit-penerima').value = btn.dataset.penerima;
            document.getElementById('bis-edit-mhs').value = btn.dataset.mhs;
            document.getElementById('bis-edit-t1').value = btn.dataset.t1;
            document.getElementById('bis-edit-k2k').value = btn.dataset.k2k;
            document.getElementById('bis-edit-k2h').value = btn.dataset.k2h;
            document.getElementById('bis-edit-t2').value = btn.dataset.t2;
            document.getElementById('bis-edit-k3k').value = btn.dataset.k3k;
            document.getElementById('bis-edit-k3h').value = btn.dataset.k3h;
            document.getElementById('bis-edit-t3').value = btn.dataset.t3;
            editBackdrop.style.display = 'flex';
            editBackdrop.setAttribute('aria-hidden', 'false');
        }));
    }
})();
</script>

<?php if ($legacy): ?>
<details class="no-print" style="margin-top:16px">
    <summary>Pengeluaran Bisyarah dari menu Transaksi di luar rekap honor · <?= formatCurrency($legacyTotal) ?></summary>
    <?php foreach ($legacy as $t): ?>
        <p><?= sanitize($t['tanggal'].' · '.$t['nama'].' · '.($t['keterangan'] ?? '')) ?> · <?= formatCurrency($t['jumlah']) ?></p>
    <?php endforeach; ?>
</details>
<?php endif; ?>
