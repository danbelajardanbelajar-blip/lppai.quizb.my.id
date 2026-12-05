<?php
/**
 * Tab "Urutan & Grup Sidebar" di admin/manajemen-menu.php.
 * Variabel dari halaman: $pdo, $role, $roleLabels, $items, $pageUrl.
 * Admin menyusun ulang grup, memindahkan menu antargrup/submenu, lalu menyimpan sekaligus.
 */
$layoutStored = menuLayoutStored($pdo, $role);
$layoutMerged = menuLayoutMerge($role, $layoutStored);
$layout = $layoutMerged['layout'];
$layoutLinks = menuLayoutLinks();
$layoutSubmenus = menuLayoutSubmenus();
$layoutIndex = menuLayoutDefaultIndex($role);
$layoutOverrides = menuRuleOverrides($pdo);
$containerLabel = static fn(array $container) => ($container['type'] === 'group' ? 'Grup: ' : 'Label: ') . $container['label'];

// Pilihan "Pindah ke…": semua wadah, lalu submenu (hanya untuk tautan).
$moveTargets = [];
foreach ($layout as $container) {
    $moveTargets[] = ['key' => $container['key'], 'label' => $containerLabel($container), 'submenu' => false];
}
foreach ($layoutSubmenus as $submenuKey => $submenu) {
    if ($submenu['role'] === $role) $moveTargets[] = ['key' => $submenuKey, 'label' => 'Submenu: ' . $submenu['label'], 'submenu' => true];
}
$moveSelect = static function (bool $forSubmenu) use ($moveTargets): string {
    $html = '<select class="mm-move-to" aria-label="Pindahkan ke grup lain"><option value="">Pindah ke…</option>';
    foreach ($moveTargets as $target) {
        if ($forSubmenu && $target['submenu']) continue;
        $html .= '<option value="' . sanitize($target['key']) . '">' . sanitize($target['label']) . '</option>';
    }
    return $html . '</select>';
};
$controls = static fn(bool $withMove, bool $forSubmenu = false): string =>
    '<span class="mm-controls">'
    . '<button type="button" class="mm-btn" data-mv="up" title="Naikkan" aria-label="Naikkan">↑</button>'
    . '<button type="button" class="mm-btn" data-mv="down" title="Turunkan" aria-label="Turunkan">↓</button>'
    . ($withMove ? $moveSelect($forSubmenu) : '')
    . '</span>';
$renderLink = static function (string $key, string $parentKey) use ($layoutLinks, $items, $layoutIndex, $layoutOverrides, $layout, $controls): string {
    $link = $layoutLinks[$key];
    $locked = false;
    foreach ($layout as $container) {
        if (!empty($container['locked']) && ($container['children'][0] ?? null) === $key) $locked = true;
    }
    $defaultParent = $layoutIndex['parentOf'][$key] ?? '';
    $origin = '';
    if ($defaultParent !== $parentKey) {
        $originLabel = $layoutIndex['containers'][$defaultParent]['label'] ?? (menuLayoutSubmenus()[$defaultParent]['label'] ?? $defaultParent);
        $origin = '<span class="mm-tag" title="Letak bawaan">asal: ' . sanitize($originLabel) . '</span>';
    }
    $hidden = menuRuleEffective($key, $layoutOverrides)['mode'] === 'sembunyi' ? '<span class="mm-tag mm-tag-hidden">disembunyikan</span>' : '';
    return '<li class="mm-node mm-link" data-type="link" data-key="' . sanitize($key) . '"' . ($locked ? ' data-locked' : '') . '>'
        . '<div class="mm-row">' . ($locked ? '<span class="mm-lock" title="Dikunci">🔒</span>' : '<span class="mm-handle" title="Seret untuk memindahkan" aria-hidden="true">⠿</span>')
        . '<span class="mm-icon">' . ($link['icon'] !== '' ? $link['icon'] : '•') . '</span>'
        . '<span class="mm-label">' . sanitize($items[$key]['label'] ?? $link['label']) . '</span>' . $origin . $hidden
        . ($locked ? '' : $controls(true)) . '</div></li>';
};
?>
<style>
.mm-tree, .mm-children { list-style:none; margin:0; padding:0; }
.mm-tree > .mm-node { border:1px solid #e2e8f0; border-radius:12px; margin-bottom:10px; background:#fff; }
.mm-tree > .mm-node > .mm-row { background:#f8fafc; border-radius:12px 12px 0 0; font-weight:700; }
.mm-row { display:flex; align-items:center; gap:8px; padding:8px 10px; min-height:40px; flex-wrap:wrap; }
.mm-children { padding:4px 10px 10px 26px; min-height:38px; }
.mm-children.mm-sub { padding:2px 0 6px 22px; border-left:2px solid #e2e8f0; margin-left:14px; }
.mm-children:empty::before { content:'Kosong — tidak tampil di sidebar. Seret menu ke sini atau pakai "Pindah ke…".'; display:block; padding:9px 12px; border:2px dashed #cbd5e1; border-radius:8px; color:#94a3b8; font-size:12.5px; }
.mm-link > .mm-row, .mm-submenu > .mm-row { border-bottom:1px solid #f1f5f9; }
.mm-submenu > .mm-row { font-weight:600; }
.mm-handle { cursor:grab; color:#94a3b8; font-size:16px; user-select:none; padding:0 2px; }
.mm-lock { font-size:13px; }
.mm-icon { width:20px; text-align:center; }
.mm-label { flex:1 1 180px; }
.mm-kind, .mm-tag { font-size:11px; color:#64748b; background:#f1f5f9; border-radius:999px; padding:2px 8px; font-weight:500; }
.mm-tag-hidden { background:#fee2e2; color:#b91c1c; }
.mm-controls { display:inline-flex; gap:4px; align-items:center; margin-left:auto; }
.mm-btn { border:1px solid #cbd5e1; background:#fff; border-radius:6px; width:30px; height:28px; cursor:pointer; font-size:14px; line-height:1; }
.mm-btn:hover { background:#f1f5f9; }
.mm-btn:disabled { opacity:.35; cursor:default; }
.mm-move-to { padding:4px 6px; border:1px solid #cbd5e1; border-radius:6px; font-size:12.5px; max-width:200px; }
.mm-dragging { opacity:.45; }
.mm-flash > .mm-row { animation:mmFlash 1.2s ease; }
@keyframes mmFlash { from { background:#fef3c7; } to { background:transparent; } }
.mm-layout-bar { display:flex; gap:10px; flex-wrap:wrap; align-items:center; position:sticky; bottom:0; background:#fff; padding:12px 0 4px; border-top:1px solid #e2e8f0; z-index:5; }
.mm-layout-bar .btn { width:auto; }
.mm-dirty { color:#b45309; font-size:13px; font-weight:600; }
.mm-touch-hint { display:none; }
/* Layar sentuh: seret-lepas HTML5 tidak andal; pakai tombol ↑ ↓ dan Pindah ke…. */
@media (pointer: coarse) {
    .mm-handle { display:none; }
    .mm-touch-hint { display:block; }
    .mm-btn { width:44px; height:44px; font-size:16px; }
    .mm-move-to { min-height:44px; }
}
@media (max-width: 600px) {
    .mm-row { gap:6px; padding:7px 6px; }
    .mm-label { flex:1 1 90px; min-width:0; }
    .mm-children { padding:4px 6px 8px 10px; }
    .mm-children.mm-sub { padding-left:8px; margin-left:6px; }
    .mm-move-to { max-width:130px; }
}
</style>

<div class="card">
    <div class="card-header">↕️ Urutan &amp; Grup Sidebar — <?= sanitize($roleLabels[$role]) ?></div>
    <div class="card-body">
        <p class="mm-rule" style="margin-top:0;">
            Susun urutan grup, urutan menu di dalam grup, dan isi submenu. Menu boleh dipindah ke grup lain lewat seret-lepas
            (pegangan ⠿) atau pilihan <strong>Pindah ke…</strong>. Perubahan baru berlaku setelah <strong>Simpan Susunan</strong>.
            Label dan ikon tidak berubah; tampil/sembunyi tetap diatur di tab <em>Tampil / Sembunyi</em>.
            Grup tanpa menu tampil tidak muncul di sidebar. Informasi &amp; Bantuan dan Akun Saya selalu di bawah.
        </p>
        <p class="mm-rule mm-touch-hint">Di layar sentuh, susun dengan tombol ↑ ↓ dan pilihan <strong>Pindah ke…</strong>.</p>
        <p class="mm-rule">
            <?php if ($layoutStored === null): ?>
                <span class="badge badge-secondary">Susunan bawaan</span>
            <?php else: ?>
                <span class="badge badge-warning">Susunan tersimpan</span>
                <?php if ($layoutMerged['adjusted']): ?>
                    <span style="color:#b45309;">Susunan tersimpan disesuaikan dengan daftar menu terbaru (menu baru masuk ke letak bawaannya). Simpan untuk menetapkannya.</span>
                <?php endif; ?>
            <?php endif; ?>
        </p>

        <form method="post" action="<?= sanitize($pageUrl(['role' => $role, 'view' => 'urutan'])) ?>" id="mm-layout-form" data-no-spa>
            <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
            <input type="hidden" name="role" value="<?= sanitize($role) ?>">
            <input type="hidden" name="layout" id="mm-layout-input" value="">
            <ol class="mm-tree" id="mm-tree" data-list="__root">
                <?php foreach ($layout as $container): $locked = !empty($container['locked']); ?>
                <li class="mm-node mm-container" data-type="container" data-key="<?= sanitize($container['key']) ?>"<?= $locked ? ' data-locked' : '' ?>>
                    <div class="mm-row">
                        <?= $locked ? '<span class="mm-lock" title="Dikunci di paling atas">🔒</span>' : '<span class="mm-handle" title="Seret untuk memindahkan" aria-hidden="true">⠿</span>' ?>
                        <span class="mm-icon"><?= $container['icon'] !== '' ? $container['icon'] : '🏷️' ?></span>
                        <span class="mm-label"><?= sanitize($container['label']) ?></span>
                        <span class="mm-kind"><?= $container['type'] === 'group' ? 'Grup lipat' : 'Label' ?></span>
                        <?= $locked ? '' : $controls(false) ?>
                    </div>
                    <ol class="mm-children" data-list="<?= sanitize($container['key']) ?>">
                        <?php foreach ($container['children'] as $child): ?>
                            <?php if (is_array($child)): $submenu = $layoutSubmenus[$child['key']]; ?>
                            <li class="mm-node mm-submenu" data-type="submenu" data-key="<?= sanitize($child['key']) ?>">
                                <div class="mm-row">
                                    <span class="mm-handle" title="Seret untuk memindahkan" aria-hidden="true">⠿</span>
                                    <span class="mm-icon"><?= $submenu['icon'] !== '' ? $submenu['icon'] : '•' ?></span>
                                    <span class="mm-label"><?= sanitize($submenu['label']) ?></span>
                                    <span class="mm-kind">Submenu</span>
                                    <?= $controls(true, true) ?>
                                </div>
                                <ol class="mm-children mm-sub" data-list="<?= sanitize($child['key']) ?>">
                                    <?php foreach ($child['children'] as $linkKey) echo $renderLink($linkKey, $child['key']); ?>
                                </ol>
                            </li>
                            <?php else: ?>
                                <?= $renderLink($child, $container['key']) ?>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </ol>
                </li>
                <?php endforeach; ?>
            </ol>
            <div class="mm-layout-bar">
                <button type="submit" name="action" value="save_layout" class="btn btn-primary">💾 Simpan Susunan</button>
                <?php if ($layoutStored !== null): ?>
                <button type="submit" name="action" value="reset_layout" class="btn btn-warning" data-mm-reset>↺ Kembalikan ke Susunan Bawaan</button>
                <?php endif; ?>
                <a href="<?= sanitize($pageUrl(['role' => $role, 'view' => 'urutan'])) ?>" class="btn btn-secondary">Batalkan Perubahan</a>
                <span class="mm-dirty" id="mm-dirty" role="status" hidden>● Ada perubahan yang belum disimpan</span>
                <span id="mm-live" class="mm-sr-only" aria-live="polite"></span>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    var tree = document.getElementById('mm-tree');
    var form = document.getElementById('mm-layout-form');
    if (!tree || !form) return;
    var dirtyNote = document.getElementById('mm-dirty');
    var dirty = false;
    var dragged = null;

    function markDirty() { dirty = true; dirtyNote.hidden = false; refreshButtons(); }
    var live = document.getElementById('mm-live');
    function labelOf(li) { var el = li.querySelector(':scope > .mm-row .mm-label'); return el ? el.textContent.trim() : ''; }
    // Umumkan posisi baru untuk pembaca layar, mis. "Jaminan Mahasiswa: di Pretes Reguler, posisi 9 dari 9".
    function announce(li) {
        if (!live) return;
        var siblings = rows(li.parentNode);
        var parent = li.parentNode.closest('li.mm-node');
        live.textContent = labelOf(li) + ': ' + (parent ? 'di ' + labelOf(parent) + ', ' : '') + 'posisi ' + (siblings.indexOf(li) + 1) + ' dari ' + siblings.length + '.';
    }
    function rows(list) { return Array.prototype.filter.call(list.children, function (el) { return el.matches('li.mm-node'); }); }
    function isLocked(li) { return li && li.hasAttribute('data-locked'); }
    function listFor(key) {
        var lists = tree.querySelectorAll('ol[data-list]');
        for (var i = 0; i < lists.length; i++) if (lists[i].getAttribute('data-list') === key) return lists[i];
        return null;
    }
    function flash(li) {
        li.classList.remove('mm-flash'); void li.offsetWidth; li.classList.add('mm-flash');
        li.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }
    // ↑/↓ nonaktif di ujung daftar dan di bawah item terkunci.
    function refreshButtons() {
        tree.querySelectorAll('li.mm-node').forEach(function (li) {
            var up = li.querySelector(':scope > .mm-row [data-mv="up"]');
            var down = li.querySelector(':scope > .mm-row [data-mv="down"]');
            if (!up || !down) return;
            var prev = li.previousElementSibling, next = li.nextElementSibling;
            up.disabled = !prev || isLocked(prev);
            down.disabled = !next;
        });
    }

    tree.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-mv]');
        if (!btn) return;
        var li = btn.closest('li.mm-node');
        if (btn.getAttribute('data-mv') === 'up') {
            var prev = li.previousElementSibling;
            if (!prev || isLocked(prev)) return;
            li.parentNode.insertBefore(li, prev);
        } else {
            var next = li.nextElementSibling;
            if (!next) return;
            li.parentNode.insertBefore(next, li);
        }
        markDirty();
        btn.focus();
        refreshButtons();
        if (btn.disabled) (li.querySelector(':scope > .mm-row [data-mv]:not([disabled])') || btn).focus();
        flash(li);
        announce(li);
    });

    tree.addEventListener('change', function (e) {
        var select = e.target.closest('.mm-move-to');
        if (!select || !select.value) return;
        var li = select.closest('li.mm-node');
        var target = listFor(select.value);
        select.value = '';
        if (!target || li.contains(target) || target === li.parentNode) return;
        target.appendChild(li);
        markDirty();
        flash(li);
        // Fokus ke ↑ item yang dipindah agar posisinya bisa langsung disesuaikan dengan keyboard.
        var up = li.querySelector(':scope > .mm-row [data-mv="up"]');
        (up && !up.disabled ? up : select).focus();
        announce(li);
    });

    // ── Seret-lepas (pegangan ⠿) ──
    tree.addEventListener('mousedown', function (e) {
        var handle = e.target.closest('.mm-handle');
        if (handle) handle.closest('li.mm-node').setAttribute('draggable', 'true');
    });
    tree.addEventListener('dragstart', function (e) {
        var li = e.target.closest && e.target.closest('li.mm-node[draggable="true"]');
        if (!li || isLocked(li)) { e.preventDefault(); return; }
        dragged = li;
        li.classList.add('mm-dragging');
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', li.getAttribute('data-key'));
    });
    tree.addEventListener('dragend', function () {
        if (!dragged) return;
        dragged.classList.remove('mm-dragging');
        dragged.removeAttribute('draggable');
        flash(dragged);
        announce(dragged);
        dragged = null;
    });
    function targetList(el) {
        var type = dragged.getAttribute('data-type');
        if (type === 'container') return tree;
        var list = el.closest('ol[data-list]');
        if (!list) return null;
        if (type === 'submenu' && list.classList.contains('mm-sub')) list = list.parentNode.closest('ol[data-list]');
        if (list === tree) {
            // Di atas baris wadah: masuk ke daftar isi wadah itu.
            var container = el.closest('li.mm-container');
            list = container ? container.querySelector(':scope > ol.mm-children') : null;
        }
        if (!list || dragged.contains(list)) return null;
        return list;
    }
    tree.addEventListener('dragover', function (e) {
        if (!dragged) return;
        var list = targetList(e.target);
        if (!list) return;
        e.preventDefault();
        e.dataTransfer.dropEffect = 'move';
        var before = null;
        var candidates = rows(list).filter(function (li) { return li !== dragged; });
        for (var i = 0; i < candidates.length; i++) {
            var box = candidates[i].getBoundingClientRect();
            if (e.clientY < box.top + Math.min(box.height, 44) / 2) { before = candidates[i]; break; }
        }
        if (before && isLocked(before)) before = before.nextElementSibling === dragged ? dragged.nextElementSibling : before.nextElementSibling;
        if (before === dragged) return;
        if (before ? (dragged.nextElementSibling === before && dragged.parentNode === list) : (dragged.parentNode === list && !dragged.nextElementSibling)) return;
        if (before) list.insertBefore(dragged, before); else list.appendChild(dragged);
        markDirty();
    });
    tree.addEventListener('drop', function (e) { if (dragged) e.preventDefault(); });

    function serialize() {
        return rows(tree).map(function (container) {
            return {
                key: container.getAttribute('data-key'),
                children: rows(container.querySelector(':scope > ol')).map(function (node) {
                    if (node.getAttribute('data-type') !== 'submenu') return node.getAttribute('data-key');
                    return { key: node.getAttribute('data-key'), children: rows(node.querySelector(':scope > ol')).map(function (li) { return li.getAttribute('data-key'); }) };
                })
            };
        });
    }
    form.addEventListener('submit', function (e) {
        var submitter = e.submitter;
        if (submitter && submitter.hasAttribute('data-mm-reset') && !window.confirm('Kembalikan susunan menu role ini ke bawaan?')) { e.preventDefault(); return; }
        document.getElementById('mm-layout-input').value = JSON.stringify(serialize());
        dirty = false;
    });
    window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
    refreshButtons();
})();
</script>
