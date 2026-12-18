<?php
/**
 * Test: Manajemen Menu (fase 4–5).
 * - Aturan tersimpan (tabel menu_rules): simpan, validasi, kunci, reset, aturan rusak.
 * - Sidebar asli memakai aturan tersimpan: item/grup tersembunyi, badge dihitung, label grup.
 * - Halaman admin/manajemen-menu.php lewat proses PHP terpisah: role, CSRF, simpan, tolak, pratinjau, escape.
 */
require_once __DIR__ . '/../includes/menu-rules.php';
require_once __DIR__ . '/../includes/menu-layout.php';
ini_set('error_log', sys_get_temp_dir() . '/menu-manajemen-test.log');

$failures = [];
$check = static function (bool $ok, string $message) use (&$failures): void {
    if (!$ok) $failures[] = $message;
};

$dir = str_replace('\\', '/', sys_get_temp_dir()) . '/menu-manajemen-' . bin2hex(random_bytes(5));
mkdir($dir . '/admin', 0700, true);
mkdir($dir . '/includes', 0700, true);
$dbFile = $dir . '/fixture.sqlite';
$pdo = new PDO('sqlite:' . $dbFile, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec("CREATE TABLE users (id INTEGER PRIMARY KEY, username TEXT, nim TEXT, nama_lengkap TEXT, role TEXT, jenis_program TEXT);
INSERT INTO users VALUES (1, 'admin', NULL, 'Admin LPPAI', 'admin', NULL), (7, 'tutor7', '0711', 'Tutor <Tujuh>', 'dosen', NULL);");

try {
    // ── 1. Aturan tersimpan ────────────────────────────────────────────────────
    $check(menuRuleOverrides($pdo) === [], 'Tanpa tabel menu_rules: tidak ada aturan tersimpan (tanpa galat)');
    $check(menuRuleOverrides(null) === [], 'Tanpa database: tidak ada aturan tersimpan');
    $check(menuRuleSave($pdo, 'mhs.sidebar.pretes_hasil', 'sembunyi', [], 1) === [], 'Simpan "selalu sembunyi"');
    $check(menuRuleSave($pdo, 'mhs.sidebar.tutorial_info', 'bersyarat', ['all' => ['tutorial_aktif', 'tutorial_aktif'], 'none' => ['pretes_aktif'], 'any' => []], 1) === [], 'Simpan aturan bersyarat');
    $check(menuRuleSave($pdo, 'dosen.sidebar.kelas', 'tampil', [], 1) === [], 'Simpan "selalu tampil"');
    $stored = menuRuleOverrides($pdo);
    $check(($stored['mhs.sidebar.tutorial_info']['rule'] ?? null) === ['all' => ['tutorial_aktif'], 'none' => ['pretes_aktif']], 'Aturan bersyarat dirapikan (unik, bagian kosong dibuang)');
    $check(($stored['mhs.sidebar.pretes_hasil']['updated_by'] ?? null) === 1, 'Penyimpan aturan tercatat');

    $mhs = new MenuRuleContext('mahasiswa', ['pretes_terdaftar' => true, 'tutorial_aktif' => true], 0, $stored);
    $check(!menuRuleVisible('mhs.sidebar.pretes_hasil', $mhs), 'Item "selalu sembunyi" tidak tampil');
    $check(menuRuleVisible('mhs.sidebar.tutorial_info', $mhs), 'Aturan bersyarat dipakai menggantikan bawaan');
    $check(!menuRuleVisible('mhs.sidebar.tutorial_info', new MenuRuleContext('mahasiswa', ['tutorial_aktif' => true, 'pretes_aktif' => true], 0, $stored)), 'Bagian "kecuali" aturan tersimpan berlaku');
    $check(menuRuleVisible('mhs.sidebar.pretes_peserta', new MenuRuleContext('mahasiswa', ['pretes_terdaftar' => true], 0, $stored)), 'Item tanpa aturan tersimpan tetap memakai bawaan');
    $check(!menuRuleVisible('mhs.sidebar.pretes_hasil', $mhs->with(['beranda_cbt_terkumpul' => true])), 'Aturan tersimpan ikut terbawa with()');

    foreach ([
        ['mhs.sidebar.tutorial_info', 'bersyarat', ['all' => ['penguji_pretes_terjadwal']], 'kondisi role lain'],
        ['mhs.sidebar.tutorial_info', 'bersyarat', ['all' => ['tidak_ada']], 'kondisi tak dikenal'],
        ['mhs.sidebar.tutorial_info', 'bersyarat', [], 'aturan bersyarat kosong'],
        ['mhs.sidebar.tutorial_info', 'hapus', [], 'mode tak dikenal'],
        ['mhs.tidak_ada', 'tampil', [], 'item tak dikenal'],
        ['admin.sidebar.manajemen_menu', 'sembunyi', [], 'item terkunci'],
        ['admin.sidebar.dashboard', 'sembunyi', [], 'dashboard admin terkunci'],
    ] as [$key, $mode, $rule, $label]) {
        $check(menuRuleSave($pdo, $key, $mode, $rule, 1) !== [], "Ditolak: {$label}");
    }
    $check(menuRuleOverrides($pdo) === $stored, 'Penolakan tidak mengubah aturan tersimpan');
    $check(menuRuleValidate('mahasiswa', ['all' => [['none' => ['pretes_aktif']]]]) !== [], 'Aturan bersarang dari luar ditolak');

    // Aturan rusak di database (mis. kondisi dihapus dari kode) tidak menyembunyikan menu diam-diam.
    $pdo->exec("INSERT INTO menu_rules (item_key, mode, rule_json) VALUES ('mhs.sidebar.rpl_info', 'bersyarat', '{\"all\":[\"kondisi_lama\"]}'), ('mhs.sidebar.dashboard', 'aneh', NULL), ('admin.sidebar.manajemen_menu', 'sembunyi', NULL)");
    $broken = menuRuleOverrides($pdo);
    $rpl = new MenuRuleContext('mahasiswa', ['program_rpl' => true], 0, $broken);
    $check(menuRuleVisible('mhs.sidebar.rpl_info', $rpl) && menuRuleEffective('mhs.sidebar.rpl_info', $broken)['invalid'], 'Aturan tersimpan rusak → bawaan dan ditandai tidak sah');
    $check(menuRuleVisible('mhs.sidebar.dashboard', $rpl), 'Mode tersimpan tak dikenal → bawaan');
    $check(menuRuleVisible('admin.sidebar.manajemen_menu', new MenuRuleContext('admin', [], 0, $broken)), 'Baris tersimpan untuk item terkunci diabaikan');
    $pdo->exec("DELETE FROM menu_rules WHERE item_key IN ('mhs.sidebar.rpl_info', 'mhs.sidebar.dashboard', 'admin.sidebar.manajemen_menu')");

    $check(menuRuleSave($pdo, 'dosen.sidebar.kelas', 'bawaan', [], 1) === [] && !isset(menuRuleOverrides($pdo)['dosen.sidebar.kelas']), 'Kembalikan ke bawaan menghapus aturan tersimpan');
    $check(menuRuleDescribe('menu_pretes_tampil') === menuRuleConditions()['menu_pretes_tampil']['label'], 'Uraian kondisi tunggal');
    $check(menuRuleDescribe([]) === 'Selalu tampil', 'Uraian aturan kosong');
    $check(str_contains(menuRuleDescribe(['all' => ['tutorial_aktif'], 'none' => ['pretes_aktif']]), 'kecuali'), 'Uraian memuat bagian "kecuali"');
    $check(count(array_filter(menuRuleItems(), fn($i) => $i['role'] === 'admin' && $i['area'] === 'sidebar')) === 49, 'Katalog memuat 49 menu sidebar admin (termasuk Manajemen Menu)');

    // ── 2. Sidebar asli dengan aturan tersimpan ────────────────────────────────
    if (!defined('BASE_URL')) define('BASE_URL', '');
    if (!defined('APP_NAME')) define('APP_NAME', 'LPPAI');
    $GLOBALS['menuTestPdo'] = $pdo;
    function getDBConnection() { return $GLOBALS['menuTestPdo']; }
    $renderSidebar = static function (array $user, string $page = '/admin/dashboard.php'): string {
        $_SERVER['PHP_SELF'] = $page;
        $GLOBALS['currentPage'] = basename($page); // menuActive()/isNavGroupActive() membaca global
        $currentUser = $user;
        ob_start();
        include __DIR__ . '/../includes/sidebar.php';
        return ob_get_clean();
    };
    $badges = static function (string $html): array {
        preg_match_all('~data-group="(admin-[\w-]+)">\s*<button.*?<span class="nav-badge">(\d+)</span>~s', $html, $m);
        return array_combine($m[1], array_map('intval', $m[2]));
    };
    $adminUser = ['id' => 1, 'role' => 'admin', 'nama_lengkap' => 'Admin'];
    $html = $renderSidebar($adminUser);
    $check($badges($html) === ['admin-pretes' => 8, 'admin-pretes-rpl' => 8, 'admin-tutorial' => 5, 'admin-tutorial-rpl' => 8, 'admin-sertifikat' => 2,
        'admin-keuangan' => 4, 'admin-pengguna' => 4, 'admin-administrasi' => 2, 'admin-sistem' => 4], 'Badge bawaan sama dengan angka lama (+Manajemen Menu di Sistem): ' . json_encode($badges($html)));
    $check(str_contains($html, 'href="/admin/manajemen-menu.php"'), 'Sidebar admin memuat tautan Manajemen Menu');
    $check(str_contains($renderSidebar($adminUser, '/admin/manajemen-menu.php'), 'class="nav-group open" data-group="admin-sistem"'), 'Grup Sistem terbuka di halaman Manajemen Menu');

    foreach (['keuangan_rencana', 'keuangan_transaksi', 'keuangan_bisyarah', 'keuangan_laporan', 'users', 'tutorial_pendaftaran_kolektif', 'tutorial_data_pendaftar', 'tutorial_pengaturan_generate', 'tutorial_hasil_plotting'] as $key) {
        menuRuleSave($pdo, 'admin.sidebar.' . $key, 'sembunyi', [], 1);
    }
    $html = $renderSidebar($adminUser);
    $counts = $badges($html);
    $check(!isset($counts['admin-keuangan']) && !str_contains($html, 'admin/keuangan.php'), 'Grup yang semua isinya disembunyikan ikut hilang');
    $check(($counts['admin-pengguna'] ?? 0) === 3 && !str_contains($html, 'href="/admin/users.php"'), 'Item tersembunyi hilang dan badge berkurang');
    $check(($counts['admin-tutorial'] ?? 0) === 4 && !str_contains($html, 'Data Peserta Tutorial'), 'Submenu kosong disembunyikan dan dihitung satu entri');
    $check(str_contains($html, 'href="/admin/dashboard.php"') && str_contains($html, 'href="/admin/manajemen-menu.php"'), 'Item terkunci tetap tampil');

    $tutorHtml = $renderSidebar(['id' => 7, 'role' => 'dosen', 'nama_lengkap' => 'Tutor'], '/dosen/dashboard.php');
    $check(str_contains($tutorHtml, 'href="/dosen/kelas.php"') && str_contains($tutorHtml, '<div class="menu-label">Akademik</div>'), 'Menu tutor bawaan tampil');
    foreach (['dosen.sidebar.dashboard', 'dosen.sidebar.kelas', 'dosen.sidebar.diktat', 'dosen.sidebar.rekap_nilai'] as $key) menuRuleSave($pdo, $key, 'sembunyi', [], 1);
    $tutorHtml = $renderSidebar(['id' => 7, 'role' => 'dosen', 'nama_lengkap' => 'Tutor'], '/dosen/dashboard.php');
    $check(!str_contains($tutorHtml, 'menu-label">Dashboard') && !str_contains($tutorHtml, 'menu-label">Akademik') && !str_contains($tutorHtml, 'href="/dosen/kelas.php"'),
        'Label grup tutor hilang bila semua isinya disembunyikan');
    $pdo->exec('DELETE FROM menu_rules');

    // ── 3. Halaman admin lewat proses terpisah ────────────────────────────────
    copy(__DIR__ . '/../admin/manajemen-menu.php', $dir . '/admin/manajemen-menu.php');
    file_put_contents($dir . '/includes/menu-rules.php', '<?php require_once ' . var_export(realpath(__DIR__ . '/../includes/menu-rules.php'), true) . ';');
    file_put_contents($dir . '/includes/menu-layout.php', '<?php require_once ' . var_export(realpath(__DIR__ . '/../includes/menu-layout.php'), true) . ';');
    file_put_contents($dir . '/includes/menu-layout-editor-view.php', '<?php include ' . var_export(realpath(__DIR__ . '/../includes/menu-layout-editor-view.php'), true) . ';');
    file_put_contents($dir . '/includes/menu-rule-editor-view.php', '<?php include ' . var_export(realpath(__DIR__ . '/../includes/menu-rule-editor-view.php'), true) . ';');
    file_put_contents($dir . '/includes/header.php', '<!doctype html><html lang="id"><body><main>');
    file_put_contents($dir . '/includes/footer.php', '</main></body></html>');
    file_put_contents($dir . '/includes/auth.php', <<<'PHP'
<?php
define('BASE_URL', '');
function requireAdmin() { if (($GLOBALS['request']['role'] ?? 'admin') !== 'admin') { http_response_code(403); exit; } }
function getDBConnection() { static $pdo; return $pdo ??= new PDO('sqlite:' . __DIR__ . '/../fixture.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]); }
function getCurrentUser() { return ['id' => 1, 'username' => 'admin', 'nama_lengkap' => 'Admin LPPAI', 'role' => 'admin']; }
function verifyCsrf($token) { return $token === 'valid'; }
function csrfToken() { return 'valid'; }
function sanitize($input) { return htmlspecialchars(trim((string)$input), ENT_QUOTES, 'UTF-8'); }
function recordClickLog(array $data) { file_put_contents(__DIR__ . '/../click-log.jsonl', json_encode($data) . "\n", FILE_APPEND); return true; }
PHP
    );
    file_put_contents($dir . '/request.php', <<<'PHP'
<?php
$request = json_decode($argv[1], true); $GLOBALS['request'] = $request;
$_GET = $request['get'] ?? []; $_POST = $request['post'] ?? []; $_SERVER['REQUEST_METHOD'] = $request['method'] ?? 'GET';
ini_set('error_log', __DIR__ . '/php-error.log');
http_response_code(200); ob_start();
register_shutdown_function(function () {
    $location = '';
    foreach (headers_list() as $header) if (stripos($header, 'Location:') === 0) $location = trim(substr($header, 9));
    echo json_encode(['status' => http_response_code(), 'location' => $location, 'html' => ob_get_clean()]);
});
include __DIR__ . '/admin/manajemen-menu.php';
PHP
    );
    // Proses anak memakai ekstensi yang sama walau PHP dijalankan tanpa php.ini.
    $phpArgs = [PHP_BINARY, '-d', 'display_errors=stderr'];
    if (php_ini_loaded_file() === false) {
        $phpArgs[] = '-d'; $phpArgs[] = 'extension_dir=' . ini_get('extension_dir');
        foreach (['pdo_sqlite', 'mbstring'] as $extension) {
            if (extension_loaded($extension)) { $phpArgs[] = '-d'; $phpArgs[] = 'extension=' . $extension; }
        }
    }
    $request = static function (array $payload) use ($dir, $phpArgs): array {
        $process = proc_open(array_merge($phpArgs, [$dir . '/request.php', json_encode($payload)]), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]); proc_close($process);
        if ($err !== '') throw new RuntimeException('Galat halaman: ' . $err);
        return json_decode($out, true, 512, JSON_THROW_ON_ERROR);
    };
    $rows = static fn() => $pdo->query('SELECT item_key, mode, rule_json FROM menu_rules ORDER BY item_key')->fetchAll();

    $res = $request([]);
    $check($res['status'] === 200 && str_contains($res['html'], 'Manajemen Menu') && str_contains($res['html'], 'Peserta &amp; Jadwal Pretes')
        && str_contains($res['html'], 'aria-current="page">Mahasiswa'), 'Halaman tampil dengan tab Mahasiswa sebagai bawaan');
    $res = $request(['get' => ['role' => 'dosen']]);
    $check(str_contains($res['html'], 'Penilaian &amp; Absensi Pretes') && !str_contains($res['html'], 'Peserta &amp; Jadwal Pretes'), 'Tab Tutor hanya memuat item tutor');
    $res = $request(['get' => ['role' => 'admin']]);
    $check(str_contains($res['html'], 'data-item="admin.sidebar.manajemen_menu"') && !str_contains($res['html'], 'edit=admin.sidebar.manajemen_menu'), 'Item terkunci tidak punya tombol Ubah');
    $res = $request(['get' => ['role' => 'mahasiswa']]);
    $check(str_contains($res['html'], 'class="modal-backdrop mm-modal" id="ubah-aturan"') && str_contains($res['html'], 'data-mm-edit>Ubah</a>')
        && !str_contains($res['html'], 'name="item_key"'), 'Daftar memuat modal tertutup dan tombol Ubah pemicu modal');
    $res = $request(['get' => ['role' => 'mahasiswa', 'edit' => 'mhs.card.stat_pretes']]);
    $check(str_contains($res['html'], 'class="modal-backdrop mm-modal show" id="ubah-aturan"') && str_contains($res['html'], 'id="ubah-aturan-isi"')
        && str_contains($res['html'], 'value="mhs.card.stat_pretes"') && str_contains($res['html'], 'data-mm-close'), 'Pengaturan item tampil di dalam modal terbuka');
    $check($request(['role' => 'mahasiswa'])['status'] === 403, 'Non-admin ditolak');

    $res = $request(['method' => 'POST', 'post' => ['action' => 'save', 'item_key' => 'mhs.sidebar.pretes_hasil', 'mode' => 'sembunyi']]);
    $check($res['status'] === 403 && $rows() === [], 'POST tanpa CSRF ditolak tanpa perubahan');

    $res = $request(['method' => 'POST', 'post' => ['csrf_token' => 'valid', 'action' => 'save', 'item_key' => 'mhs.sidebar.pretes_hasil', 'mode' => 'sembunyi']]);
    $check($res['status'] === 302 && $rows() === [['item_key' => 'mhs.sidebar.pretes_hasil', 'mode' => 'sembunyi', 'rule_json' => null]], 'Simpan "selalu sembunyi" lalu dialihkan');
    $log = @file_get_contents($dir . '/click-log.jsonl') ?: '';
    $check(str_contains($log, 'menu_rule') && str_contains($log, 'mhs.sidebar.pretes_hasil'), 'Perubahan aturan dicatat ke log aktivitas');

    $res = $request(['method' => 'POST', 'post' => ['csrf_token' => 'valid', 'action' => 'save', 'item_key' => 'mhs.card.stat_pretes', 'mode' => 'bersyarat',
        'cond' => ['pretes_aktif' => 'all', 'tutorial_aktif' => 'none', 'lulus_pretes' => '', 'program_rpl' => 'any', 'rpl_lulus' => 'any']]]);
    $saved = json_decode((string)($pdo->query("SELECT rule_json FROM menu_rules WHERE item_key = 'mhs.card.stat_pretes'")->fetchColumn()), true);
    $check($res['status'] === 302 && $saved === ['all' => ['pretes_aktif'], 'any' => ['program_rpl', 'rpl_lulus'], 'none' => ['tutorial_aktif']], 'Simpan aturan bersyarat dari formulir');

    $before = $rows();
    $res = $request(['method' => 'POST', 'post' => ['csrf_token' => 'valid', 'action' => 'save', 'item_key' => 'mhs.card.stat_pretes', 'mode' => 'bersyarat', 'cond' => ['penguji_pretes_terjadwal' => 'all']]]);
    $check($res['status'] === 422 && str_contains($res['html'], 'Kondisi tidak dikenal untuk role ini') && str_contains($res['html'], 'mm-modal show" id="ubah-aturan"')
        && substr_count($res['html'], 'Kondisi tidak dikenal untuk role ini') === 1 && $rows() === $before, 'Kondisi role lain ditolak (422) dan formulir tampil lagi di modal');
    $res = $request(['method' => 'POST', 'post' => ['csrf_token' => 'valid', 'action' => 'save', 'item_key' => 'admin.sidebar.manajemen_menu', 'mode' => 'sembunyi']]);
    $check($res['status'] === 422 && $rows() === $before, 'Item terkunci tidak dapat disembunyikan lewat formulir');
    $res = $request(['method' => 'POST', 'post' => ['csrf_token' => 'valid', 'action' => 'hapus_semua', 'item_key' => 'mhs.card.stat_pretes']]);
    $check($res['status'] === 422 && $rows() === $before, 'Aksi tak dikenal ditolak');

    $res = $request(['get' => ['role' => 'mahasiswa', 'edit' => 'mhs.card.stat_pretes']]);
    $check(preg_match('~name="cond\[pretes_aktif\]".*?<option value="all" selected>~s', $res['html']) === 1
        && preg_match('~name="mode" value="bersyarat" checked~', $res['html']) === 1, 'Formulir ubah terisi aturan tersimpan');
    $res = $request(['get' => ['role' => 'mahasiswa', 'edit' => 'mhs.sidebar.tutorial_kelulusan']]);
    $check(preg_match('~name="cond\[menu_tutorial_tampil\]".*?<option value="all" selected>~s', $res['html']) === 1 && preg_match('~name="mode" value="bawaan" checked~', $res['html']) === 1,
        'Formulir item bawaan dimulai dari aturan bawaan');
    $check(str_contains($request(['get' => ['role' => 'mahasiswa']])['html'], 'data-item="mhs.sidebar.pretes_hasil"'), 'Daftar item memuat item tersimpan');

    $res = $request(['get' => ['role' => 'mahasiswa', 'preview' => '1', 'f' => ['pretes_terdaftar', 'pretes_aktif', 'menu_pretes_tampil', 'tidak_ada']]]);
    preg_match('~id="hasil-pratinjau".*$~s', $res['html'], $m);
    $previewHtml = $m[0] ?? '';
    $check(str_contains($previewHtml, 'data-item="mhs.sidebar.pretes_peserta"') && !str_contains($previewHtml, 'data-item="mhs.sidebar.tutorial_info"')
        && !str_contains($previewHtml, 'data-item="mhs.sidebar.pretes_hasil"') && str_contains($previewHtml, 'dengan 2 kondisi terpenuhi'),
        'Pratinjau simulasi mengikuti kondisi dan aturan tersimpan (kondisi turunan/tak dikenal diabaikan)');
    $res = $request(['get' => ['role' => 'mahasiswa', 'preview' => '1', 'as' => '0711']]);
    $check(str_contains($res['html'], 'Sebagai Tutor &lt;Tujuh&gt; (Tutor)') && str_contains($res['html'], 'data-item="dosen.sidebar.kelas"'), 'Pratinjau sebagai pengguna memakai role pengguna dan escape nama');
    $res = $request(['get' => ['preview' => '1', 'as' => '"><script>x</script>']]);
    $check(str_contains($res['html'], 'tidak ditemukan') && !str_contains($res['html'], '<script>x</script>'), 'Pencarian pengguna tidak dikenal aman dan di-escape');

    $res = $request(['method' => 'POST', 'post' => ['csrf_token' => 'valid', 'action' => 'reset', 'item_key' => 'mhs.sidebar.pretes_hasil', 'mode' => 'sembunyi']]);
    $check($res['status'] === 302 && !in_array('mhs.sidebar.pretes_hasil', array_column($rows(), 'item_key'), true), 'Kembalikan ke bawaan menghapus aturan');
    // Peringatan/galat PHP tampil di stderr dan menggagalkan request (display_errors=stderr).
    $res = $request(['get' => ['role' => 'mahasiswa', 'status' => 'saved', 'item' => 'mhs.card.stat_pretes']]);
    $check(str_contains($res['html'], 'Aturan disimpan.') && str_contains($res['html'], '(Pretes Terdaftar &amp; Status Pretes)'), 'Pesan sukses setelah pengalihan');

    // ── Audit UI: kondisi hanya untuk mode bersyarat, kondisi beranda bukan untuk sidebar, umpan balik ──
    $check(menuRuleSave($pdo, 'mhs.sidebar.absensi_alkhidmah', 'bersyarat', ['all' => ['beranda_jadwal_alkhidmah']], 1) !== []
        && menuRuleSave($pdo, 'mhs.sidebar.absensi_alkhidmah', 'bersyarat', ['all' => ['menu_pretes_tampil'], 'none' => ['beranda_tryout_dibuka']], 1) !== []
        && !isset(menuRuleOverrides($pdo)['mhs.sidebar.absensi_alkhidmah']), 'Menu sidebar menolak kondisi khusus beranda');
    $check(menuRuleSave($pdo, 'mhs.card.jadwal_alkhidmah', 'bersyarat', ['all' => ['beranda_jadwal_alkhidmah']], 1) === [], 'Kartu beranda tetap boleh memakai kondisi beranda');
    menuRuleSave($pdo, 'mhs.card.jadwal_alkhidmah', 'bawaan', [], 1);
    $stale = ['mhs.sidebar.absensi_alkhidmah' => ['mode' => 'bersyarat', 'rule' => ['all' => ['beranda_jadwal_alkhidmah']], 'updated_by' => 1, 'updated_at' => null]];
    $check(menuRuleEffective('mhs.sidebar.absensi_alkhidmah', $stale)['invalid'] === true, 'Aturan sidebar lama yang memakai kondisi beranda dianggap tidak sah (memakai bawaan)');
    $check(menuRuleConditionIsPageOnly('beranda_tryout_dibuka') && !menuRuleConditionIsPageOnly('menu_tutorial_tampil') && !menuRuleConditionIsPageOnly('pretes_aktif'), 'Deteksi kondisi khusus beranda');

    $res = $request(['get' => ['role' => 'mahasiswa', 'edit' => 'mhs.sidebar.tutorial_info']]);
    $check(preg_match('~<div class="mm-cond-section" data-mm-conditions hidden>~', $res['html']) === 1 && !str_contains($res['html'], 'name="cond[beranda_')
        && str_contains($res['html'], 'name="cond[pretes_aktif]"') && str_contains($res['html'], 'tidak tersedia untuk menu sidebar'), 'Modal sidebar: tabel kondisi tersembunyi untuk mode bawaan, tanpa kondisi beranda');
    $res = $request(['get' => ['role' => 'mahasiswa', 'edit' => 'mhs.card.stat_pretes']]);
    $check(preg_match('~<div class="mm-cond-section" data-mm-conditions>~', $res['html']) === 1 && str_contains($res['html'], 'name="cond[beranda_tryout_dibuka]"'), 'Modal kartu bersyarat: tabel kondisi tampil, termasuk kondisi beranda');
    $res = $request(['get' => ['role' => 'admin', 'edit' => 'admin.sidebar.users']]);
    $check(preg_match('~value="bersyarat"\s*disabled~', $res['html']) === 1 && !str_contains($res['html'], 'class="mm-cond-section"') && str_contains($res['html'], 'Belum ada kondisi yang dapat dipakai'), 'Menu tanpa kondisi: pilihan bersyarat dinonaktifkan dengan penjelasan');
    $check(str_contains($res['html'], 'class="mm-actions"'), 'Tombol aksi modal tersedia');

    // Audit lanjutan: isi modal parsial, tabel kartu di HP, redaksi.
    $res = $request(['get' => ['role' => 'mahasiswa', 'edit' => 'mhs.card.stat_pretes', 'partial' => '1']]);
    $check($res['status'] === 200 && str_starts_with(ltrim($res['html']), '<div class="mm-modal-head">') && !str_contains($res['html'], '<html') && !str_contains($res['html'], 'mm-table')
        && str_contains($res['html'], 'value="mhs.card.stat_pretes"') && strlen($res['html']) < 40000, 'Modal parsial hanya berisi formulir ubah');
    $res = $request(['get' => ['role' => 'mahasiswa', 'partial' => '1']]);
    $check(str_contains($res['html'], '<html') && str_contains($res['html'], 'mm-table'), 'Parsial tanpa item yang diubah tetap menampilkan halaman penuh');
    $res = $request(['get' => ['role' => 'mahasiswa', 'edit' => 'mhs.sidebar.tutorial_info']]);
    $check(str_contains($res['html'], 'Kolom <strong>Jenis</strong>') && str_contains($res['html'], 'data-label="Aturan berlaku"') && str_contains($res['html'], 'class="mm-cell-action"')
        && str_contains($res['html'], 'Mengikuti bawaan') && str_contains($res['html'], 'href="#pratinjau" class="mm-preview-link"') && str_contains($res['html'], 'id="preview-as-help"'),
        'Penjelasan jenis kondisi, label sel tabel, tautan pratinjau, catatan NIM');
    $res = $request(['get' => ['role' => 'admin']]);
    $check(preg_match('~data-item="admin\.sidebar\.manajemen_menu">.*?Dikunci: selalu tampil.*?<td class="mm-cell-action"></td>~s', $res['html']) === 1, 'Item terkunci diberi keterangan dan sel aksi kosong');

    $res = $request(['method' => 'POST', 'post' => ['csrf_token' => 'valid', 'action' => 'save', 'item_key' => 'mhs.sidebar.absensi_alkhidmah', 'mode' => 'bersyarat', 'cond' => ['beranda_jadwal_alkhidmah' => 'all']]]);
    $check($res['status'] === 422 && str_contains($res['html'], 'hanya dihitung di halaman beranda') && str_contains($res['html'], 'class="alert alert-danger keep-alert" role="alert" id="ubah-aturan-galat"')
        && preg_match('~<div class="mm-cond-section" data-mm-conditions>~', $res['html']) === 1, 'Galat kondisi beranda tampil tetap di modal, tabel kondisi tetap terbuka');
    $rowsBefore = $rows();
    $res = $request(['method' => 'POST', 'post' => ['csrf_token' => 'valid', 'action' => 'save', 'item_key' => 'mhs.sidebar.tutorial_info', 'mode' => 'bawaan', 'cond' => ['pretes_aktif' => 'none']]]);
    $check($res['status'] === 302 && $rows() === $rowsBefore, 'Mode bawaan tanpa aturan tersimpan: tidak ada yang berubah');
    $res = $request(['get' => ['role' => 'mahasiswa', 'status' => 'unchanged', 'item' => 'mhs.sidebar.tutorial_info']]);
    $check(str_contains($res['html'], 'class="alert alert-info keep-alert" role="status">Tidak ada perubahan: item ini sudah mengikuti aturan bawaan.')
        && preg_match('~id="mm-item-mhs\.sidebar\.tutorial_info" class="mm-row-saved".*?Tidak ada perubahan~s', $res['html']) === 1, 'Pesan "tidak ada perubahan" dan baris ditandai');
    $res = $request(['get' => ['role' => 'mahasiswa', 'status' => 'saved', 'item' => 'mhs.card.stat_pretes']]);
    $check(str_contains($res['html'], 'class="alert alert-success keep-alert"') && preg_match('~id="mm-item-mhs\.card\.stat_pretes" class="mm-row-custom mm-row-saved".*?✓ Baru disimpan~s', $res['html']) === 1
        && substr_count($res['html'], 'mm-row-saved"') === 1, 'Baris yang baru disimpan disorot dan diberi tanda');

    // ── 4. Susunan (urutan & grup) ───────────────────────────────────────────
    $layoutRows = static fn() => $pdo->query("SELECT role, layout_json FROM menu_layouts ORDER BY role")->fetchAll();
    $res = $request(['get' => ['role' => 'admin', 'view' => 'urutan']]);
    $check($res['status'] === 200 && str_contains($res['html'], 'id="mm-tree"') && str_contains($res['html'], 'data-key="admin-utama" data-locked')
        && str_contains($res['html'], 'data-key="admin.submenu.tutorial_peserta"') && str_contains($res['html'], 'Susunan bawaan')
        && str_contains($res['html'], 'aria-current="page">↕️ Urutan'), 'Tab Urutan menampilkan pohon susunan bawaan dengan wadah terkunci');
    $check(!str_contains($res['html'], 'id="ubah-aturan"'), 'Tab Urutan tidak memuat tabel aturan');

    $layout = menuLayoutCompact(menuLayoutDefault('admin'));
    $moveUsers = static function (array $layout): array {
        foreach ($layout as &$container) $container['children'] = array_values(array_filter($container['children'], static fn($child) => $child !== 'admin.sidebar.users'));
        unset($container);
        $sistem = array_search('admin-sistem', array_column($layout, 'key'), true);
        array_unshift($layout[$sistem]['children'], 'admin.sidebar.users');
        $item = array_splice($layout, $sistem, 1);
        array_splice($layout, 1, 0, $item); // Sistem tepat setelah Menu Utama
        return $layout;
    };
    $newLayout = $moveUsers($layout);
    $res = $request(['method' => 'POST', 'post' => ['action' => 'save_layout', 'role' => 'admin', 'layout' => json_encode($newLayout)]]);
    $check($res['status'] === 403 && !$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE name = 'menu_layouts'")->fetchColumn(), 'Simpan susunan tanpa CSRF ditolak, tabel belum dibuat');
    $res = $request(['method' => 'POST', 'post' => ['csrf_token' => 'valid', 'action' => 'save_layout', 'role' => 'admin', 'layout' => json_encode($newLayout)]]);
    $check($res['status'] === 302 && count($layoutRows()) === 1 && json_decode($layoutRows()[0]['layout_json'], true) === $newLayout, 'Susunan admin disimpan apa adanya');
    $log = @file_get_contents($dir . '/click-log.jsonl') ?: '';
    $check(str_contains($log, 'menu_layout') && str_contains($log, 'Susunan menu Admin'), 'Perubahan susunan dicatat ke log aktivitas');

    $adminLayout = menuLayoutFor($pdo, 'admin');
    $check(array_column($adminLayout, 'key')[1] === 'admin-sistem' && $adminLayout[1]['children'][0] === 'admin.sidebar.users' && $adminLayout[1]['label'] === 'Sistem & Pengumuman', 'Susunan berlaku memakai urutan tersimpan dan label dari kode');
    $html = menuLayoutRender($adminLayout, static fn() => true, 'users.php');
    $check(strpos($html, 'data-group="admin-sistem"') < strpos($html, 'data-group="admin-pretes"')
        && preg_match('~class="nav-group open" data-group="admin-sistem">.*?<span class="nav-badge">5</span>.*?href="/admin/users.php" class="page-nav active"~s', $html) === 1
        && preg_match('~data-group="admin-pengguna">.*?<span class="nav-badge">3</span>~s', $html) === 1 && substr_count($html, '/admin/users.php') === 1,
        'Sidebar mengikuti susunan: grup pindah urutan, menu pindah grup, badge & grup terbuka menyesuaikan');
    $res = $request(['get' => ['role' => 'admin', 'view' => 'urutan']]);
    $check(str_contains($res['html'], 'Susunan tersimpan') && str_contains($res['html'], 'asal: Pengguna &amp; Fasilitas') && str_contains($res['html'], 'Kembalikan ke Susunan Bawaan'), 'Tab Urutan menandai susunan tersimpan dan letak asal menu');

    $before = $layoutRows();
    $invalid = [
        'menu hilang' => array_map(static fn($c) => $c['key'] === 'admin-keuangan' ? ['key' => $c['key'], 'children' => []] : $c, $newLayout),
        'wadah terkunci dipindah' => array_merge(array_slice($newLayout, 1, 1), array_slice($newLayout, 0, 1), array_slice($newLayout, 2)),
        'menu role lain' => array_map(static fn($c) => $c['key'] === 'admin-keuangan' ? ['key' => $c['key'], 'children' => array_merge($c['children'], ['mhs.sidebar.dashboard'])] : $c, $newLayout),
        'submenu bersarang' => array_map(static fn($c) => $c['key'] === 'admin-tutorial' ? ['key' => $c['key'], 'children' => array_map(static fn($x) => is_array($x) ? ['key' => $x['key'], 'children' => [['key' => 'admin.submenu.tutorial_peserta', 'children' => []]]] : $x, $c['children'])] : $c, $newLayout),
    ];
    foreach ($invalid as $label => $bad) {
        $res = $request(['method' => 'POST', 'post' => ['csrf_token' => 'valid', 'action' => 'save_layout', 'role' => 'admin', 'layout' => json_encode($bad)]]);
        $check($res['status'] === 422 && $layoutRows() === $before && str_contains($res['html'], 'alert-danger') && str_contains($res['html'], 'id="mm-tree"'), "Susunan tidak sah ditolak (422): $label");
    }
    $res = $request(['method' => 'POST', 'post' => ['csrf_token' => 'valid', 'action' => 'save_layout', 'role' => 'admin', 'layout' => '{rusak']]);
    $check($res['status'] === 422 && $layoutRows() === $before, 'JSON susunan rusak ditolak');
    $res = $request(['method' => 'POST', 'post' => ['csrf_token' => 'valid', 'action' => 'save_layout', 'role' => 'tamu', 'layout' => json_encode($newLayout)]]);
    $check($res['status'] === 422 && $layoutRows() === $before, 'Role tidak dikenal ditolak');

    // Tutor: menu pretes dipindah ke bawah dashboard (label Dashboard), Akademik tetap ada.
    $dosen = menuLayoutCompact(menuLayoutDefault('dosen'));
    $dosen[0]['children'][] = 'dosen.sidebar.pretes';
    $dosen[1]['children'] = array_values(array_diff($dosen[1]['children'], ['dosen.sidebar.pretes']));
    $res = $request(['method' => 'POST', 'post' => ['csrf_token' => 'valid', 'action' => 'save_layout', 'role' => 'dosen', 'layout' => json_encode($dosen)]]);
    $html = menuLayoutRender(menuLayoutFor($pdo, 'dosen'), static fn() => true, 'kelas.php');
    $check($res['status'] === 302 && preg_match('~menu-label">Dashboard</div>.*?dosen/dashboard\.php.*?dosen/pretes\.php.*?menu-label">Akademik</div>~s', $html) === 1, 'Susunan tutor: menu dipindah ke label lain');

    $res = $request(['method' => 'POST', 'post' => ['csrf_token' => 'valid', 'action' => 'reset_layout', 'role' => 'admin']]);
    $check($res['status'] === 302 && array_column($layoutRows(), 'role') === ['dosen'] && menuLayoutFor($pdo, 'admin') === menuLayoutDefault('admin'), 'Kembalikan susunan admin ke bawaan, role lain tetap');
    $res = $request(['get' => ['role' => 'admin', 'view' => 'urutan', 'status' => 'layout_reset']]);
    $check(str_contains($res['html'], 'Susunan menu dikembalikan ke bawaan.') && str_contains($res['html'], 'Susunan bawaan'), 'Pesan sukses reset susunan');
    $check(str_contains($res['html'], 'id="mm-live" class="mm-sr-only" aria-live="polite"') && str_contains($res['html'], 'mm-touch-hint'), 'Tab Urutan: region pengumuman dan petunjuk layar sentuh');
    $res = $request(['get' => ['role' => 'dosen', 'preview' => '1', 'f' => ['penguji_pretes_terjadwal']]]);
    preg_match('~id="hasil-pratinjau".*?data-area="card"~s', $res['html'], $m);
    $check(preg_match('~Dashboard › Dashboard Dosen</li><li data-item="dosen\.sidebar\.pretes">Dashboard › Penilaian &amp; Absensi Pretes</li><li data-item="dosen\.sidebar\.pretes_rekap">Akademik ›~', $m[0] ?? '') === 1,
        'Pratinjau sidebar mengikuti susunan tersimpan (urutan dan grup)');
} catch (Throwable $error) {
    $failures[] = 'Pengecualian: ' . $error->getMessage() . ' @' . $error->getFile() . ':' . $error->getLine();
} finally {
    $pdo = null; $GLOBALS['menuTestPdo'] = null;
    foreach (['admin', 'includes'] as $folder) { foreach (glob($dir . '/' . $folder . '/*') as $file) unlink($file); @rmdir($dir . '/' . $folder); }
    foreach (glob($dir . '/*') as $file) @unlink($file);
    @rmdir($dir);
}

if ($failures) {
    echo "FAIL:\n - " . implode("\n - ", $failures) . "\n";
    exit(1);
}
echo "PASS: manajemen menu (aturan tersimpan, validasi & kunci, sidebar/badge/grup, halaman admin: role, CSRF, simpan, tolak, reset, pratinjau, log, escape; tab Urutan: simpan, tolak, reset susunan; kondisi per mode/area, umpan balik baris; modal parsial, kartu HP, pratinjau sesuai susunan).\n";
