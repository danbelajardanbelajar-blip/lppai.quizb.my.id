<?php
declare(strict_types=1);

/**
 * Unit test perbaikan hasil audit UI/UX, aksesibilitas, dan keamanan pada rekap-nilai.php.
 */

$file = __DIR__ . '/../rekap-nilai.php';
$src = (string)file_get_contents($file);

$errors = [];
$check = static function (bool $cond, string $msg) use (&$errors): void {
    if (!$cond) {
        $errors[] = $msg;
    }
};

// 1. Validasi server & respons JSON semantik pada POST edit_nilai
$check(str_contains($src, 'http_response_code(403)'), 'POST edit_nilai harus mengembalikan 403 saat CSRF/otorisasi ditolak.');
$check(str_contains($src, 'http_response_code(400)'), 'POST edit_nilai harus mengembalikan 400 saat reg_id atau rentang nilai tidak valid.');
$check(!str_contains($src, "exit('success')"), 'POST edit_nilai tidak boleh lagi mengembalikan teks mentah success.');
$check(str_contains($src, '$num < 0 || $num > 100'), 'POST edit_nilai harus memvalidasi rentang nilai 0-100 di server.');

// 2. Aksesibilitas modal, filter label, & perbaikan posisi modal mobile
$check(str_contains($src, 'role="dialog" aria-modal="true" aria-labelledby="editModalTitle"'), '#editNilaiModal harus memiliki atribut dialog ARIA.');
$check(str_contains($src, 'for="filter_periode"') && str_contains($src, 'id="filter_periode"'), 'Label dan select periode harus terhubung via for/id.');
$check(str_contains($src, 'for="filter_class_name"') && str_contains($src, 'id="filter_class_name"'), 'Label dan select kelas harus terhubung via for/id.');
$check(str_contains($src, 'document.body.appendChild(modal)'), 'Modal harus dipindah ke document.body agar position:fixed tidak tergeser di mobile.');
$check(str_contains($src, "e.key === 'Escape'"), 'Modal harus mendukung penutupan via tombol Escape.');

// 3. Perbaikan DOM update tanpa reload, target sentuh mobile, & redaksi
$check(!str_contains($src, 'window.location.reload()'), 'Simpan nilai harus memperbarui DOM langsung tanpa window.location.reload().');
$check(str_contains($src, 'rn-table-scroll'), 'Tabel desktop harus dibungkus kontainer scroll khusus agar kontrol DataTables tidak ikut tergeser.');
$check(str_contains($src, 'Periode Terpilih (Arsip):'), 'Periode non-aktif harus memakai label Periode Terpilih (Arsip).');
$check(!str_contains($src, 'Bu Umami'), 'Teks bantuan WhatsApp tidak boleh meng-hardcode nama staf statis.');

if ($errors) {
    fwrite(STDERR, "FAILED:\n - " . implode("\n - ", $errors) . "\n");
    exit(1);
}

echo "OK: rekap-nilai-audit-fixes-test\n";
