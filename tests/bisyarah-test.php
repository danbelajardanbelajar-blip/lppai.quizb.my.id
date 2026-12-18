<?php
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__ . '/../includes/bisyarah.php';

function checkHonor(bool $ok): void {
    if (!$ok) throw new RuntimeException('Gagal di baris ' . debug_backtrace()[0]['line']);
}
function rejectHonor(callable $fn): void {
    try { $fn(); } catch (InvalidArgumentException | PDOException $e) { return; }
    throw new RuntimeException('Seharusnya ditolak di baris ' . debug_backtrace()[0]['line']);
}
function sanitize($value) { return htmlspecialchars($value); }
function formatCurrency($amount) { return 'Rp ' . number_format($amount,0,',','.'); }
function csrfToken() { return 'test'; }

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("CREATE TABLE tutorial_classes(id,nama_kelas,dosen_pengampu);
    INSERT INTO tutorial_classes VALUES(1,'A','Ani');
    CREATE TABLE tutorial_attendance(tutorial_class_id,user_id,pertemuan_ke,tanggal,status_hadir);
    INSERT INTO tutorial_attendance VALUES (1,2,3,'2026-10-01','Hadir'),(1,2,3,'2026-10-01','hadir'),
    (1,3,3,'2026-10-01','izin'),(1,4,3,'2026-10-01','sakit'),(1,5,3,'2026-10-01','hadir');
    CREATE TABLE pretes_attendance_sessions(id,ruangan,penguji);
    INSERT INTO pretes_attendance_sessions VALUES(9,'B','Adi');
    CREATE TABLE pretes_attendance_records(session_id,registration_id,attended_at);
    INSERT INTO pretes_attendance_records VALUES(9,7,'2026-10-01 08:00:00');
    CREATE TABLE users(nama_lengkap,role);
    CREATE TABLE keuangan_bisyarah(id INTEGER PRIMARY KEY,penerima,kegiatan,tanggal,sumber,hadir,mahasiswa,
        tarif_hadir,tarif_mahasiswa,transaksi_id,UNIQUE(penerima,sumber,kegiatan,tanggal));
    CREATE TABLE keuangan_transaksi(id INTEGER PRIMARY KEY,tanggal,jenis,nama,kategori,keterangan,jumlah_item,nilai_per_item,jumlah INTEGER);");
$sessions = bisyarahSessions($pdo);
checkHonor($sessions['Tutorial-1-3']['mahasiswa'] === 2 && $sessions['Pretes-9-2026-10-01']['mahasiswa'] === 1);
checkHonor($sessions['Jenis-Tutorial']['hadir'] === 1 && $sessions['Jenis-Tutorial']['mahasiswa'] === 2);
checkHonor($sessions['Jenis-Pretes']['hadir'] === 1 && $sessions['Jenis-Pretes']['mahasiswa'] === 1);
$data = ['penerima'=>'Ani','sumber'=>'Tutorial-1-3','hadir'=>'1','tarif_hadir'=>'50000','tarif_mahasiswa'=>'3000'] + $sessions['Tutorial-1-3'];
checkHonor(bisyarahTotal($data) === 56000);
foreach (['hadir'=>0,'mahasiswa'=>3,'tarif_hadir'=>-5,'tanggal'=>'2026-02-30','tarif_mahasiswa'=>'0.5'] as $k=>$v) {
    rejectHonor(fn()=>bisyarahSave($pdo,[$k=>$v]+$data,$sessions));
}
bisyarahSave($pdo,$data,$sessions);
rejectHonor(fn()=>bisyarahSave($pdo,$data,$sessions));
bisyarahSave($pdo,['sumber'=>'manual','kegiatan'=>'Kegiatan <lain>','hadir'=>3]+$data,$sessions);
checkHonor(!$pdo->query('SELECT COUNT(*) FROM keuangan_transaksi')->fetchColumn());
bisyarahPay($pdo,1);
rejectHonor(fn()=>bisyarahPay($pdo,1));
$pdo->exec("CREATE TRIGGER gagal BEFORE UPDATE ON keuangan_bisyarah BEGIN SELECT RAISE(ABORT,'gagal'); END;");
rejectHonor(fn()=>bisyarahPay($pdo,2));
$transactions = $pdo->query('SELECT * FROM keuangan_transaksi')->fetchAll();
checkHonor(count($transactions)===1 && $transactions[0]['jumlah']===56000 && $transactions[0]['jenis']==='pengeluaran');
$linkedPayments = [1=>true];
$transactions[] = ['id'=>99,'nama'=>'Lama','tanggal'=>'2026-10-02','kategori'=>'Bisyarah','jenis'=>'pengeluaran','jumlah'=>12000];
ob_start();
include __DIR__ . '/../includes/bisyarah-view.php';
$html = ob_get_clean();
checkHonor(count($legacy)===1 && $paid===56000 && $pending===156000);
checkHonor(str_contains($html,'Rp 12.000') && str_contains($html,'Kegiatan &lt;lain&gt;') && str_contains($html,'Transaksi #1'));
echo "PASS Bisyarah: presensi, nominal, validasi, duplikat, pembayaran, rollback, tampilan dan transaksi lama.\n";
