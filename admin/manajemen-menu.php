<?php
/**
 * LPPAI Corner - Admin: Manajemen Menu
 * Atur tampil/sembunyi menu sidebar dan kartu beranda per role (admin, tutor, mahasiswa)
 * dan per kondisi. Aturan disimpan di tabel menu_rules; logika ada di includes/menu-rules.php.
 * Menyembunyikan menu tidak membatasi akses halaman.
 */
define('PAGE_TITLE', 'Manajemen Menu');
require_once __DIR__ . '/../includes/auth.php';
requireAdmin();
require_once __DIR__ . '/../includes/menu-rules.php';
require_once __DIR__ . '/../includes/menu-layout.php';

$pdo = getDBConnection();
$admin = getCurrentUser();

$roleLabels = ['mahasiswa' => 'Mahasiswa', 'dosen' => 'Tutor', 'admin' => 'Admin'];
$areaLabels = ['sidebar' => 'Menu Sidebar', 'card' => 'Kartu Beranda'];
$partLabels = ['all' => 'Wajib', 'any' => 'Salah satu', 'none' => 'Kecuali'];

$role = (string)($_GET['role'] ?? 'mahasiswa');
if (!isset($roleLabels[$role])) $role = 'mahasiswa';
$view = ($_GET['view'] ?? '') === 'urutan' ? 'urutan' : 'aturan';
$items = menuRuleItems();
$pageUrl = static fn(array $params = []): string => BASE_URL . '/admin/manajemen-menu.php' . ($params ? '?' . http_build_query($params) : '');

// ── Simpan / kembalikan aturan ───────────────────────────────────────────────
$formErrors = [];
$formInput = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf((string)($_POST['csrf_token'] ?? ''))) {
        http_response_code(403);
        $formErrors[] = 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.';
    } elseif (in_array((string)($_POST['action'] ?? ''), ['save_layout', 'reset_layout'], true)) {
        // ── Simpan / kembalikan susunan (urutan & grup) satu role ──
        $action = (string)$_POST['action'];
        $layoutRole = (string)($_POST['role'] ?? '');
        $view = 'urutan';
        if (!isset($roleLabels[$layoutRole])) {
            $formErrors[] = 'Role tidak dikenal.';
        } elseif ($action === 'reset_layout') {
            menuLayoutReset($pdo, $layoutRole);
        } else {
            $formErrors = menuLayoutSave($pdo, $layoutRole, json_decode((string)($_POST['layout'] ?? ''), true), (int)($admin['id'] ?? 0));
        }
        if (!$formErrors) {
            if (function_exists('recordClickLog')) {
                recordClickLog([
                    'user_id' => $admin['id'] ?? null,
                    'username' => $admin['username'] ?? null,
                    'nama_lengkap' => $admin['nama_lengkap'] ?? null,
                    'role' => 'admin',
                    'element_type' => 'menu_layout',
                    'element_text' => 'Susunan menu ' . $roleLabels[$layoutRole] . ': ' . ($action === 'reset_layout' ? 'dikembalikan ke bawaan' : 'disimpan'),
                    'page_url' => '/admin/manajemen-menu.php',
                    'page_title' => PAGE_TITLE,
                ]);
            }
            header('Location: ' . $pageUrl(['role' => $layoutRole, 'view' => 'urutan', 'status' => $action === 'reset_layout' ? 'layout_reset' : 'layout_saved']));
            exit;
        }
        http_response_code(422);
        if (isset($roleLabels[$layoutRole])) $role = $layoutRole;
    } else {
        $itemKey = (string)($_POST['item_key'] ?? '');
        $action = (string)($_POST['action'] ?? '');
        $mode = $action === 'reset' ? 'bawaan' : (string)($_POST['mode'] ?? '');
        $rule = ['all' => [], 'any' => [], 'none' => []];
        foreach ((array)($_POST['cond'] ?? []) as $conditionKey => $part) {
            if (is_string($conditionKey) && is_string($part) && isset($rule[$part])) $rule[$part][] = $conditionKey;
        }
        $hadOverride = isset(menuRuleOverrides($pdo)[$itemKey]);
        if (!in_array($action, ['save', 'reset'], true)) {
            $formErrors[] = 'Aksi tidak dikenal.';
        } else {
            $formErrors = menuRuleSave($pdo, $itemKey, $mode, $rule, (int)($admin['id'] ?? 0));
        }
        if (!$formErrors) {
            if (function_exists('recordClickLog')) {
                recordClickLog([
                    'user_id' => $admin['id'] ?? null,
                    'username' => $admin['username'] ?? null,
                    'nama_lengkap' => $admin['nama_lengkap'] ?? null,
                    'role' => 'admin',
                    'element_type' => 'menu_rule',
                    'element_text' => 'Aturan menu ' . $itemKey . ': ' . (MENU_RULE_MODES[$mode] ?? $mode)
                        . ($mode === 'bersyarat' ? ' — ' . menuRuleDescribe(menuRuleNormalize($rule)) : ''),
                    'page_url' => '/admin/manajemen-menu.php',
                    'page_title' => PAGE_TITLE,
                ]);
            }
            $targetRole = $items[$itemKey]['role'] ?? $role;
            $savedStatus = $mode !== 'bawaan' ? 'saved' : ($hadOverride ? 'reset' : 'unchanged');
            // Kembali ke baris yang diubah (disorot lewat :target), bukan ke atas halaman.
            header('Location: ' . $pageUrl(['role' => $targetRole, 'status' => $savedStatus, 'item' => $itemKey]) . '#mm-item-' . rawurlencode($itemKey));
            exit;
        }
        if (http_response_code() === 200) http_response_code(422);
        if (isset($items[$itemKey])) {
            $role = $items[$itemKey]['role'];
            $_GET['edit'] = $itemKey;
            $formInput = ['mode' => $mode, 'rule' => $rule];
        }
    }
}

$overrides = menuRuleOverrides($pdo);
$conditions = menuRuleConditionsForRole($role);

/** Aturan datar {all,any,none} dari aturan bawaan, atau null bila bersarang. */
$flatRule = static function ($rule): ?array {
    if (is_string($rule)) return ['all' => [$rule]];
    if (!is_array($rule)) return null;
    foreach (['all', 'any', 'none'] as $part) {
        foreach ($rule[$part] ?? [] as $entry) {
            if (!is_string($entry)) return null;
        }
    }
    return $rule;
};

// ── Formulir ubah ────────────────────────────────────────────────────────────
$editKey = (string)($_GET['edit'] ?? '');
$editItem = $items[$editKey] ?? null;
if ($editItem && $editItem['role'] !== $role) $role = $editItem['role'];
$editLocked = $editItem && in_array($editKey, MENU_RULE_LOCKED, true);
$editState = null;
if ($editItem) {
    $effective = menuRuleEffective($editKey, $overrides);
    if ($formInput) {
        $editState = $formInput;
    } else {
        $startRule = $effective['mode'] === 'bersyarat' ? $effective['rule'] : $flatRule($editItem['rule']);
        $editState = ['mode' => $effective['source'] === 'tersimpan' ? $effective['mode'] : 'bawaan', 'rule' => $startRule ?? []];
    }
    // Menu sidebar tidak boleh memakai kondisi yang hanya dihitung di beranda.
    $conditions = menuRuleConditionsForArea($role, $editItem['area']);
}

// ── Pratinjau ────────────────────────────────────────────────────────────────
$preview = null;
$previewNotice = '';
if (isset($_GET['preview'])) {
    $lookup = trim((string)($_GET['as'] ?? ''));
    if ($lookup !== '') {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE nim = ? OR username = ? ORDER BY id LIMIT 1');
        $stmt->execute([$lookup, $lookup]);
        $previewUser = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$previewUser || !isset($roleLabels[$previewUser['role'] ?? ''])) {
            $previewNotice = 'Pengguna dengan NIM/username tersebut tidak ditemukan.';
        } else {
            $role = $previewUser['role'];
            $conditions = menuRuleConditionsForRole($role);
            $preview = [
                'ctx' => menuRuleContext($pdo, $previewUser, $role),
                'title' => 'Sebagai ' . ($previewUser['nama_lengkap'] ?? $lookup) . ' (' . $roleLabels[$role] . ')',
                'note' => 'Kondisi dihitung dari data pengguna saat ini. Kondisi "data beranda" dianggap tidak terpenuhi karena hanya dihitung saat beranda dibuka.',
            ];
        }
    } else {
        $facts = [];
        foreach ((array)($_GET['f'] ?? []) as $conditionKey) {
            if (is_string($conditionKey) && isset($conditions[$conditionKey]) && !isset($conditions[$conditionKey]['rule'])) $facts[$conditionKey] = true;
        }
        $preview = [
            'ctx' => new MenuRuleContext($role, $facts, 0, $overrides),
            'title' => 'Simulasi ' . $roleLabels[$role] . ' dengan ' . count($facts) . ' kondisi terpenuhi',
            'note' => 'Kondisi yang tidak dicentang dianggap tidak terpenuhi.',
        ];
    }
}
$previewFacts = (array)($_GET['f'] ?? []);

$statusMessages = ['saved' => 'Aturan disimpan.', 'reset' => 'Aturan dikembalikan ke bawaan.',
    'unchanged' => 'Tidak ada perubahan: item ini sudah mengikuti aturan bawaan.',
    'layout_saved' => 'Susunan menu disimpan.', 'layout_reset' => 'Susunan menu dikembalikan ke bawaan.'];
$status = (string)($_GET['status'] ?? '');
$statusItem = (string)($_GET['item'] ?? '');

// Kelompokkan item role aktif per area lalu per grup.
$grouped = [];
foreach ($items as $key => $item) {
    if ($item['role'] !== $role) continue;
    $grouped[$item['area']][$item['group']][$key] = $item;
}
$conditionKind = static fn(array $condition): string => isset($condition['rule']) ? 'Turunan' : (!empty($condition['page']) ? 'Data beranda' : 'Data pengguna');
$customCount = count(array_filter(array_keys($overrides), static fn($key) => ($items[$key]['role'] ?? '') === $role));

include __DIR__ . '/../includes/header.php';
?>
<style>
.mm-tabs { display:flex; gap:8px; flex-wrap:wrap; margin-bottom:18px; }
.mm-tabs a { padding:8px 16px; border-radius:999px; border:1px solid #cbd5e1; background:#fff; color:#334155; text-decoration:none; font-weight:600; font-size:14px; }
.mm-tabs a.active { background:var(--primary); border-color:var(--primary); color:#fff; }
.mm-views { display:flex; gap:4px; border-bottom:2px solid #e2e8f0; margin:-4px 0 16px; flex-wrap:wrap; }
.mm-views a { padding:9px 14px; color:#475569; text-decoration:none; font-weight:600; font-size:14px; border-bottom:3px solid transparent; margin-bottom:-2px; }
.mm-views a.active { color:var(--primary); border-bottom-color:var(--primary); }
.mm-table { width:100%; border-collapse:collapse; font-size:14px; }
.mm-table th, .mm-table td { padding:10px 12px; border-bottom:1px solid #e2e8f0; text-align:left; vertical-align:top; }
.mm-table th { background:#f8fafc; font-size:12px; text-transform:uppercase; letter-spacing:.04em; color:#475569; }
.mm-group-row td { background:#f1f5f9; font-weight:700; color:#0f172a; font-size:13px; }
.mm-rule { color:#475569; font-size:13px; line-height:1.5; }
.mm-row-custom td:first-child { box-shadow:inset 3px 0 0 #d97706; }
.mm-conditions { width:100%; border-collapse:collapse; font-size:13.5px; margin:10px 0 16px; }
.mm-conditions td, .mm-conditions th { padding:7px 10px; border-bottom:1px solid #e2e8f0; text-align:left; }
.mm-conditions select { min-width:130px; padding:5px 8px; border:1px solid #cbd5e1; border-radius:6px; }
.mm-kind { font-size:11px; color:#64748b; }
.mm-modes label { display:block; margin:6px 0; cursor:pointer; }
.mm-actions { display:flex; gap:10px; flex-wrap:wrap; }
.mm-modal .mm-actions { position:sticky; bottom:-24px; background:#fff; margin:0 -26px -24px; padding:12px 26px 16px; border-top:1px solid #e2e8f0; z-index:1; }
.mm-cond-section[hidden] { display:none; }
.mm-mode-disabled { color:#94a3b8; cursor:not-allowed !important; }
.mm-table tr { scroll-margin-top:90px; }
.mm-row-saved td { animation:mmRowSaved 3s ease; }
@keyframes mmRowSaved { 0%, 40% { background:#fef3c7; } 100% { background:transparent; } }
.mm-saved-note { margin-top:4px; font-size:12px; font-weight:600; color:#047857; }
.mm-actions .btn { width:auto; }
.mm-preview-list { columns:2 260px; margin:8px 0 0; padding-left:18px; font-size:14px; }
.mm-facts { columns:2 280px; font-size:13.5px; margin:8px 0 14px; }
.mm-facts label { display:block; break-inside:avoid; margin:3px 0; }
.mm-modal .modal-content { max-width:760px; padding:24px 26px; }
.mm-modal-head { display:flex; align-items:flex-start; justify-content:space-between; gap:12px; margin-bottom:10px; }
.mm-modal-head h3 { margin:0; font-size:18px; line-height:1.4; }
.mm-modal-head small { color:#64748b; font-weight:500; font-size:13px; }
.mm-modal-close { font-size:26px; line-height:1; color:#94a3b8; text-decoration:none; padding:0 4px; }
.mm-modal-close:hover { color:#334155; }
.mm-modal-loading { padding:30px 0; text-align:center; color:#64748b; }
body.mm-modal-open { overflow:hidden; }
</style>

<div class="card">
    <div class="card-body">
        <h2 style="margin:0 0 6px;font-size:20px;">🧭 Manajemen Menu</h2>
        <p style="margin:0;color:#475569;line-height:1.6;">
            Atur menu sidebar dan kartu beranda yang tampil untuk setiap role berdasarkan kondisinya
            (mis. terjadwal pretes, terjadwal tutorial). Item tanpa aturan tersimpan mengikuti aturan bawaan.
            <strong>Menyembunyikan menu tidak membatasi akses</strong>: halaman tetap dapat dibuka lewat tautan langsung sesuai hak aksesnya.
        </p>
    </div>
</div>

<?php if (isset($statusMessages[$status])): ?>
<div class="alert <?= $status === 'unchanged' ? 'alert-info' : 'alert-success' ?> keep-alert" role="status"><?= sanitize($statusMessages[$status]) ?> <?= isset($items[$statusItem]) ? '(' . sanitize($items[$statusItem]['label']) . ')' : '' ?></div>
<?php endif; ?>
<?php if ($formErrors && !$editItem): ?>
<div class="alert alert-danger keep-alert" role="alert"><?php foreach ($formErrors as $error): ?><div><?= sanitize($error) ?></div><?php endforeach; ?></div>
<?php endif; ?>

<nav class="mm-tabs" aria-label="Pilih role">
    <?php foreach ($roleLabels as $roleKey => $roleLabel): ?>
    <a href="<?= sanitize($pageUrl(['role' => $roleKey] + ($view === 'urutan' ? ['view' => 'urutan'] : []))) ?>" class="<?= $roleKey === $role ? 'active' : '' ?>" <?= $roleKey === $role ? 'aria-current="page"' : '' ?>><?= sanitize($roleLabel) ?></a>
    <?php endforeach; ?>
</nav>
<nav class="mm-views" aria-label="Pilih pengaturan">
    <a href="<?= sanitize($pageUrl(['role' => $role])) ?>" class="<?= $view === 'aturan' ? 'active' : '' ?>" <?= $view === 'aturan' ? 'aria-current="page"' : '' ?>>👁️ Tampil / Sembunyi</a>
    <a href="<?= sanitize($pageUrl(['role' => $role, 'view' => 'urutan'])) ?>" class="<?= $view === 'urutan' ? 'active' : '' ?>" <?= $view === 'urutan' ? 'aria-current="page"' : '' ?>>↕️ Urutan &amp; Grup Sidebar</a>
</nav>
<?php if ($view === 'urutan'): ?>
<?php include __DIR__ . '/../includes/menu-layout-editor-view.php'; ?>
<?php else: ?>
<p class="mm-rule" style="margin:-8px 0 16px;"><?= $customCount ? '<span class="badge badge-warning">' . $customCount . ' aturan tersimpan</span> untuk role ini; baris bergaris jingga memakai aturan tersimpan.' : 'Semua item role ini mengikuti aturan bawaan.' ?></p>

<!-- Modal ubah aturan: diisi dari server bila ?edit=…, atau dimuat lewat fetch saat tombol Ubah diklik. -->
<div class="modal-backdrop mm-modal<?= $editItem ? ' show' : '' ?>" id="ubah-aturan" role="dialog" aria-modal="true" aria-labelledby="ubah-aturan-judul">
    <div class="modal-content" id="ubah-aturan-isi">
<?php if ($editItem): ?>
        <div class="mm-modal-head">
            <h3 id="ubah-aturan-judul">✏️ Ubah aturan: <?= sanitize($editItem['label']) ?> <small>(<?= sanitize($areaLabels[$editItem['area']]) ?> · <?= sanitize($editItem['group']) ?>)</small></h3>
            <a href="<?= sanitize($pageUrl(['role' => $role])) ?>" class="mm-modal-close" data-mm-close aria-label="Tutup">&times;</a>
        </div>
        <?php if ($formErrors): ?>
        <div class="alert alert-danger keep-alert" role="alert" id="ubah-aturan-galat" tabindex="-1"><?php foreach ($formErrors as $error): ?><div><?= sanitize($error) ?></div><?php endforeach; ?></div>
        <?php endif; ?>
        <p class="mm-rule"><strong>Aturan bawaan:</strong> <?= sanitize(menuRuleDescribe($editItem['rule'])) ?></p>
        <?php if ($editLocked): ?>
            <div class="alert alert-info keep-alert">🔒 Item ini dikunci dan selalu tampil agar admin tidak kehilangan akses ke halaman pengaturan.</div>
            <a href="<?= sanitize($pageUrl(['role' => $role])) ?>" class="btn btn-secondary" style="width:auto;" data-mm-close>Kembali</a>
        <?php else: ?>
        <form method="post" action="<?= sanitize($pageUrl(['role' => $role])) ?>" data-no-spa>
            <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
            <input type="hidden" name="item_key" value="<?= sanitize($editKey) ?>">
            <fieldset class="mm-modes" style="border:0;padding:0;margin:0 0 8px;">
                <legend style="font-weight:700;margin-bottom:4px;">Aturan</legend>
                <?php foreach (MENU_RULE_MODES as $modeKey => $modeLabel):
                    $modeDisabled = $modeKey === 'bersyarat' && !$conditions && ($editState['mode'] ?? '') !== 'bersyarat'; ?>
                <label<?= $modeDisabled ? ' class="mm-mode-disabled"' : '' ?>><input type="radio" name="mode" value="<?= $modeKey ?>" <?= ($editState['mode'] ?? 'bawaan') === $modeKey ? 'checked' : '' ?><?= $modeDisabled ? ' disabled' : '' ?>> <?= sanitize($modeLabel) ?></label>
                <?php endforeach; ?>
                <?php if (!$conditions): ?>
                <p class="mm-rule" style="margin:4px 0 0;">Belum ada kondisi yang dapat dipakai untuk menu ini, sehingga pilihan "Tampil bila kondisi terpenuhi" tidak tersedia.</p>
                <?php endif; ?>
            </fieldset>
            <?php if ($conditions): ?>
            <div class="mm-cond-section" data-mm-conditions<?= ($editState['mode'] ?? '') !== 'bersyarat' ? ' hidden' : '' ?>>
            <p class="mm-rule" style="margin:0;">Tentukan peran tiap kondisi:
                <strong>Wajib</strong> = semua harus terpenuhi, <strong>Salah satu</strong> = minimal satu terpenuhi,
                <strong>Kecuali</strong> = item disembunyikan bila kondisi ini terpenuhi. Kondisi tanpa peran (—) tidak dipakai.</p>
            <?php if ($editItem['area'] === 'sidebar'): ?>
            <p class="mm-rule" style="margin:6px 0 0;">Kondisi yang hanya dihitung di halaman beranda tidak tersedia untuk menu sidebar.</p>
            <?php endif; ?>
            <?php if ($flatRule($editItem['rule']) === null && ($editState['mode'] ?? '') !== 'bersyarat'): ?>
            <p class="mm-rule" style="color:#b45309;">Aturan bawaan item ini memakai kondisi bersarang, sehingga isian di bawah dimulai kosong.</p>
            <?php endif; ?>
            <table class="mm-conditions">
                <thead><tr><th>Kondisi</th><th>Jenis</th><th>Peran</th></tr></thead>
                <tbody>
                <?php foreach ($conditions as $conditionKey => $condition):
                    $selected = '';
                    foreach (['all', 'any', 'none'] as $part) {
                        if (in_array($conditionKey, (array)($editState['rule'][$part] ?? []), true)) $selected = $part;
                    }
                ?>
                    <tr>
                        <td><label for="cond-<?= sanitize($conditionKey) ?>"><?= sanitize($condition['label']) ?></label>
                            <?php if (isset($condition['rule'])): ?><div class="mm-kind">= <?= sanitize(menuRuleDescribe($condition['rule'])) ?></div><?php endif; ?></td>
                        <td class="mm-kind"><?= sanitize($conditionKind($condition)) ?></td>
                        <td>
                            <select name="cond[<?= sanitize($conditionKey) ?>]" id="cond-<?= sanitize($conditionKey) ?>">
                                <option value="">—</option>
                                <?php foreach ($partLabels as $part => $partLabel): ?>
                                <option value="<?= $part ?>" <?= $selected === $part ? 'selected' : '' ?>><?= sanitize($partLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <?php endif; ?>
            <div class="mm-actions">
                <button type="submit" name="action" value="save" class="btn btn-primary">💾 Simpan Aturan</button>
                <button type="submit" name="action" value="reset" class="btn btn-warning">↺ Kembalikan ke Bawaan</button>
                <a href="<?= sanitize($pageUrl(['role' => $role])) ?>" class="btn btn-secondary" data-mm-close>Batal</a>
            </div>
        </form>
        <?php endif; ?>
<?php endif; ?>
    </div>
</div>

<?php foreach ($areaLabels as $area => $areaLabel): if (empty($grouped[$area])) continue; ?>
<div class="card">
    <div class="card-header"><?= $area === 'sidebar' ? '📑' : '🗂️' ?> <?= sanitize($areaLabel) ?> — <?= sanitize($roleLabels[$role]) ?>
</div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="mm-table no-datatable">
                <thead><tr><th style="width:26%;">Item</th><th style="width:30%;">Aturan bawaan</th><th>Aturan berlaku</th><th style="width:90px;">Aksi</th></tr></thead>
                <tbody>
                <?php foreach ($grouped[$area] as $group => $groupItems): ?>
                    <tr class="mm-group-row"><td colspan="4"><?= sanitize($group) ?></td></tr>
                    <?php foreach ($groupItems as $key => $item):
                        $effective = menuRuleEffective($key, $overrides);
                        $locked = in_array($key, MENU_RULE_LOCKED, true);
                        $custom = $effective['source'] === 'tersimpan';
                    ?>
                    <?php $justSaved = $statusItem === $key && isset($statusMessages[$status]); ?>
                    <tr id="mm-item-<?= sanitize($key) ?>" class="<?= trim(($custom ? 'mm-row-custom' : '') . ($justSaved ? ' mm-row-saved' : '')) ?>" data-item="<?= sanitize($key) ?>">
                        <td><strong><?= sanitize($item['label']) ?></strong><?= $locked ? ' 🔒' : '' ?>
                            <?php if ($justSaved): ?><div class="mm-saved-note" role="status"><?= $status === 'unchanged' ? 'ℹ️ Tidak ada perubahan' : '✓ Baru disimpan' ?></div><?php endif; ?></td>
                        <td class="mm-rule"><?= sanitize(menuRuleDescribe($item['rule'])) ?></td>
                        <td class="mm-rule">
                            <?php if ($custom): ?>
                                <span class="badge badge-warning"><?= sanitize(MENU_RULE_MODES[$effective['mode']]) ?></span>
                                <?php if ($effective['mode'] === 'bersyarat'): ?><div><?= sanitize(menuRuleDescribe($effective['rule'])) ?></div><?php endif; ?>
                            <?php elseif ($effective['invalid']): ?>
                                <span class="badge badge-danger">Aturan tersimpan tidak sah — memakai bawaan</span>
                            <?php else: ?>
                                <span class="badge badge-secondary">Bawaan</span>
                            <?php endif; ?>
                        </td>
                        <td><?php if (!$locked): ?><a href="<?= sanitize($pageUrl(['role' => $role, 'edit' => $key])) ?>" class="btn btn-sm btn-primary" style="width:auto;" data-mm-edit>Ubah</a><?php endif; ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endforeach; ?>

<div class="card" id="pratinjau">
    <div class="card-header">👁️ Pratinjau Menu <?= sanitize($roleLabels[$role]) ?></div>
    <div class="card-body">
        <form method="get" action="<?= sanitize($pageUrl()) ?>#pratinjau">
            <input type="hidden" name="role" value="<?= sanitize($role) ?>">
            <input type="hidden" name="preview" value="1">
            <p class="mm-rule" style="margin:0;">Centang kondisi yang terpenuhi untuk menyimulasikan menu yang tampil:</p>
            <div class="mm-facts">
                <?php foreach ($conditions as $conditionKey => $condition): if (isset($condition['rule'])) continue; ?>
                <label><input type="checkbox" name="f[]" value="<?= sanitize($conditionKey) ?>" <?= in_array($conditionKey, $previewFacts, true) ? 'checked' : '' ?>> <?= sanitize($condition['label']) ?> <span class="mm-kind">(<?= sanitize($conditionKind($condition)) ?>)</span></label>
                <?php endforeach; ?>
            </div>
            <?php if ($role !== 'admin'): ?>
            <div class="form-group" style="max-width:420px;">
                <label for="preview-as">Atau lihat sebagai pengguna (NIM / username)</label>
                <input type="text" id="preview-as" name="as" class="form-control" value="<?= sanitize((string)($_GET['as'] ?? '')) ?>" autocomplete="off">
            </div>
            <?php endif; ?>
            <button type="submit" class="btn btn-primary" style="width:auto;">Tampilkan Pratinjau</button>
        </form>

        <?php if ($previewNotice): ?>
        <div class="alert alert-warning keep-alert" style="margin-top:14px;"><?= sanitize($previewNotice) ?></div>
        <?php endif; ?>
        <?php if ($preview): $ctx = $preview['ctx']; ?>
        <div id="hasil-pratinjau" style="margin-top:18px;">
            <h3 style="margin:0 0 4px;font-size:16px;"><?= sanitize($preview['title']) ?></h3>
            <p class="mm-rule" style="margin:0 0 10px;"><?= sanitize($preview['note']) ?></p>
            <?php foreach ($areaLabels as $area => $areaLabel):
                $visible = [];
                foreach ($items as $key => $item) {
                    if ($item['role'] === $ctx->role && $item['area'] === $area && menuRuleVisible($key, $ctx)) $visible[$key] = $item;
                }
            ?>
            <strong><?= sanitize($areaLabel) ?> (<?= count($visible) ?>)</strong>
            <?php if ($visible): ?>
            <ul class="mm-preview-list" data-area="<?= $area ?>">
                <?php foreach ($visible as $key => $item): ?><li data-item="<?= sanitize($key) ?>"><?= sanitize($item['group']) ?> › <?= sanitize($item['label']) ?></li><?php endforeach; ?>
            </ul>
            <?php else: ?>
            <p class="mm-rule">Tidak ada.</p>
            <?php endif; ?>
            <?php endforeach; ?>
            <details style="margin-top:10px;">
                <summary>Nilai kondisi</summary>
                <ul class="mm-preview-list">
                    <?php foreach (menuRuleConditionsForRole($ctx->role) as $conditionKey => $condition): ?>
                    <li><?= $ctx->fact($conditionKey) ? '✅' : '▫️' ?> <?= sanitize($condition['label']) ?></li>
                    <?php endforeach; ?>
                </ul>
            </details>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<script>
(function () {
    var modal = document.getElementById('ubah-aturan');
    var body = document.getElementById('ubah-aturan-isi');
    if (!modal || !body) return;
    // .content-area memakai animasi transform, yang membuat position:fixed ikut area konten
    // (modal tergeser ke bawah/kanan). Pindahkan modal ke <body> agar menutupi seluruh layar.
    if (modal.parentNode !== document.body) document.body.appendChild(modal);
    var lastTrigger = null;

    function focusFirst() {
        // Urutan prioritas: pesan galat, pilihan aturan yang terpilih, lalu isian pertama.
        var el = body.querySelector('#ubah-aturan-galat') || body.querySelector('input[name="mode"]:checked')
            || body.querySelector('input:not([type=hidden]), select, button');
        if (el) el.focus();
    }
    // Tabel kondisi hanya untuk "Tampil bila kondisi terpenuhi".
    body.addEventListener('change', function (e) {
        if (!e.target.matches('input[name="mode"]')) return;
        var section = body.querySelector('[data-mm-conditions]');
        if (section) section.hidden = e.target.value !== 'bersyarat';
    });
    function openModal() {
        modal.classList.add('show');
        document.body.classList.add('mm-modal-open');
    }
    function closeModal() {
        modal.classList.remove('show');
        document.body.classList.remove('mm-modal-open');
        var url = new URL(window.location.href);
        if (url.searchParams.has('edit')) {
            url.searchParams.delete('edit');
            history.replaceState(null, '', url.pathname + url.search);
        }
        if (lastTrigger) lastTrigger.focus();
    }

    document.addEventListener('click', function (e) {
        var trigger = e.target.closest('[data-mm-edit]');
        if (trigger) {
            if (e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return;
            e.preventDefault();
            lastTrigger = trigger;
            body.innerHTML = '<div class="mm-modal-loading">Memuat pengaturan…</div>';
            openModal();
            fetch(trigger.href, { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
                .then(function (res) { return res.text().then(function (html) { return { res: res, html: html }; }); })
                .then(function (r) {
                    var doc = new DOMParser().parseFromString(r.html, 'text/html');
                    var content = doc.getElementById('ubah-aturan-isi');
                    if (!r.res.ok || !content || !content.querySelector('.mm-modal-head')) throw new Error('isi tidak ditemukan');
                    body.innerHTML = content.innerHTML;
                    focusFirst();
                })
                .catch(function () { window.location.href = trigger.href; });
            return;
        }
        if (e.target.closest('[data-mm-close]') || e.target === modal) {
            if (!modal.classList.contains('show')) return;
            e.preventDefault();
            closeModal();
        }
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && modal.classList.contains('show')) closeModal();
    });
    if (modal.classList.contains('show')) {
        document.body.classList.add('mm-modal-open');
        focusFirst();
    }
})();
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
