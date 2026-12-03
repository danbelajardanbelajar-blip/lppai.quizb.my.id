<?php
declare(strict_types=1);

/**
 * Unit test tombol & auto-save catatan poin penilaian di dosen/detail-kelas.php.
 */

$file = __DIR__ . '/../dosen/detail-kelas.php';
$src = (string)file_get_contents($file);

$errors = [];
$check = static function (bool $cond, string $msg) use (&$errors): void {
    if (!$cond) {
        $errors[] = $msg;
    }
};

$check(str_contains($src, 'btn-nilai-catatan'), 'Tombol catatan (.btn-nilai-catatan) harus ada di modal nilai.');
$check(str_contains($src, 'toggleNilaiNote('), 'Fungsi toggleNilaiNote() harus ada di dosen/detail-kelas.php.');
$check(str_contains($src, 'name="notes['), 'Textarea catatan (notes[key]) harus ada di form nilai rinci.');
$check(str_contains($src, "\$detail['_notes'] = \$notes;"), 'Backend save_nilai_detail harus menyimpan _notes ke nilai_detail.');
$check(str_contains($src, "detail._notes"), 'JS openNilaiModal harus memuat detail._notes.');
$check(str_contains($src, 'nilai-note-preview'), 'Elemen pratinjau catatan (.nilai-note-preview) harus ada di baris penilaian.');
$check(str_contains($src, "'Catatan: ' +"), 'Pratinjau catatan harus diawali teks "Catatan: ".');
$check(str_contains($src, 'btn-nilai-note-clear') && str_contains($src, 'clearNilaiNote('), 'Tombol silang hapus catatan (.btn-nilai-note-clear) dan clearNilaiNote() harus ada.');
$check(str_contains($src, 'dosen-cell-notes') && str_contains($src, 'updateRowCategoryNotes('), 'Tabel nilai harus menampilkan catatan per kategori (.dosen-cell-notes) dan memperbaruinya via updateRowCategoryNotes().');

// Verifikasi calcMateriAvg mengabaikan _notes
$calcMatch = preg_match('/function calcMateriAvg\(array \$detail, array \$keys\): \?float \{.*?\n\}/s', $src, $m);
$check($calcMatch === 1, 'Fungsi calcMateriAvg harus ditemukan.');
if ($calcMatch === 1) {
    eval($m[0]);
    $avg = calcMateriAvg(['t1' => '80', 't2' => '100', '_notes' => ['t1' => 'Bagus']], ['t1', 't2']);
    $check($avg === 90.0, 'calcMateriAvg harus mengabaikan _notes dan menghitung rata-rata 90.0.');
}

if ($errors) {
    fwrite(STDERR, "FAILED:\n - " . implode("\n - ", $errors) . "\n");
    exit(1);
}

echo "OK: dosen-nilai-catatan-test\n";
