<?php
/** Read-only membership rule for student navigation; no session cache or enrollment mutation. */
/**
 * Aturan "peserta tutorial aktif" (dipakai per mahasiswa & massal):
 * pendaftaran terbaru yang cocok dengan periode gelombang aktif dan berstatus terdaftar/aktif.
 * @param array $registrations pendaftaran milik SATU mahasiswa, terurut id DESC (dengan class_gelombang, class_semester)
 * @param array $periods       baris master_gelombang berstatus aktif (id DESC)
 */
function tutorialRegistrationsActiveFor(array $registrations, array $periods): bool {
    $normalize = static fn($value) => strtolower(str_replace('/', '-', trim((string)$value)));
    foreach ($periods as $period) {
        $year = $normalize($period['tahun_ajaran'] ?? '');
        $semester = $normalize($period['semester'] ?? '');
        $wave = $normalize($period['gelombang'] ?? '');
        if ($year === '' || $wave === '') continue;
        foreach ($registrations as $reg) {
            $regWave = $normalize(($reg['class_gelombang'] ?? '') ?: ($reg['gelombang'] ?? ''));
            if ($regWave === '') $regWave = str_replace(' ', '', $normalize($reg['tipe_nilai'] ?? ''));
            if ($regWave !== $wave) continue;
            $regYear = $normalize($reg['tahun_ajaran'] ?? '');
            $classSemester = $normalize($reg['class_semester'] ?? '');
            $fullSemester = $year . '-' . $semester;
            if ($classSemester !== '' && !in_array($classSemester, [$semester, $fullSemester], true)) continue;
            if ($regYear !== '' && !in_array($regYear, [$year, $fullSemester], true)) continue;
            // Legacy unplotted records have no year: require a full class period
            // or a registration created since this active period was opened.
            if ($regYear === '' && $classSemester !== $fullSemester) {
                $created = strtotime((string)($reg['created_at'] ?? ''));
                $opened = strtotime((string)($period['created_at'] ?? ''));
                if (!$created || !$opened || $created < $opened) continue;
            }
            // The latest matching record is authoritative, including withdrawal/completion.
            if (in_array($reg['status'] ?? '', ['terdaftar', 'aktif'], true)) return true;
            break;
        }
    }
    return false;
}

// ── Kelayakan per tahun ajaran (beranda & CBT Tutorial Reguler) ──────────────
// Peserta periode sekarang = pendaftaran pada tahun ajaran aktif (master_gelombang), semua gelombang.
// Peserta mengulang = belum punya pendaftaran tahun aktif, pendaftaran tahun ajaran sebelumnya belum
// lulus, dan belum pernah lulus. Tulisan tahun ("2026-2027", "2026 - 2027", "2026/2027") disamakan.

/** Tahun awal tahun ajaran dari teks, mis. "2025 - 2026" → 2025; null bila tidak terbaca. */
function tutorialAcademicYear($value): ?int {
    return preg_match('~(20\d{2})\s*[-/]\s*20\d{2}~', (string)$value, $m) ? (int)$m[1] : null;
}

/**
 * Tahun ajaran yang berlaku: dari gelombang berstatus aktif; bila tidak ada yang aktif, tahun ajaran
 * terbaru di master_gelombang; bila tabel kosong, dari tanggal (tahun ajaran mulai Agustus).
 * @return array{year:int, opened_at:?string}
 */
function tutorialCurrentAcademicYear(PDO $pdo, ?int $now = null): array {
    try {
        $periods = $pdo->query('SELECT * FROM master_gelombang ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $error) {
        $periods = [];
    }
    $active = array_values(array_filter($periods, static fn($p) => ($p['status'] ?? '') === 'aktif'));
    $best = null;
    foreach ($active ?: $periods as $period) {
        $year = tutorialAcademicYear($period['tahun_ajaran'] ?? '');
        if ($year === null) continue;
        if ($best === null || $year > $best['year']) $best = ['year' => $year, 'opened_at' => $active ? ($period['created_at'] ?? null) : null];
    }
    if ($best) return $best;
    $now ??= time();
    return ['year' => (int)date('Y', $now) - ((int)date('n', $now) >= 8 ? 0 : 1), 'opened_at' => null];
}

/** Pendaftaran (apa pun jenisnya) yang menandakan sudah lulus: status lulus atau bernomor sertifikat. */
function tutorialRegistrationPassed(array $registration): bool {
    return strtolower(trim((string)($registration['status'] ?? ''))) === 'lulus'
        || trim((string)($registration['nomor_sertifikat'] ?? '')) !== '';
}

/** Tahun ajaran satu pendaftaran; data lama tanpa tahun dinilai dari semester kelas / tanggal daftar. */
function tutorialRegistrationYear(array $registration, array $current): ?int {
    $year = tutorialAcademicYear($registration['tahun_ajaran'] ?? '') ?? tutorialAcademicYear($registration['class_semester'] ?? '');
    if ($year !== null) return $year;
    $created = strtotime((string)($registration['created_at'] ?? ''));
    $opened = strtotime((string)($current['opened_at'] ?? ''));
    return ($created && $opened && $created >= $opened) ? $current['year'] : null;
}

/**
 * Pilah pendaftaran satu mahasiswa.
 * @param array $registrations semua pendaftaran milik satu mahasiswa, terbaru dulu (id DESC)
 * @param array $current hasil tutorialCurrentAcademicYear()
 * @return array{eligible:array, recent:array, current:array, repeat:?array, passed:bool}
 *   eligible = yang berlaku untuk periode sekarang (ditandai 'kelayakan' berjalan|mengulang);
 *   recent   = pendaftaran tahun ajaran sekarang & sebelumnya (untuk saringan pengumuman).
 */
function tutorialRegistrationEligibility(array $registrations, array $current, bool $passedPretes = false): array {
    $passed = $passedPretes;
    $now = $recent = $previous = [];
    foreach ($registrations as $registration) {
        if (tutorialRegistrationPassed($registration)) $passed = true;
        if (tutorialRegistrationIsPretes($registration)) continue;
        $year = tutorialRegistrationYear($registration, $current);
        if ($year === null || $year < $current['year'] - 1) continue;
        $recent[] = $registration;
        if ($year >= $current['year']) $now[] = ['kelayakan' => 'berjalan'] + $registration;
        else $previous[] = $registration;
    }
    $repeat = null;
    if (!$now && !$passed && $previous) {
        // Pendaftaran terbaru tahun lalu yang menentukan; mengundurkan diri tidak dianggap mengulang.
        usort($previous, static fn($a, $b) => (int)$b['id'] <=> (int)$a['id']);
        if (strtolower(trim((string)($previous[0]['status'] ?? ''))) !== 'mengundurkan_diri') {
            $repeat = ['kelayakan' => 'mengulang'] + $previous[0];
        }
    }
    return ['eligible' => $repeat ? [$repeat] : $now, 'recent' => $recent, 'current' => $now, 'repeat' => $repeat, 'passed' => $passed];
}

/** Semua pendaftaran tutorial satu mahasiswa beserta data kelasnya, terbaru dulu. */
function tutorialStudentRegistrations(PDO $pdo, int $userId): array {
    $stmt = $pdo->prepare('SELECT tr.*, tc.nama_kelas, tc.gelombang AS kelas_gelombang, tc.semester AS class_semester,
            tc.hari AS kelas_hari, tc.jam AS kelas_jam, tc.ruangan AS kelas_ruangan, tc.dosen_pengampu AS kelas_dosen_pengampu
        FROM tutorial_registrations tr
        LEFT JOIN tutorial_classes tc ON tc.id = tr.tutorial_class_id
        WHERE tr.user_id = ?
        ORDER BY tr.id DESC');
    $stmt->execute([$userId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** Gelombang ("gel 1", "gel1", "Gel1") disamakan menjadi "gel1". */
function tutorialWaveKey($value): string {
    return strtolower(str_replace(' ', '', trim((string)$value)));
}

/** Apakah salah satu pendaftaran periode sekarang ($eligibility['current']) memakai gelombang ini. */
function tutorialRegisteredInWave(array $currentRegistrations, string $wave): bool {
    $wave = tutorialWaveKey($wave);
    foreach ($currentRegistrations as $registration) {
        $registrationWave = tutorialWaveKey(($registration['gelombang'] ?? '') ?: ($registration['kelas_gelombang'] ?? ''));
        if ($registrationWave === '') $registrationWave = tutorialWaveKey($registration['tipe_nilai'] ?? '');
        if ($registrationWave === $wave) return true;
    }
    return false;
}

/** Pernah dinyatakan lulus Tutorial Reguler (status lulus / bernomor sertifikat) pada pendaftaran tutorial mana pun. */
function tutorialStudentPassedTutorial(array $registrations): bool {
    foreach ($registrations as $registration) {
        if (!tutorialRegistrationIsPretes($registration) && tutorialRegistrationPassed($registration)) return true;
    }
    return false;
}

/**
 * Penjaga halaman Pendaftaran Tutorial Reguler. null = boleh melanjutkan; selain itu penjelasan untuk
 * mahasiswa: akun bukan mahasiswa, program RPL (harus mendaftar lewat Tutorial RPL), atau sudah lulus tutorial.
 * Kelulusan pretes ditangani halaman sendiri.
 * @return array{reason:string, icon:string, title:string, message:string, link:string, label:string}|null
 */
function tutorialRegulerRegistrationBlock(PDO $pdo, ?array $user): ?array {
    if (!$user || ($user['role'] ?? '') !== 'mahasiswa') {
        return ['reason' => 'not_student', 'icon' => '🔒', 'title' => 'Hanya untuk Mahasiswa',
            'message' => 'Pendaftaran tutorial hanya tersedia untuk akun mahasiswa.', 'link' => '/dashboard.php', 'label' => 'Kembali ke Dashboard'];
    }
    if (strtoupper(trim((string)($user['jenis_program'] ?? ''))) === 'RPL') {
        return ['reason' => 'wrong_program', 'icon' => '↪️', 'title' => 'Pendaftaran Ini Bukan untuk Program RPL',
            'message' => 'Anda terdaftar sebagai mahasiswa program RPL. Pendaftaran Tutorial Reguler tidak berlaku untuk Anda; gunakan halaman Daftar Tutorial RPL.',
            'link' => '/tutorial-rpl-daftar.php', 'label' => 'Buka Daftar Tutorial RPL'];
    }
    try {
        if (tutorialStudentPassedTutorial(tutorialStudentRegistrations($pdo, (int)($user['id'] ?? 0)))) {
            return ['reason' => 'passed_tutorial', 'icon' => '🎓', 'title' => 'Anda Sudah Lulus Tutorial',
                'message' => 'Anda telah dinyatakan lulus Tutorial LPPAI sehingga tidak perlu mendaftar lagi.',
                'link' => '/tutorial-info.php', 'label' => 'Lihat Info Tutorial'];
        }
    } catch (Throwable $error) {
        error_log('tutorialRegulerRegistrationBlock: ' . $error->getMessage());
    }
    return null;
}

function studentHasActiveTutorialRegistration(PDO $pdo, ?array $user): bool {
    if (!$user || ($user['role'] ?? '') !== 'mahasiswa' || (int)($user['id'] ?? 0) < 1) return false;
    try {
        $periods = $pdo->query("SELECT * FROM master_gelombang WHERE status = 'aktif' ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
        if (!$periods) return false;
        $stmt = $pdo->prepare('SELECT tr.*, tc.gelombang AS class_gelombang, tc.semester AS class_semester
            FROM tutorial_registrations tr
            LEFT JOIN tutorial_classes tc ON tc.id = tr.tutorial_class_id
            WHERE tr.user_id = ? ORDER BY tr.id DESC');
        $stmt->execute([(int)$user['id']]);
        return tutorialRegistrationsActiveFor($stmt->fetchAll(PDO::FETCH_ASSOC), $periods);
    } catch (PDOException $error) {
        error_log('Tutorial membership lookup unavailable: ' . $error->getMessage());
    }
    return false;
}

/**
 * Seluruh mahasiswa peserta tutorial aktif (aturan sama dengan studentHasActiveTutorialRegistration),
 * diambil dengan 2 query. @return array<int, array{id:int,nama_lengkap:string,nim:string,program_studi:string,jenis_program:string}>
 */
function tutorialActiveParticipants(PDO $pdo): array {
    $periods = $pdo->query("SELECT * FROM master_gelombang WHERE status = 'aktif' ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
    if (!$periods) return [];
    $rows = $pdo->query("SELECT tr.*, tc.gelombang AS class_gelombang, tc.semester AS class_semester,
            u.nama_lengkap AS u_nama, u.nim AS u_nim, u.program_studi AS u_prodi, u.jenis_program AS u_jenis
        FROM tutorial_registrations tr
        JOIN users u ON u.id = tr.user_id AND u.role = 'mahasiswa'
        LEFT JOIN tutorial_classes tc ON tc.id = tr.tutorial_class_id
        ORDER BY tr.user_id ASC, tr.id DESC")->fetchAll(PDO::FETCH_ASSOC);
    $byUser = [];
    foreach ($rows as $r) $byUser[(int)$r['user_id']][] = $r;
    $out = [];
    foreach ($byUser as $uid => $regs) {
        if (!tutorialRegistrationsActiveFor($regs, $periods)) continue;
        $u = $regs[0];
        $out[] = ['id' => $uid, 'nama_lengkap' => (string)$u['u_nama'], 'nim' => (string)($u['u_nim'] ?? ''),
            'program_studi' => trim((string)($u['u_prodi'] ?? '')), 'jenis_program' => (string)($u['u_jenis'] ?? '')];
    }
    return $out;
}

function tutorialRegistrationIsPretes(array $registration): bool {
    return strtolower(trim((string)($registration['tipe_nilai'] ?? ''))) === 'pretest';
}

if (!function_exists('studentHasTutorialRegistration')) {
    /**
     * Cek apakah mahasiswa terdaftar pada program tutorial (baik periode/status aktif maupun non-aktif).
     * Abaikan hasil sinkronisasi Pretes, lalu gunakan status pendaftaran Tutorial terbaru.
     *
     * @param PDO $pdo
     * @param array|null $user
     * @return bool
     */
    function studentHasTutorialRegistration(PDO $pdo, ?array $user): bool {
        if (!$user || ($user['role'] ?? '') !== 'mahasiswa' || (int)($user['id'] ?? 0) < 1) {
            return false;
        }
        try {
            $stmt = $pdo->prepare("
                SELECT * FROM tutorial_registrations
                WHERE user_id = ?
                ORDER BY id DESC
            ");
            $stmt->execute([(int)$user['id']]);
            while ($registration = $stmt->fetch(PDO::FETCH_ASSOC)) {
                if (tutorialRegistrationIsPretes($registration)) {
                    continue;
                }
                return strtolower(trim((string)$registration['status'])) !== 'mengundurkan_diri';
            }
        } catch (Throwable $error) {
            error_log('studentHasTutorialRegistration error: ' . $error->getMessage());
        }
        return false;
    }
}

if (!function_exists('tutorialRegistrationPeriodOpen')) {
    /**
     * Mengembalikan true jika pendaftaran Tutorial Reguler benar-benar dibuka: ada gelombang aktif
     * yang belum di-plotting DAN pengumuman pendaftaran gelombang itu aktif (halaman pendaftaran
     * menolak pendaftaran tanpa pengumuman aktif).
     */
    function tutorialRegistrationPeriodOpen(PDO $pdo): bool {
        try {
            $activeGel = $pdo->query("SELECT * FROM master_gelombang WHERE status = 'aktif' ORDER BY created_at DESC, id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            if (!$activeGel) {
                return false;
            }
            require_once __DIR__ . '/tutorial-registration.php';
            if (tutorialRegistrationHasPlotting($pdo, $activeGel)) {
                return false;
            }
            $stmt = $pdo->prepare("SELECT 1 FROM announcements WHERE tipe = ? AND is_active = 1 LIMIT 1");
            $stmt->execute(['pendaftaran_' . trim((string)($activeGel['gelombang'] ?? ''))]);
            return (bool)$stmt->fetchColumn();
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('studentCanAccessCertificateScan')) {
    /**
     * Halaman pengambilan sertifikat hanya tersedia setelah mahasiswa dinyatakan lulus
     * (pengumuman kelulusan Tutorial Reguler, RPL, atau Pretes).
     */
    function studentCanAccessCertificateScan(PDO $pdo, ?array $user): bool {
        if (!$user || ($user['role'] ?? '') !== 'mahasiswa' || (int)($user['id'] ?? 0) < 1) {
            return false;
        }
        $userId = (int)$user['id'];
        try {
            $stTut = $pdo->prepare("SELECT 1 FROM tutorial_registrations WHERE user_id = ? AND (LOWER(TRIM(COALESCE(status, ''))) = 'lulus' OR (nomor_sertifikat IS NOT NULL AND TRIM(nomor_sertifikat) != '')) LIMIT 1");
            $stTut->execute([$userId]);
            if ($stTut->fetchColumn()) {
                return true;
            }
        } catch (Throwable $e) {
            // Abaikan jika tabel belum tersedia
        }

        if (function_exists('isUserLulusPretes') && isUserLulusPretes($pdo, $userId)) {
            return true;
        }
        if (function_exists('tutorialRplIsUserLulus') && tutorialRplIsUserLulus($pdo, $userId)) {
            return true;
        }
        return false;
    }
}

