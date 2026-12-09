<?php
/**
 * LPPAI Corner - Login Page
 */
require_once __DIR__ . '/includes/auth.php';

$redirectParam = $_GET['redirect'] ?? $_POST['redirect'] ?? '';
$safeRedirect = '';
if (!empty($redirectParam)) {
    $parsed = parse_url($redirectParam);
    if (!isset($parsed['host']) && !isset($parsed['scheme']) && substr($redirectParam, 0, 2) !== '//') {
        $safeRedirect = ltrim($redirectParam, '/');
    }
}

// Redirect if already logged in
if (isLoggedIn()) {
    if (!empty($safeRedirect)) {
        header('Location: ' . BASE_URL . '/' . $safeRedirect);
        exit;
    }
    if (isAdmin()) {
        header('Location: ' . BASE_URL . '/admin/dashboard.php');
    } elseif (isDosen()) {
        header('Location: ' . BASE_URL . '/dosen/dashboard.php');
    } else {
        // Refresh status is_active langsung dari DB agar tidak terjebak di sesi lama
        if (isset($_SESSION['is_active']) && $_SESSION['is_active'] == 0) {
            $nim = trim($_SESSION['nim'] ?? '');
            $angkatan = trim($_SESSION['angkatan'] ?? '');
            if (in_array(substr($nim, 0, 2), ['24', '25', '26'], true) || in_array($angkatan, ['2024', '2025', '2026'], true)) {
                $_SESSION['is_active'] = 1;
                try {
                    $pdo = getDBConnection();
                    $pdo->prepare("UPDATE users SET is_active = 1 WHERE id = ?")->execute([$_SESSION['user_id']]);
                } catch (Exception $e) {}
            } else {
                try {
                    $pdo = getDBConnection();
                    $stmt = $pdo->prepare("SELECT is_active FROM users WHERE id = ?");
                    $stmt->execute([$_SESSION['user_id']]);
                    $freshStatus = $stmt->fetchColumn();
                    if ($freshStatus !== false && (int)$freshStatus == 1) {
                        $_SESSION['is_active'] = 1;
                    }
                } catch (Exception $e) {}
            }
        }

        if (isset($_SESSION['is_active']) && $_SESSION['is_active'] == 0) {
            header('Location: ' . BASE_URL . '/aktivasi.php');
        } else {
            header('Location: ' . BASE_URL . '/dashboard.php');
        }
    }
    exit;
}

$error = '';
$isLoginFailed = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $token = $_POST['csrf_token'] ?? '';

    if (!verifyCsrf($token)) {
        $error = 'Sesi tidak valid. Silakan coba lagi.';
    } elseif (empty($username) || empty($password)) {
        $error = 'Username dan password harus diisi.';
    } elseif (loginUser($username, $password)) {
        if (!empty($safeRedirect)) {
            header('Location: ' . BASE_URL . '/' . $safeRedirect);
            exit;
        }
        if (isAdmin()) {
            header('Location: ' . BASE_URL . '/admin/dashboard.php');
        } elseif (isDosen()) {
            header('Location: ' . BASE_URL . '/dosen/dashboard.php');
        } else {
            if (isset($_SESSION['is_active']) && $_SESSION['is_active'] == 0) {
                header('Location: ' . BASE_URL . '/aktivasi.php');
            } else {
                header('Location: ' . BASE_URL . '/dashboard.php');
            }
        }
        exit;
    } else {
        $isLoginFailed = true;
        $error = 'Username atau password salah.';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="facebook-domain-verification" content="f3g616iw7rj7q4udspahpmq24uq7qy" />
    <title>Login - <?= APP_NAME ?></title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
</head>
<body>
<div class="login-wrapper">
    <div class="login-card">
        <div class="logo">
            <img src="<?= BASE_URL ?>/assets/logo.svg" alt="<?= APP_NAME ?> logo">
        </div>
        <h1><?= APP_NAME ?></h1>
        <p class="subtitle">Lembaga Pengembangan Pendidikan Agama Islam</p>

        <?php if ($error): ?>
            <div class="alert alert-danger" style="display:block; text-align:left;">
                <div style="font-weight:600; margin-bottom:<?= $isLoginFailed ? '6px' : '0' ?>;">
                    <?= sanitize($error) ?>
                </div>
                <?php if ($isLoginFailed): ?>
                    <?php 
                        $waUsername = !empty($username) ? $username : '-';
                        $waText = "Assalamu'alaikum Bu Umami, saya mengalami kesulitan login di portal LPPAI (Username: {$waUsername}). Mohon bantuannya.";
                        $waUrl = "https://wa.me/6281515726827?text=" . rawurlencode($waText);
                    ?>
                    <div style="font-size:12.5px; color:#991b1b; padding-top:6px; border-top:1px dashed #fca5a5; margin-top:6px; line-height:1.5;">
                        Jika kesulitan, bisa menghubungi <strong>Bu Umami</strong>: 
                        <a href="<?= $waUrl ?>" target="_blank" rel="noopener noreferrer" style="color:#047857; font-weight:700; text-decoration:underline; display:inline-flex; align-items:center; gap:4px; margin-top:3px;">
                            <span>💬</span> 081515726827 (wa.me) &rarr;
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="">
            <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
            <?php if (!empty($safeRedirect)): ?>
                <input type="hidden" name="redirect" value="<?= sanitize($safeRedirect) ?>">
            <?php endif; ?>

            <div class="form-group">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" placeholder="Masukkan username"
                       value="<?= sanitize($_POST['username'] ?? '') ?>" required autocomplete="username">
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" placeholder="Masukkan password"
                       required autocomplete="current-password">
            </div>

            <div class="form-group" style="display:flex;align-items:center;justify-content:flex-start;margin-top:-4px;margin-bottom:18px;">
                <label style="display:flex;align-items:center;gap:8px;font-size:13.5px;color:#475569;cursor:pointer;user-select:none;margin-bottom:0;">
                    <input type="checkbox" name="remember_me" value="1" checked style="width:16px;height:16px;accent-color:var(--primary);cursor:pointer;">
                    <span>Ingat saya di perangkat ini</span>
                </label>
            </div>

            <button type="submit" class="btn btn-primary">Masuk</button>
        </form>

        <div style="margin-top: 24px; font-size: 13px; text-align: center;">
            <a href="<?= BASE_URL ?>/about.php" style="color: #666; text-decoration: none;">Tentang Kami</a> |
            <a href="<?= BASE_URL ?>/privacy-policy.php" style="color: #666; text-decoration: none;">Kebijakan Privasi</a> |
            <a href="<?= BASE_URL ?>/hapus-akun.php" style="color: #666; text-decoration: none;">Hapus Akun</a>
        </div>
        <p style="margin-top: 10px; font-size: 12px; color: #999; text-align: center;">
            &copy; <?= date('Y') ?> <?= APP_NAME ?? 'LPPAI Corner' ?>
        </p>
    </div>
</div>
</body>
</html>
