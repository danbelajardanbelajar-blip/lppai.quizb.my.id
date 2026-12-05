<?php
/**
 * Isi modal "Ubah aturan" di admin/manajemen-menu.php (juga dikirim sendiri untuk ?partial=1).
 * Variabel dari halaman: $editItem, $editKey, $editLocked, $editState, $conditions, $formErrors,
 * $role, $areaLabels, $partLabels, $pageUrl, $flatRule, $conditionKind.
 */
?>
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
            <p class="mm-rule" style="margin:6px 0 0;">Kolom <strong>Jenis</strong>: <em>Data pengguna</em> = dihitung dari data akun di semua halaman;
                <em>Data beranda</em> = hanya dihitung saat beranda dibuka (khusus kartu beranda); <em>Turunan</em> = gabungan kondisi lain, rinciannya di bawah namanya.</p>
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
