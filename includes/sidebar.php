<?php
/**
 * LPPAI Corner - Sidebar
 */
$currentPage = basename($_SERVER['PHP_SELF']);
$isAdmin = isset($currentUser) && $currentUser['role'] === 'admin';
$isDosen = isset($currentUser) && $currentUser['role'] === 'dosen';

if (!function_exists('menuActive')) {
    function menuActive($page) {
        global $currentPage;
        if ($page === 'pretes-peserta.php' && $currentPage === 'pretes-peserta-export.php') {
            return 'active';
        }
        if ($page === 'pretes-rpl-peserta.php' && $currentPage === 'pretes-rpl-peserta-export.php') {
            return 'active';
        }
        return $currentPage === $page ? 'active' : '';
    }
}

if (!function_exists('isNavGroupActive')) {
    function isNavGroupActive($pages = [], $extraCondition = false) {
        global $currentPage;
        if ($extraCondition) {
            return true;
        }
        return in_array($currentPage, $pages, true);
    }
}

// Aturan tampil/sembunyi menu per role & kondisi: includes/menu-rules.php.
// Halaman yang sudah menyiapkan $menuRuleContext (mis. beranda) memakai konteks yang sama.
require_once __DIR__ . '/menu-rules.php';
require_once __DIR__ . '/menu-layout.php';
$menuDb = null;
if (function_exists('getDBConnection')) {
    try {
        $menuDb = getDBConnection();
    } catch (Throwable $e) {
        $menuDb = null;
    }
}
$menuCtx = menuRuleContextFor($menuDb, $currentUser ?? null, $menuRuleContext ?? null);
$menuShow = static fn(string $key): bool => menuRuleVisible($key, $menuCtx);
?>
<aside class="sidebar">
    <div class="sidebar-header">
        <div class="app-logo">
            <img src="<?= BASE_URL ?>/assets/logo.svg" alt="<?= APP_NAME ?> logo">
        </div>
        <h2><?= APP_NAME ?></h2>
        <small>Lembaga Pengembangan Pendidikan Agama Islam</small>
    </div>
    <div class="sidebar-search" role="search" aria-label="Pencarian menu">
        <label for="sidebar-menu-search">Cari menu</label>
        <div class="sidebar-search-field">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg>
            <input id="sidebar-menu-search" type="search" placeholder="Ketik nama menu…" autocomplete="off" aria-controls="sidebar-navigation" aria-describedby="sidebar-search-status">
            <button id="sidebar-search-clear" type="button" aria-label="Hapus pencarian menu" hidden>×</button>
        </div>
        <p id="sidebar-search-status" role="status" aria-live="polite" hidden></p>
    </div>
    <nav class="sidebar-menu" id="sidebar-navigation" aria-label="Menu utama">
        <?php
        // Susunan menu per role (urutan & pengelompokan): includes/menu-layout.php.
        // Tampil/sembunyi tiap tautan: includes/menu-rules.php.
        $menuRole = $isAdmin ? 'admin' : ($isDosen ? 'dosen' : 'mahasiswa');
        echo menuLayoutRender(menuLayoutFor($menuDb, $menuRole), $menuShow, $currentPage);
        ?>

        <!-- INFORMASI & BANTUAN -->
        <?php
        $infoPages = ['about.php', 'privacy-policy.php', 'hapus-akun.php'];
        $isInfoGroupActive = isNavGroupActive($infoPages);
        ?>
        <div class="nav-group <?= $isInfoGroupActive ? 'open' : '' ?>" data-group="menu-informasi" style="margin-top: 8px;">
            <button type="button" class="nav-group-toggle <?= $isInfoGroupActive ? 'has-active' : '' ?>" aria-expanded="<?= $isInfoGroupActive ? 'true' : 'false' ?>">
                <span class="icon">ℹ️</span>
                <span class="nav-text">Informasi & Bantuan</span>
                <span class="nav-badge">3</span>
                <span class="chevron">▾</span>
            </button>
            <div class="nav-group-content">
                <a href="<?= BASE_URL ?>/about.php" class="page-nav <?= menuActive('about.php') ?>">
                    <span class="icon">ℹ️</span>
                    <span class="nav-text">Tentang Kami</span>
                </a>
                <a href="<?= BASE_URL ?>/privacy-policy.php" class="page-nav <?= menuActive('privacy-policy.php') ?>">
                    <span class="icon">🔒</span>
                    <span class="nav-text">Kebijakan Privasi</span>
                </a>
                <a href="<?= BASE_URL ?>/hapus-akun.php" class="page-nav <?= menuActive('hapus-akun.php') ?>">
                    <span class="icon">🗑️</span>
                    <span class="nav-text">Hapus Akun</span>
                </a>
            </div>
        </div>

        <!-- AKUN PENGGUNA -->
        <?php
        $akunPages = ['profil.php', 'pengaturan.php'];
        $isAkunGroupActive = isNavGroupActive($akunPages);
        ?>
        <div class="nav-group <?= $isAkunGroupActive ? 'open' : '' ?>" data-group="menu-akun">
            <button type="button" class="nav-group-toggle <?= $isAkunGroupActive ? 'has-active' : '' ?>" aria-expanded="<?= $isAkunGroupActive ? 'true' : 'false' ?>">
                <span class="icon">👤</span>
                <span class="nav-text">Akun Saya</span>
                <span class="chevron">▾</span>
            </button>
            <div class="nav-group-content">
                <a href="<?= BASE_URL ?>/profil.php" class="page-nav <?= menuActive('profil.php') ?>">
                    <span class="icon">👤</span>
                    <span class="nav-text">Profil Saya</span>
                </a>
                <a href="<?= BASE_URL ?>/pengaturan.php" class="page-nav <?= menuActive('pengaturan.php') ?>">
                    <span class="icon">⚙️</span>
                    <span class="nav-text">Pengaturan</span>
                </a>
                <a href="<?= BASE_URL ?>/logout.php">
                    <span class="icon">🚪</span>
                    <span class="nav-text">Keluar</span>
                </a>
            </div>
        </div>

        <div style="padding: 10px 14px 16px; text-align: center;">
            <div style="background: rgba(255,255,255,0.04); border: 1px solid rgba(255,255,255,0.08); border-radius: 10px; padding: 7px 12px; display: inline-flex; align-items: center; justify-content: center; gap: 7px; font-size: 11px; color: rgba(255,255,255,0.55); width: 100%; box-sizing:border-box;">
                <span style="width: 6px; height: 6px; border-radius: 50%; background: #10b981; display: inline-block; box-shadow: 0 0 6px #10b981;"></span>
                <span>LPPAI Core &bull; Online</span>
            </div>
        </div>
    </nav>
</aside>
<script defer src="<?= BASE_URL ?>/assets/js/sidebar-search.js?v=<?= filemtime(__DIR__ . '/../assets/js/sidebar-search.js') ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // 1. Nav group accordion toggles
    var groupToggles = document.querySelectorAll('.nav-group-toggle');
    groupToggles.forEach(function(btn) {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            if (this.closest('.sidebar-searching')) return;
            var group = this.closest('.nav-group');
            if (!group) return;
            var isOpen = group.classList.contains('open');

            // Accordion behavior: close sibling groups to maintain compact vertical height
            if (!isOpen) {
                var menuContainer = group.closest('.sidebar-menu');
                if (menuContainer) {
                    menuContainer.querySelectorAll('.nav-group.open').forEach(function(other) {
                        if (other !== group) {
                            other.classList.remove('open');
                            var otherBtn = other.querySelector('.nav-group-toggle');
                            if (otherBtn) otherBtn.setAttribute('aria-expanded', 'false');
                        }
                    });
                }
                group.classList.add('open');
                this.setAttribute('aria-expanded', 'true');
            } else {
                group.classList.remove('open');
                this.setAttribute('aria-expanded', 'false');
            }

            try {
                var groupId = group.getAttribute('data-group');
                if (groupId) {
                    var saved = JSON.parse(localStorage.getItem('lppai_sidebar_groups') || '{}');
                    saved[groupId] = !isOpen;
                    localStorage.setItem('lppai_sidebar_groups', JSON.stringify(saved));
                }
            } catch (err) {}
        });
    });

    // 2. Submenu toggles (for nested submenus like Tutorial Data Peserta & Student Absensi)
    var subToggles = document.querySelectorAll('.submenu-toggle');
    subToggles.forEach(function(toggle) {
        toggle.addEventListener('click', function(e) {
            e.preventDefault();
            if (this.closest('.sidebar-searching')) return;
            var submenu = this.nextElementSibling;
            if (submenu) {
                var isVisible = submenu.style.display === 'block';
                submenu.style.display = isVisible ? 'none' : 'block';
                var arrow = this.querySelector('.arrow');
                if (arrow) {
                    arrow.style.transform = isVisible ? 'rotate(0deg)' : 'rotate(180deg)';
                }
            }
        });
    });
});
</script>
