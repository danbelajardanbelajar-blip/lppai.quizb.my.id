<?php
/**
 * Test: mesin aturan menu (includes/menu-rules.php).
 * - Aturan bawaan sidebar mahasiswa setara dengan rumus lama sidebar untuk SEMUA kombinasi kondisi.
 * - Aturan kartu beranda mahasiswa setara dengan rumus lama pages/dashboard.php.
 * - Aturan tutor & admin, evaluator, katalog, dan fakta malas (lazy).
 */
require_once __DIR__ . '/../includes/menu-rules.php';
// Galat yang disengaja (item/kondisi tak dikenal) dicatat ke log sementara, bukan ke layar.
ini_set('error_log', sys_get_temp_dir() . '/menu-rules-test.log');

$failures = [];
$check = static function (bool $ok, string $message) use (&$failures): void {
    if (!$ok) $failures[] = $message;
};

/** Rumus lama includes/sidebar.php (sebelum mesin aturan), disalin apa adanya. */
function legacyMahasiswaSidebar(array $f): array {
    $hasTutorialReg = $f['tutorial_terdaftar'];
    $hasPretesReg = $f['pretes_terdaftar'];
    $hasActiveTutorialReg = $f['tutorial_aktif'];
    $isRplStudent = $f['program_rpl'];
    $isRplLulus = $isRplStudent && $f['rpl_lulus'];
    $isRplRegistered = $isRplStudent && $f['rpl_terdaftar'];
    $hidePretesMenus = (!$hasPretesReg) || $hasActiveTutorialReg || ($isRplStudent && ($isRplRegistered || $isRplLulus));
    $showDaftarPretesMenu = $f['daftar_pretes_dibuka'];
    $isMahasiswaPretesAktif = !$hidePretesMenus && $f['pretes_aktif'];
    $isLulusPretes = $f['lulus_pretes'];
    $showTutorialMenus = !$isRplStudent && !$isMahasiswaPretesAktif && ($hasTutorialReg || ($hasPretesReg && !$isLulusPretes));
    $showTutorialPendaftaranMenu = $showTutorialMenus && !$hasActiveTutorialReg && $f['pendaftaran_tutorial_dibuka'];
    $showTutorialCertificateMenu = $showTutorialMenus && $f['sertifikat_tutorial_tersedia'];
    if ($isLulusPretes) $showDaftarPretesMenu = false;
    $showPretesSertifikatMenu = $isLulusPretes && !$showTutorialMenus && !$hidePretesMenus && $f['sertifikat_pretes_tersedia'];
    $showAbsensiPretes = !$hidePretesMenus;
    $showAbsensiTutorial = $showTutorialMenus && $hasTutorialReg;
    $showAbsensiAlKhidmah = ($showTutorialMenus && $hasTutorialReg) || (!$isRplStudent && $isLulusPretes);
    $absensiGroup = ($showAbsensiPretes || $showAbsensiTutorial || $showAbsensiAlKhidmah) && !$isMahasiswaPretesAktif;
    return [
        'mhs.sidebar.dashboard' => true,
        'mhs.sidebar.pretes_daftar' => !$hidePretesMenus && $showDaftarPretesMenu,
        'mhs.sidebar.pretes_peserta' => !$hidePretesMenus,
        'mhs.sidebar.pretes_hasil' => !$hidePretesMenus,
        'mhs.sidebar.pretes_sertifikat' => !$hidePretesMenus && $showPretesSertifikatMenu,
        'mhs.sidebar.rpl_info' => $isRplStudent,
        'mhs.sidebar.rpl_daftar' => $isRplStudent && !$isRplLulus && !$isRplRegistered,
        'mhs.sidebar.tutorial_pendaftaran' => $showTutorialMenus && $showTutorialPendaftaranMenu,
        'mhs.sidebar.tutorial_info' => $showTutorialMenus,
        'mhs.sidebar.tutorial_rincian_nilai' => $showTutorialMenus,
        'mhs.sidebar.tutorial_kelulusan' => $showTutorialMenus,
        'mhs.sidebar.tutorial_sertifikat' => $showTutorialMenus && $showTutorialCertificateMenu,
        'mhs.sidebar.absensi_pretes' => $absensiGroup && $showAbsensiPretes,
        'mhs.sidebar.absensi_tutorial' => $absensiGroup && $showAbsensiTutorial,
        'mhs.sidebar.absensi_alkhidmah' => $absensiGroup && $showAbsensiAlKhidmah,
        '_hidePretesMenus' => $hidePretesMenus,
    ];
}

/** Rumus lama pages/dashboard.php. Kartu setelah header memakai $hidePretesMenus milik sidebar. */
function legacyMahasiswaCards(array $f, bool $sidebarHidePretes): array {
    $isRplUser = $f['program_rpl'];
    $hideDashboardAttendance = $f['pretes_terdaftar'];
    $dashboardHidePretes = $f['tutorial_aktif']; // nilai sebelum header (dipakai tryout & pengumuman)
    return [
        'mhs.card.tryout_wajib' => !$dashboardHidePretes && $f['beranda_tryout_dibuka'],
        'mhs.card.alkhidmah_jumat' => $f['jumat_pertama'] && !$f['beranda_jadwal_alkhidmah'], // Al Khidmah untuk semua mahasiswa
        'mhs.card.stat_pretes' => !$sidebarHidePretes,
        'mhs.card.stat_tutorial' => true,
        'mhs.card.jadwal_alkhidmah' => $f['beranda_jadwal_alkhidmah'],
        'mhs.card.cbt_tutorial_reguler' => $f['beranda_akun_mahasiswa'] && !$isRplUser && ($f['beranda_tutorial_reguler'] || $f['beranda_akun_penguji_sistem']),
        'mhs.card.jadwal_pretes' => !$sidebarHidePretes && $f['beranda_pendaftaran_pretes'] && !$f['beranda_pretes_selesai'] && !$f['beranda_cbt_terkumpul'],
        'mhs.card.hasil_cbt_pretes' => !$sidebarHidePretes && $f['beranda_pendaftaran_pretes'] && $f['beranda_cbt_terkumpul'],
        'mhs.card.pretes_selesai' => !$sidebarHidePretes && $f['beranda_pendaftaran_pretes'] && $f['beranda_pretes_selesai'] && !$f['beranda_cbt_terkumpul'],
        'mhs.card.tutorial_terdaftar' => $f['beranda_tutorial_reguler'],
        'mhs.card.pengumuman' => true,
    ];
}

function combos(array $keys): Generator {
    $n = count($keys);
    for ($mask = 0; $mask < (1 << $n); $mask++) {
        $facts = [];
        foreach ($keys as $i => $key) $facts[$key] = (bool)($mask & (1 << $i));
        yield $facts;
    }
}

// ── 1. Sidebar mahasiswa: semua kombinasi ───────────────────────────────────
$sidebarFacts = ['pretes_terdaftar', 'tutorial_terdaftar', 'tutorial_aktif', 'program_rpl', 'rpl_terdaftar', 'rpl_lulus',
    'daftar_pretes_dibuka', 'pretes_aktif', 'lulus_pretes', 'pendaftaran_tutorial_dibuka', 'sertifikat_tutorial_tersedia', 'sertifikat_pretes_tersedia'];
$sidebarCases = 0;
foreach (combos($sidebarFacts) as $facts) {
    if (!$facts['program_rpl'] && ($facts['rpl_terdaftar'] || $facts['rpl_lulus'])) continue; // fakta RPL hanya ada untuk mahasiswa RPL
    $sidebarCases++;
    $ctx = new MenuRuleContext('mahasiswa', $facts);
    foreach (legacyMahasiswaSidebar($facts) as $key => $expected) {
        if ($key[0] === '_') continue;
        // Tiga menu pendaftaran memakai aturan baru (bagian 1b), bukan rumus lama.
        if (in_array($key, ['mhs.sidebar.pretes_daftar', 'mhs.sidebar.rpl_daftar', 'mhs.sidebar.tutorial_pendaftaran'], true)) continue;
        // Menu tutorial/absensi memakai aturan baru (bagian 1c).
        if (in_array($key, ['mhs.sidebar.tutorial_rincian_nilai', 'mhs.sidebar.tutorial_kelulusan', 'mhs.sidebar.absensi_tutorial', 'mhs.sidebar.absensi_alkhidmah', 'mhs.sidebar.absensi_pretes'], true)) continue;
        if (menuRuleVisible($key, $ctx) !== $expected) {
            $check(false, "Sidebar {$key} berbeda dari rumus lama untuk " . json_encode($facts));
            break 2;
        }
    }
}
$check($sidebarCases === 2560, "Jumlah kombinasi sidebar tak terduga: {$sidebarCases}");

// ── 1b. Menu pendaftaran: aturan baru (bebas saat dibuka, tidak salah program, bebas bila lulus) ──
$registrationFacts = ['program_rpl', 'pendaftaran_tutorial_dibuka', 'pendaftaran_rpl_dibuka', 'daftar_pretes_dibuka', 'lulus_pretes', 'lulus_tutorial',
    'tutorial_aktif', 'tutorial_peserta_periode_ini', 'pretes_terdaftar_periode_aktif', 'rpl_terdaftar', 'rpl_lulus', 'pretes_terdaftar', 'pretes_aktif'];
$registrationCases = 0;
foreach (combos($registrationFacts) as $f) {
    if (!$f['program_rpl'] && ($f['rpl_terdaftar'] || $f['rpl_lulus'] || $f['pendaftaran_rpl_dibuka'])) continue; // fakta RPL hanya untuk mahasiswa RPL
    if ($f['program_rpl'] && ($f['lulus_tutorial'] || $f['tutorial_peserta_periode_ini'])) continue;           // tutorial reguler bukan untuk RPL
    if ($f['pretes_aktif'] && !$f['pretes_terdaftar']) continue;
    $registrationCases++;
    $ctx = new MenuRuleContext('mahasiswa', $f);
    $expected = [
        'mhs.sidebar.pretes_daftar' => $f['daftar_pretes_dibuka'] && !$f['lulus_pretes'] && !$f['pretes_terdaftar_periode_aktif'],
        'mhs.sidebar.rpl_daftar' => $f['program_rpl'] && $f['pendaftaran_rpl_dibuka'] && !$f['rpl_lulus'] && !$f['rpl_terdaftar'] && !$f['lulus_pretes'],
        'mhs.sidebar.tutorial_pendaftaran' => $f['pendaftaran_tutorial_dibuka'] && !$f['program_rpl'] && !$f['lulus_pretes'] && !$f['lulus_tutorial']
            && !$f['tutorial_aktif'] && !$f['tutorial_peserta_periode_ini'] && !($f['pretes_terdaftar'] && $f['pretes_aktif']),
    ];
    foreach ($expected as $key => $want) {
        if (menuRuleVisible($key, $ctx) !== $want) {
            $check(false, "Menu pendaftaran {$key} salah untuk " . json_encode($f));
            break 2;
        }
    }
}
$check($registrationCases > 1000, "Kombinasi menu pendaftaran: {$registrationCases}");
$newStudent = static fn(array $facts) => new MenuRuleContext('mahasiswa', $facts);
$open = ['daftar_pretes_dibuka' => true, 'pendaftaran_tutorial_dibuka' => true];
$check(menuRuleVisible('mhs.sidebar.pretes_daftar', $newStudent($open)) && menuRuleVisible('mhs.sidebar.tutorial_pendaftaran', $newStudent($open))
    && !menuRuleVisible('mhs.sidebar.rpl_daftar', $newStudent($open)), 'Mahasiswa baru melihat Daftar Pretes & Pendaftaran Tutorial saat dibuka, tanpa menu RPL');
$check(!menuRuleVisible('mhs.sidebar.pretes_daftar', $newStudent([])) && !menuRuleVisible('mhs.sidebar.tutorial_pendaftaran', $newStudent([])), 'Pendaftaran ditutup: kedua menu tidak tampil');
$check(!menuRuleVisible('mhs.sidebar.tutorial_pendaftaran', $newStudent($open + ['program_rpl' => true])), 'Mahasiswa RPL tidak ditawari Pendaftaran Tutorial Reguler');
$check(menuRuleVisible('mhs.sidebar.rpl_daftar', $newStudent(['program_rpl' => true, 'pendaftaran_rpl_dibuka' => true]))
    && !menuRuleVisible('mhs.sidebar.rpl_daftar', $newStudent(['program_rpl' => true, 'pendaftaran_rpl_dibuka' => true, 'lulus_pretes' => true])), 'RPL: Daftar Tutorial RPL hilang setelah lulus pretes');
$check(!menuRuleVisible('mhs.sidebar.tutorial_pendaftaran', $newStudent($open + ['lulus_pretes' => true])) && !menuRuleVisible('mhs.sidebar.tutorial_pendaftaran', $newStudent($open + ['lulus_tutorial' => true])), 'Lulus pretes atau tutorial: tidak bisa mendaftar tutorial');
$check(!menuRuleVisible('mhs.sidebar.pretes_daftar', $newStudent($open + ['pretes_terdaftar_periode_aktif' => true])), 'Sudah terdaftar di periode pretes yang dibuka: menu Daftar Pretes hilang');

// ── 1c. Menu tutorial & absensi: riwayat untuk yang punya catatan, absensi untuk peserta, Al Khidmah untuk semua ──
$tutorialFacts = ['program_rpl', 'pretes_terdaftar', 'pretes_aktif', 'lulus_pretes', 'tutorial_terdaftar', 'tutorial_aktif', 'tutorial_peserta_berlaku',
    'rpl_terdaftar', 'rpl_lulus', 'sertifikat_tutorial_tersedia'];
$tutorialCases = 0;
foreach (combos($tutorialFacts) as $f) {
    if (!$f['program_rpl'] && ($f['rpl_terdaftar'] || $f['rpl_lulus'])) continue;
    if ($f['program_rpl'] && $f['tutorial_peserta_berlaku']) continue;
    if ($f['pretes_aktif'] && !$f['pretes_terdaftar']) continue;
    if ($f['tutorial_peserta_berlaku'] && !$f['tutorial_terdaftar']) continue;
    $tutorialCases++;
    $ctx = new MenuRuleContext('mahasiswa', $f);
    $sedangPretes = $f['pretes_terdaftar'] && !$f['tutorial_aktif'] && !($f['program_rpl'] && ($f['rpl_terdaftar'] || $f['rpl_lulus'])) && $f['pretes_aktif'];
    $mulaiTutorial = !$f['program_rpl'] && !$sedangPretes && ($f['tutorial_terdaftar'] || ($f['pretes_terdaftar'] && !$f['lulus_pretes']));
    $expected = [
        'mhs.sidebar.tutorial_rincian_nilai' => $mulaiTutorial && $f['tutorial_terdaftar'],
        'mhs.sidebar.tutorial_kelulusan' => $mulaiTutorial && $f['tutorial_terdaftar'],
        'mhs.sidebar.absensi_tutorial' => $mulaiTutorial && $f['tutorial_terdaftar'] && $f['tutorial_peserta_berlaku'] && !$sedangPretes,
        'mhs.sidebar.absensi_alkhidmah' => true,
    ];
    foreach ($expected as $key => $want) {
        if (menuRuleVisible($key, $ctx) !== $want) {
            $check(false, "Menu {$key} salah untuk " . json_encode($f));
            break 2;
        }
    }
}
$check($tutorialCases > 200, "Kombinasi menu tutorial/absensi: {$tutorialCases}");
$alumni = new MenuRuleContext('mahasiswa', ['tutorial_terdaftar' => true]);
$check(menuRuleVisible('mhs.sidebar.tutorial_rincian_nilai', $alumni) && menuRuleVisible('mhs.sidebar.tutorial_kelulusan', $alumni)
    && !menuRuleVisible('mhs.sidebar.absensi_tutorial', $alumni) && menuRuleVisible('mhs.sidebar.absensi_alkhidmah', $alumni), 'Alumni: riwayat nilai & kelulusan tampil, absensi tutorial tidak, Al Khidmah tetap tampil');
$peserta = new MenuRuleContext('mahasiswa', ['tutorial_terdaftar' => true, 'tutorial_peserta_berlaku' => true]);
$check(menuRuleVisible('mhs.sidebar.absensi_tutorial', $peserta), 'Peserta periode sekarang melihat Absensi Tutorial');
$pretesBelumTutorial = new MenuRuleContext('mahasiswa', ['pretes_terdaftar' => true]);
$check(menuRuleVisible('mhs.sidebar.tutorial_info', $pretesBelumTutorial) && !menuRuleVisible('mhs.sidebar.tutorial_rincian_nilai', $pretesBelumTutorial)
    && !menuRuleVisible('mhs.sidebar.tutorial_kelulusan', $pretesBelumTutorial) && !menuRuleVisible('mhs.sidebar.absensi_tutorial', $pretesBelumTutorial), 'Peserta pretes yang belum mendaftar tutorial: hanya Info Tutorial');
foreach ([[], ['program_rpl' => true], ['pretes_terdaftar' => true, 'pretes_aktif' => true], ['lulus_pretes' => true, 'pretes_terdaftar' => true], ['tutorial_aktif' => true, 'tutorial_terdaftar' => true]] as $facts) {
    $check(menuRuleVisible('mhs.sidebar.absensi_alkhidmah', new MenuRuleContext('mahasiswa', $facts)), 'Absensi al Khidmah tampil untuk semua mahasiswa: ' . json_encode($facts));
}

// ── 1d. Absensi pretes (scan QR): hanya peserta periode pretes yang dibuka, belum lulus ──
foreach (combos(['pretes_terdaftar_periode_aktif', 'lulus_pretes', 'pretes_terdaftar', 'pretes_aktif', 'tutorial_aktif', 'program_rpl']) as $f) {
    $ctx = new MenuRuleContext('mahasiswa', $f);
    $want = $f['pretes_terdaftar_periode_aktif'] && !$f['lulus_pretes'];
    foreach (['mhs.sidebar.absensi_pretes', 'mhs.card.absensi'] as $key) {
        if (menuRuleVisible($key, $ctx) !== $want) { $check(false, "Absensi pretes {$key} salah untuk " . json_encode($f)); break 2; }
    }
}
$check(menuRuleVisible('mhs.sidebar.absensi_pretes', new MenuRuleContext('mahasiswa', ['pretes_terdaftar_periode_aktif' => true, 'tutorial_aktif' => true, 'tutorial_terdaftar' => true])),
    'Absensi Pretes tampil saat pretes berjalan, juga bagi peserta tutorial yang ikut pretes');
$check(!menuRuleVisible('mhs.sidebar.absensi_pretes', new MenuRuleContext('mahasiswa', ['pretes_terdaftar' => true])), 'Periode pretes sudah selesai: Absensi Pretes tidak lagi tampil');
$check(!menuRuleVisible('mhs.sidebar.absensi_pretes', new MenuRuleContext('mahasiswa', ['pretes_aktif' => true])), 'Pretes dibuka tapi belum mendaftar: tidak ada yang diabsen');

// ── 2. Kartu beranda mahasiswa: semua kombinasi yang relevan ────────────────
$cardFacts = ['pretes_terdaftar', 'tutorial_aktif', 'program_rpl', 'rpl_terdaftar', 'jumat_pertama', 'beranda_tryout_dibuka',
    'beranda_jadwal_alkhidmah', 'beranda_tutorial_reguler', 'beranda_akun_penguji_sistem', 'beranda_pendaftaran_pretes',
    'beranda_pretes_selesai', 'beranda_cbt_terkumpul', 'beranda_akun_mahasiswa'];
foreach (combos($cardFacts) as $facts) {
    if (!$facts['program_rpl'] && $facts['rpl_terdaftar']) continue;
    $full = $facts + array_fill_keys($sidebarFacts, false);
    $ctx = new MenuRuleContext('mahasiswa', $full);
    $sidebarHide = legacyMahasiswaSidebar($full)['_hidePretesMenus'];
    foreach (legacyMahasiswaCards($full, $sidebarHide) as $key => $expected) {
        if (menuRuleVisible($key, $ctx) !== $expected) {
            $check(false, "Kartu {$key} berbeda dari rumus lama untuk " . json_encode($facts));
            break 2;
        }
    }
}

// ── 3. Tutor (dosen) & admin ────────────────────────────────────────────────
foreach ([[false, false], [true, false], [false, true], [true, true]] as [$penguji, $tutorRpl]) {
    $ctx = new MenuRuleContext('dosen', ['penguji_pretes_terjadwal' => $penguji, 'tutor_rpl' => $tutorRpl]);
    $check(menuRuleVisible('dosen.sidebar.pretes', $ctx) === $penguji, 'Menu pretes dosen mengikuti jadwal penguji');
    $check(menuRuleVisible('dosen.sidebar.pretes_rekap', $ctx) === $penguji, 'Rekap pretes dosen mengikuti jadwal penguji');
    $check(menuRuleVisible('dosen.card.info_pretes', $ctx) === $penguji, 'Kartu pretes dosen mengikuti jadwal penguji');
    $check(menuRuleVisible('dosen.sidebar.tutorial_rpl', $ctx) === $tutorRpl, 'Menu Tutorial RPL dosen mengikuti status tutor RPL');
    foreach (['dosen.sidebar.dashboard', 'dosen.sidebar.kelas', 'dosen.sidebar.diktat', 'dosen.sidebar.rekap_nilai', 'dosen.card.statistik', 'dosen.card.diktat', 'dosen.card.kelas_terbaru'] as $key) {
        $check(menuRuleVisible($key, $ctx), "{$key} selalu tampil");
    }
}
$admin = new MenuRuleContext('admin', ['periode_pretes_aktif' => true, 'periode_tutorial_aktif' => false]);
foreach (menuRuleItems() as $key => $item) {
    if ($item['role'] === 'admin' && $item['area'] === 'sidebar') $check(menuRuleVisible($key, $admin), "{$key} tampil untuk admin");
}
foreach (['admin.card.statistik', 'admin.card.aksi_cepat', 'admin.card.pendaftaran_terbaru'] as $key) $check(menuRuleVisible($key, $admin), "{$key} selalu tampil");
$check(menuRuleVisible('admin.card.chip_pretes', $admin) && !menuRuleVisible('admin.card.chip_tutorial', $admin), 'Penanda periode admin mengikuti periode aktif');
$check(count(array_filter(menuRuleItems(), fn($i) => $i['role'] === 'admin' && $i['area'] === 'sidebar')) === 48, 'Katalog memuat 48 menu sidebar admin (termasuk Manajemen Menu)');

// ── 4. Batas role, katalog, evaluator ───────────────────────────────────────
$check(!menuRuleVisible('mhs.sidebar.dashboard', $admin), 'Item mahasiswa tidak tampil di konteks admin');
$check(!menuRuleVisible('admin.sidebar.users', new MenuRuleContext('mahasiswa', [])), 'Item admin tidak tampil di konteks mahasiswa');
$conditions = menuRuleConditions();
$referenced = [];
$collect = function ($rule) use (&$collect, &$referenced) {
    if (is_string($rule)) { $referenced[] = $rule; return; }
    foreach (['all', 'any', 'none'] as $part) foreach ($rule[$part] ?? [] as $sub) $collect($sub);
};
foreach (menuRuleItems() as $key => $item) {
    $collect($item['rule']);
    $check(in_array($item['role'], MENU_RULE_ROLES, true) && in_array($item['area'], ['sidebar', 'card'], true), "Item {$key} punya role/area sah");
    $check(str_starts_with($key, ['admin' => 'admin.', 'dosen' => 'dosen.', 'mahasiswa' => 'mhs.'][$item['role']]), "Awalan kunci {$key} sesuai role");
}
foreach ($conditions as $key => $condition) if (isset($condition['rule'])) $collect($condition['rule']);
foreach (array_unique($referenced) as $name) $check(isset($conditions[$name]), "Kondisi {$name} terdaftar di katalog");
$ctx = new MenuRuleContext('mahasiswa', ['program_rpl' => true]);
$check(menuRuleEvaluate([], $ctx) === true, 'Aturan kosong berarti selalu tampil');
$check(menuRuleEvaluate(['any' => ['lulus_pretes', 'program_rpl']], $ctx) === true, 'any: salah satu cukup');
$check(menuRuleEvaluate(['all' => ['program_rpl'], 'none' => ['program_rpl']], $ctx) === false, 'none membatalkan all');
$check(menuRuleEvaluate(['all' => [['none' => ['lulus_pretes']]]], $ctx) === true, 'Aturan bersarang');
$check(@menuRuleVisible('mhs.tidak_ada', $ctx) === true, 'Item tak dikenal tetap tampil (aman)');

// ── 5. Fakta malas, galat, dan fakta halaman ────────────────────────────────
$calls = 0;
$lazy = new MenuRuleContext('mahasiswa', [
    'pretes_terdaftar' => false,
    'pretes_aktif' => function () use (&$calls) { $calls++; return true; },
    'tutorial_aktif' => function () { throw new RuntimeException('db putus'); },
]);
$check(menuRuleVisible('mhs.sidebar.pretes_peserta', $lazy) === false && $calls === 0, 'Fakta yang tidak perlu tidak dihitung');
$check(@$lazy->fact('tutorial_aktif') === false, 'Fakta yang gagal dihitung dianggap salah');
$lazy->fact('sedang_pretes'); $lazy->fact('sedang_pretes');
$check($calls === 0, 'sedang_pretes tidak menghitung pretes_aktif saat tahap pretes tidak berlaku');
$withPage = (new MenuRuleContext('mahasiswa', ['pretes_terdaftar' => true]))->with(['beranda_pendaftaran_pretes' => true]);
$check(menuRuleVisible('mhs.card.jadwal_pretes', $withPage), 'Fakta halaman ikut dievaluasi lewat with()');
$base = new MenuRuleContext('mahasiswa', ['pretes_terdaftar' => true]);
$base->fact('menu_pretes_tampil');
$changed = $base->with(['pretes_terdaftar' => false]);
$check($base->fact('menu_pretes_tampil') === true && $changed->fact('menu_pretes_tampil') === false, 'with() menghitung ulang kondisi turunan tanpa mengubah konteks asal');

// ── 6. Konteks dari data nyata (SQLite) & konteks bersama ──────────────────
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$noDb = menuRuleContext(null, ['id' => 5, 'role' => 'mahasiswa', 'jenis_program' => 'Reguler']);
$check($noDb->role === 'mahasiswa' && menuRuleVisible('mhs.sidebar.dashboard', $noDb) && !menuRuleVisible('mhs.sidebar.pretes_peserta', $noDb)
    && !menuRuleVisible('mhs.sidebar.tutorial_info', $noDb), 'Tanpa database hanya menu Dashboard yang tampil (sama dengan perilaku lama)');
$rpl = menuRuleContext(null, ['id' => 6, 'role' => 'mahasiswa', 'jenis_program' => ' rpl ']);
$check(menuRuleVisible('mhs.sidebar.rpl_info', $rpl) && !menuRuleVisible('mhs.sidebar.rpl_daftar', $rpl), 'Program RPL dikenali tanpa memandang huruf/spasi; Daftar RPL butuh periode dibuka');
$dosen = menuRuleContext(null, ['id' => 7, 'role' => 'dosen']);
$check($dosen->role === 'dosen' && !menuRuleVisible('dosen.sidebar.pretes', $dosen), 'Tutor tanpa database tidak melihat menu pretes');
$check(menuRuleContextFor(null, ['id' => 5, 'role' => 'mahasiswa'], $noDb) === $noDb, 'Sidebar memakai konteks yang disiapkan halaman untuk pengguna sama');
$check(menuRuleContextFor(null, ['id' => 9, 'role' => 'mahasiswa'], $noDb) !== $noDb, 'Konteks pengguna lain tidak dipakai ulang');
$check(menuRuleContextFor(null, ['id' => 5, 'role' => 'dosen'], $noDb)->role === 'dosen', 'Konteks role lain tidak dipakai ulang');

if ($failures) {
    echo "FAIL:\n - " . implode("\n - ", array_slice(array_unique($failures), 0, 20)) . "\n";
    exit(1);
}
echo "PASS: mesin aturan menu ({$sidebarCases} kombinasi sidebar mahasiswa & seluruh kombinasi kartu beranda setara rumus lama; tutor, admin, katalog, fakta malas, konteks bersama).\n";
