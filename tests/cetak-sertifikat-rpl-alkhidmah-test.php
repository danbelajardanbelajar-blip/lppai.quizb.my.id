<?php
/**
 * Test Suite: Pengecualian Kewajiban Al Khidmah untuk Program RPL pada Cetak Sertifikat
 */

require_once __DIR__ . '/../includes/user-helper.php';

$errors = [];
function assertTrue(bool $condition, string $message, array &$errors): void {
    if (!$condition) {
        $errors[] = "FAIL: $message";
        echo " [FAIL] $message\n";
    } else {
        echo " [PASS] $message\n";
    }
}

echo "=== Test Suite: Pengecualian Al Khidmah untuk Program RPL ===\n";

$cetakCode = file_get_contents(__DIR__ . '/../admin/cetak-sertifikat.php');
assertTrue(
    $cetakCode !== false && str_contains($cetakCode, 'findMissingAlkhidmahStudent($pdo, $students)'),
    'admin/cetak-sertifikat.php memanggil findMissingAlkhidmahStudent($pdo, $students)',
    $errors
);

$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$pdo->exec("
    CREATE TABLE absensi_alkhidmah (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        nim VARCHAR(50) NOT NULL
    );
");

$pdo->exec("INSERT INTO absensi_alkhidmah (nim) VALUES ('2025002');");

$rplNoAttendance = [
    ['nama_lengkap' => 'Ahmad RPL', 'nim' => '2025001', 'jenis_program' => 'RPL'],
];
assertTrue(
    findMissingAlkhidmahStudent($pdo, $rplNoAttendance) === null,
    'Mahasiswa RPL dengan kehadiran Al Khidmah nol tetap lolos validasi cetak sertifikat',
    $errors
);

$rplVariant = [
    ['nama_lengkap' => 'Siti RPL Lowercase', 'nim' => '2025099', 'jenis_program' => 'rpl'],
];
assertTrue(
    findMissingAlkhidmahStudent($pdo, $rplVariant) === null,
    'Variasi penulisan jenis_program RPL (case-insensitive) tetap dikecualikan',
    $errors
);

$regulerWithAttendance = [
    ['nama_lengkap' => 'Budi Reguler', 'nim' => '2025002', 'jenis_program' => 'Reguler'],
];
assertTrue(
    findMissingAlkhidmahStudent($pdo, $regulerWithAttendance) === null,
    'Mahasiswa Reguler yang sudah hadir Al Khidmah lolos validasi',
    $errors
);

$regulerNoAttendance = [
    ['nama_lengkap' => 'Citra Reguler', 'nim' => '2025003', 'jenis_program' => 'Reguler'],
];
$missingReguler = findMissingAlkhidmahStudent($pdo, $regulerNoAttendance);
assertTrue(
    is_array($missingReguler) && ($missingReguler['nim'] ?? '') === '2025003',
    'Mahasiswa Reguler dengan kehadiran Al Khidmah nol tetap ditolak',
    $errors
);

$mixedPassing = [
    ['nama_lengkap' => 'Ahmad RPL', 'nim' => '2025001', 'jenis_program' => 'RPL'],
    ['nama_lengkap' => 'Budi Reguler', 'nim' => '2025002', 'jenis_program' => 'Reguler'],
];
assertTrue(
    findMissingAlkhidmahStudent($pdo, $mixedPassing) === null,
    'Cetak massal campuran (RPL tanpa Al Khidmah + Reguler sudah Al Khidmah) lolos validasi',
    $errors
);

$mixedFailing = [
    ['nama_lengkap' => 'Ahmad RPL', 'nim' => '2025001', 'jenis_program' => 'RPL'],
    ['nama_lengkap' => 'Citra Reguler', 'nim' => '2025003', 'jenis_program' => 'Reguler'],
];
$missingMixed = findMissingAlkhidmahStudent($pdo, $mixedFailing);
assertTrue(
    is_array($missingMixed) && ($missingMixed['nim'] ?? '') === '2025003',
    'Cetak massal campuran gagal hanya karena mahasiswa Reguler yang belum Al Khidmah',
    $errors
);

if (!empty($errors)) {
    echo "\nTotal gagal: " . count($errors) . "\n";
    exit(1);
}

echo "\nSemua pengujian lulus!\n";
exit(0);
