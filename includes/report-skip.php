<?php
/**
 * Cookie penanda "wa_skip": browser dengan sesi admin tidak dihitung
 * sebagai kunjungan pada laporan WhatsApp (disaring oleh nginx).
 * Hanya memengaruhi laporan; tidak memberi hak akses apa pun.
 */
function reportSkipAction(array $session, bool $hasCookie): ?string {
    // Admin yang sedang "Login As" pengguna lain tetap dianggap admin.
    $isAdmin = !empty($session['user_id'])
        && (($session['role'] ?? '') === 'admin' || !empty($session['admin_login_as']));
    if ($isAdmin) return $hasCookie ? null : 'set';
    return $hasCookie ? 'clear' : null;
}

function registerReportSkipCookie(): void {
    // Dievaluasi saat header dikirim agar login/logout pada permintaan yang sama ikut terbaca.
    header_register_callback(function () {
        $action = reportSkipAction($_SESSION ?? [], isset($_COOKIE['wa_skip']));
        if ($action === null) return;
        setcookie('wa_skip', $action === 'set' ? '1' : '', [
            'expires'  => $action === 'set' ? time() + 31536000 : time() - 42000,
            'path'     => '/',
            'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    });
}
