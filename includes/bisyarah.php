<?php

function ensureBisyarah(PDO $db): void
{
    $db->exec("CREATE TABLE IF NOT EXISTS keuangan_bisyarah (
        id INT AUTO_INCREMENT PRIMARY KEY,
        penerima VARCHAR(150) NOT NULL, kegiatan VARCHAR(180) NOT NULL,
        tanggal DATE NOT NULL, sumber VARCHAR(80) NOT NULL,
        kelas INT NOT NULL DEFAULT 1,
        hadir INT NOT NULL, mahasiswa INT NOT NULL,
        tarif_hadir BIGINT NOT NULL, tarif_mahasiswa BIGINT NOT NULL,
        k1_nama VARCHAR(80) NOT NULL DEFAULT 'Koreksi Soal',
        k2_nama VARCHAR(80) NOT NULL DEFAULT 'Konsumsi tes',
        k2_kelas INT NOT NULL DEFAULT 0,
        k2_hari INT NOT NULL DEFAULT 0,
        k2_tarif BIGINT NOT NULL DEFAULT 0,
        k3_nama VARCHAR(80) NOT NULL DEFAULT 'Tutorial',
        k3_kelas INT NOT NULL DEFAULT 0,
        k3_hari INT NOT NULL DEFAULT 0,
        k3_tarif BIGINT NOT NULL DEFAULT 0,
        transaksi_id INT UNIQUE, dibuat TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE (penerima, sumber, kegiatan, tanggal),
        FOREIGN KEY (transaksi_id) REFERENCES keuangan_transaksi(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $extras = [
            'kelas' => "INT NOT NULL DEFAULT 1 AFTER sumber",
            'k1_nama' => "VARCHAR(80) NOT NULL DEFAULT 'Koreksi Soal' AFTER tarif_mahasiswa",
            'k2_nama' => "VARCHAR(80) NOT NULL DEFAULT 'Konsumsi tes' AFTER k1_nama",
            'k2_kelas' => "INT NOT NULL DEFAULT 0 AFTER k2_nama",
            'k2_hari' => "INT NOT NULL DEFAULT 0 AFTER k2_kelas",
            'k2_tarif' => "BIGINT NOT NULL DEFAULT 0 AFTER k2_hari",
            'k3_nama' => "VARCHAR(80) NOT NULL DEFAULT 'Tutorial' AFTER k2_tarif",
            'k3_kelas' => "INT NOT NULL DEFAULT 0 AFTER k3_nama",
            'k3_hari' => "INT NOT NULL DEFAULT 0 AFTER k3_kelas",
            'k3_tarif' => "BIGINT NOT NULL DEFAULT 0 AFTER k3_hari",
        ];
        foreach ($extras as $col => $def) {
            if (!$db->query("SHOW COLUMNS FROM keuangan_bisyarah LIKE '$col'")->fetch()) {
                $db->exec("ALTER TABLE keuangan_bisyarah ADD COLUMN $col $def");
            }
        }
    }
}

function bisyarahActiveTutorialClassIds(PDO $db): ?array
{
    $helper = __DIR__ . '/tutorial-scheduled-lecturers.php';
    if (!file_exists($helper)) {
        return null;
    }
    require_once $helper;
    try {
        $period = tutorialActiveSchedulePeriod($db);
        if (!$period) {
            return [];
        }
        $classes = tutorialScheduledLecturerClasses($db, $period);
        return array_map(static fn($c) => (int)$c['id'], $classes);
    } catch (PDOException $e) {
        return null;
    }
}

function bisyarahRawSessions(PDO $db): array
{
    $rows = [];
    $activeIds = bisyarahActiveTutorialClassIds($db);
    $queries = [];
    if ($activeIds === null || count($activeIds) > 0) {
        $tutFilter = $activeIds !== null ? ' AND c.id IN (' . implode(',', array_map('intval', $activeIds)) . ')' : '';
        $queries['Tutorial'] = "SELECT c.id AS class_id, c.nama_kelas AS nama, c.dosen_pengampu AS petugas,
            a.pertemuan_ke AS sesi, MIN(DATE(a.tanggal)) AS tanggal, COUNT(DISTINCT a.user_id) AS jumlah
            FROM tutorial_attendance a JOIN tutorial_classes c ON c.id=a.tutorial_class_id
            WHERE LOWER(TRIM(a.status_hadir))='hadir'$tutFilter
            GROUP BY c.id,c.nama_kelas,c.dosen_pengampu,a.pertemuan_ke ORDER BY tanggal DESC";
    }
    $queries['Pretes'] = "SELECT s.id AS class_id, s.ruangan AS nama, s.penguji AS petugas,
        DATE(r.attended_at) AS sesi, DATE(r.attended_at) AS tanggal, COUNT(DISTINCT r.registration_id) AS jumlah
        FROM pretes_attendance_records r JOIN pretes_attendance_sessions s ON s.id=r.session_id
        GROUP BY s.id,s.ruangan,s.penguji,DATE(r.attended_at) ORDER BY tanggal DESC";
    foreach ($queries as $type => $sql) {
        try {
            foreach ($db->query($sql) as $row) {
                $rows[] = [
                    'type' => $type,
                    'class_id' => (string)$row['class_id'],
                    'nama' => (string)$row['nama'],
                    'petugas' => (string)$row['petugas'],
                    'sesi' => (string)$row['sesi'],
                    'tanggal' => (string)$row['tanggal'],
                    'jumlah' => (int)$row['jumlah'],
                ];
            }
        } catch (PDOException $e) {
            error_log("Presensi Bisyarah $type: " . $e->getMessage());
        }
    }
    return $rows;
}

function bisyarahSessions(PDO $db): array
{
    $sessions = [];
    foreach (bisyarahRawSessions($db) as $row) {
        $type = $row['type'];
        $key = "$type-{$row['class_id']}-{$row['sesi']}";
        $label = "$type {$row['nama']}" . ($type === 'Tutorial' ? " · Pertemuan {$row['sesi']}" : " · Sesi {$row['class_id']}");
        $sessions[$key] = [
            'kegiatan' => mb_substr($label, 0, 180),
            'tanggal' => $row['tanggal'],
            'mahasiswa' => $row['jumlah'],
            'petugas' => $row['petugas'],
        ];
    }
    return $sessions;
}

function bisyarahTutorialPassedWhere(): string
{
    return "COALESCE(tr.nilai_thaharah, 0) >= 70
          AND COALESCE(tr.nilai_shalat, 0) >= 70
          AND COALESCE(tr.nilai_surat_pendek, 0) >= 70
          AND COALESCE(tr.nilai_amaliyah, 0) >= 70
          AND COALESCE(tr.nilai_jenazah, 0) >= 70
          AND (
              COALESCE(tr.nilai_ujian_tulis, 0) >= 70
              OR EXISTS (
                  SELECT 1 FROM tutorial_rpl_cbt_attempts a
                  WHERE a.user_id = tr.user_id
                    AND a.submitted_at IS NOT NULL
                    AND (a.correct_count * 100.0 / CASE WHEN a.total_questions > 0 THEN a.total_questions ELSE 1 END) >= 70
              )
          )";
}

function bisyarahClassStudentCounts(PDO $db): array
{
    $counts = [];
    $activeIds = bisyarahActiveTutorialClassIds($db);
    if ($activeIds === null || count($activeIds) > 0) {
        $tutTrFilter = $activeIds !== null ? ' AND tr.tutorial_class_id IN (' . implode(',', array_map('intval', $activeIds)) . ')' : '';
        $tutAttFilter = $activeIds !== null ? ' AND a.tutorial_class_id IN (' . implode(',', array_map('intval', $activeIds)) . ')' : '';
        try {
            $sql = "SELECT tr.tutorial_class_id AS class_id, COUNT(DISTINCT tr.user_id) AS jumlah
                FROM tutorial_registrations tr
                WHERE " . bisyarahTutorialPassedWhere() . "$tutTrFilter
                GROUP BY tr.tutorial_class_id";
            foreach ($db->query($sql) as $row) {
                $counts["Tutorial-{$row['class_id']}"] = (int)$row['jumlah'];
            }
            if ($activeIds !== null) {
                foreach ($activeIds as $cid) {
                    $counts["Tutorial-$cid"] ??= 0;
                }
            }
        } catch (PDOException $e) {
            try {
                $sql = "SELECT a.tutorial_class_id AS class_id, COUNT(DISTINCT a.user_id) AS jumlah
                    FROM tutorial_attendance a
                    WHERE LOWER(TRIM(a.status_hadir))='hadir'$tutAttFilter
                    GROUP BY a.tutorial_class_id";
                foreach ($db->query($sql) as $row) {
                    $counts["Tutorial-{$row['class_id']}"] = (int)$row['jumlah'];
                }
            } catch (PDOException $e2) {
                error_log("Peserta Bisyarah Tutorial: " . $e2->getMessage());
            }
        }
    }
    try {
        $sql = "SELECT r.session_id AS class_id, COUNT(DISTINCT r.registration_id) AS jumlah
            FROM pretes_attendance_records r
            GROUP BY r.session_id";
        foreach ($db->query($sql) as $row) {
            $counts["Pretes-{$row['class_id']}"] = (int)$row['jumlah'];
        }
    } catch (PDOException $e) {
        error_log("Peserta Bisyarah Pretes: " . $e->getMessage());
    }
    return $counts;
}

function bisyarahTutorialPassedCount(PDO $db): ?int
{
    $activeIds = bisyarahActiveTutorialClassIds($db);
    $classFilter = '';
    if ($activeIds !== null) {
        if ($activeIds === []) {
            return 0;
        }
        $classFilter = ' AND tr.tutorial_class_id IN (' . implode(',', array_map('intval', $activeIds)) . ')';
    }
    try {
        $sql = "SELECT COUNT(DISTINCT tr.user_id)
            FROM tutorial_registrations tr
            WHERE " . bisyarahTutorialPassedWhere() . "$classFilter";
        return (int)$db->query($sql)->fetchColumn();
    } catch (PDOException $e) {
        return null;
    }
}

function bisyarahSplitPetugas(string $raw): array
{
    $names = [];
    foreach (explode('|||', $raw) as $part) {
        $clean = trim($part);
        if ($clean !== '' && !in_array($clean, $names, true)) {
            $names[] = $clean;
        }
    }
    return $names ?: ['Belum ditentukan'];
}

function bisyarahReleaseCatalog(PDO $db): array
{
    $raw = bisyarahRawSessions($db);
    $classCounts = bisyarahClassStudentCounts($db);
    $jenisMap = [];
    $kelasMap = [];

    foreach ($raw as $row) {
        $type = $row['type'];
        $classKey = "$type-{$row['class_id']}";
        $petugasList = bisyarahSplitPetugas($row['petugas']);

        if (!isset($jenisMap[$type])) {
            $jenisMap[$type] = [
                'key' => $type,
                'label' => $type,
                'tanggal' => $row['tanggal'],
                'dosen' => [],
            ];
        }
        if (strcmp($row['tanggal'], $jenisMap[$type]['tanggal']) > 0) {
            $jenisMap[$type]['tanggal'] = $row['tanggal'];
        }

        if (!isset($kelasMap[$classKey])) {
            $kelasMap[$classKey] = [
                'key' => $classKey,
                'type' => $type,
                'label' => "$type · {$row['nama']}",
                'tanggal' => $row['tanggal'],
                'dosen' => [],
            ];
        }
        if (strcmp($row['tanggal'], $kelasMap[$classKey]['tanggal']) > 0) {
            $kelasMap[$classKey]['tanggal'] = $row['tanggal'];
        }

        foreach ($petugasList as $dosen) {
            foreach ([&$jenisMap[$type]['dosen'], &$kelasMap[$classKey]['dosen']] as &$bucket) {
                if (!isset($bucket[$dosen])) {
                    $bucket[$dosen] = [
                        'penerima' => mb_substr($dosen, 0, 150),
                        'hadir' => 0,
                        'kelas_set' => [],
                        'mahasiswa' => 0,
                        'tanggal' => $row['tanggal'],
                    ];
                }
                $bucket[$dosen]['hadir']++;
                if (!isset($bucket[$dosen]['kelas_set'][$classKey])) {
                    $bucket[$dosen]['kelas_set'][$classKey] = true;
                    $bucket[$dosen]['mahasiswa'] += ($classCounts[$classKey] ?? 0);
                }
                if (strcmp($row['tanggal'], $bucket[$dosen]['tanggal']) > 0) {
                    $bucket[$dosen]['tanggal'] = $row['tanggal'];
                }
            }
            unset($bucket);
        }
    }

    $finalize = static function (array $groups, string $prefix) use ($classCounts): array {
        $out = [];
        foreach ($groups as $key => $g) {
            $rows = [];
            $totalHadir = 0;
            $totalMhs = 0;
            $kelasSet = [];
            foreach ($g['dosen'] as $d) {
                $kelasCount = count($d['kelas_set']);
                $rows[] = [
                    'penerima' => $d['penerima'],
                    'hadir' => $d['hadir'],
                    'kelas' => $kelasCount,
                    'mahasiswa' => $d['mahasiswa'],
                    'tanggal' => $d['tanggal'],
                ];
                $totalHadir += $d['hadir'];
                $kelasSet += $d['kelas_set'];
            }
            foreach (array_keys($kelasSet) as $ck) {
                $totalMhs += ($classCounts[$ck] ?? 0);
            }
            usort($rows, static fn($a, $b) => strcmp($a['penerima'], $b['penerima']));
            $out[$key] = [
                'key' => $key,
                'sumber' => "$prefix-$key",
                'type' => $g['type'] ?? $key,
                'label' => $g['label'],
                'tanggal' => $g['tanggal'],
                'jumlah_dosen' => count($rows),
                'jumlah_kelas' => count($kelasSet),
                'jumlah_hadir' => $totalHadir,
                'jumlah_mahasiswa' => $totalMhs,
                'rows' => $rows,
            ];
        }
        return $out;
    };

    $jenisOut = $finalize($jenisMap, 'Jenis');

    // Tambahkan Tutorial RPL dari tutorial_rpl_classes + tutorial_rpl_registrations
    try {
        $rplRows = $db->query("SELECT c.dosen_nama AS penerima,
                COUNT(DISTINCT c.id) AS kelas,
                COUNT(DISTINCT r.user_id) AS mahasiswa,
                MAX(DATE(COALESCE(r.registered_at, c.created_at))) AS tanggal
            FROM tutorial_rpl_classes c
            LEFT JOIN tutorial_rpl_registrations r ON r.schedule_id = c.id
            WHERE c.is_active = 1 AND TRIM(COALESCE(c.dosen_nama, '')) <> ''
            GROUP BY c.dosen_nama
            ORDER BY c.dosen_nama")->fetchAll(PDO::FETCH_ASSOC);
        if ($rplRows) {
            $rows = [];
            $totH = $totK = $totM = 0;
            $maxDate = '';
            foreach ($rplRows as $r) {
                $k = max(1, (int)$r['kelas']);
                $m = (int)$r['mahasiswa'];
                $rows[] = [
                    'penerima' => mb_substr(trim($r['penerima']), 0, 150),
                    'hadir' => $k,
                    'kelas' => $k,
                    'mahasiswa' => $m,
                    'tanggal' => (string)$r['tanggal'],
                ];
                $totH += $k; $totK += $k; $totM += $m;
                if (strcmp((string)$r['tanggal'], $maxDate) > 0) $maxDate = (string)$r['tanggal'];
            }
            $jenisOut['Tutorial RPL'] = [
                'key' => 'Tutorial RPL',
                'sumber' => 'Jenis-Tutorial RPL',
                'type' => 'Tutorial RPL',
                'label' => 'Tutorial RPL',
                'tanggal' => $maxDate ?: date('Y-m-d'),
                'jumlah_dosen' => count($rows),
                'jumlah_kelas' => $totK,
                'jumlah_hadir' => $totH,
                'jumlah_mahasiswa' => $totM,
                'rows' => $rows,
            ];
        }
    } catch (PDOException $e) {
        // Abaikan jika tabel Tutorial RPL belum ada
    }

    // Tambahkan Pretes & Pretes RPL dari pretes_registrations jika belum ada dari pretes_attendance_records
    foreach ([
        'Pretes' => "COALESCE(periode, '') NOT LIKE '%RPL%'",
        'Pretes RPL' => "COALESCE(periode, '') LIKE '%RPL%'",
    ] as $pKey => $pWhere) {
        if (isset($jenisOut[$pKey])) continue;
        try {
            $pRows = $db->query("SELECT dosen_penguji AS penerima,
                    COUNT(DISTINCT NULLIF(TRIM(COALESCE(hari_pilihan, '')), '')) AS hari,
                    COUNT(DISTINCT NULLIF(TRIM(COALESCE(ruangan, '')), '')) AS kelas,
                    COUNT(DISTINCT user_id) AS mahasiswa,
                    MAX(DATE(tanggal_daftar)) AS tanggal
                FROM pretes_registrations
                WHERE $pWhere AND TRIM(COALESCE(dosen_penguji, '')) <> ''
                GROUP BY dosen_penguji
                ORDER BY dosen_penguji")->fetchAll(PDO::FETCH_ASSOC);
            if ($pRows) {
                $rows = [];
                $totH = $totK = $totM = 0;
                $maxDate = '';
                foreach ($pRows as $r) {
                    $h = max(1, (int)$r['hari']);
                    $k = max(1, (int)$r['kelas']);
                    $m = (int)$r['mahasiswa'];
                    $rows[] = [
                        'penerima' => mb_substr(trim($r['penerima']), 0, 150),
                        'hadir' => $h,
                        'kelas' => $k,
                        'mahasiswa' => $m,
                        'tanggal' => (string)$r['tanggal'],
                    ];
                    $totH += $h; $totK += $k; $totM += $m;
                    if (strcmp((string)$r['tanggal'], $maxDate) > 0) $maxDate = (string)$r['tanggal'];
                }
                $jenisOut[$pKey] = [
                    'key' => $pKey,
                    'sumber' => "Jenis-$pKey",
                    'type' => $pKey,
                    'label' => $pKey,
                    'tanggal' => $maxDate ?: date('Y-m-d'),
                    'jumlah_dosen' => count($rows),
                    'jumlah_kelas' => $totK,
                    'jumlah_hadir' => $totH,
                    'jumlah_mahasiswa' => $totM,
                    'rows' => $rows,
                ];
            }
        } catch (PDOException $e) {
            // Abaikan jika tabel pretes_registrations belum ada
        }
    }

    return [
        'jenis' => $jenisOut,
        'kelas' => $finalize($kelasMap, 'Kelas'),
    ];
}

function bisyarahIsThreeComponent(array $row): bool
{
    return (int)($row['k2_tarif'] ?? 0) > 0
        || (int)($row['k3_tarif'] ?? 0) > 0
        || (int)($row['k2_hari'] ?? 0) > 0
        || (int)($row['k3_hari'] ?? 0) > 0
        || (int)($row['k2_kelas'] ?? 0) > 0
        || (int)($row['k3_kelas'] ?? 0) > 0;
}

function bisyarahTotal(array $data): int
{
    if (bisyarahIsThreeComponent($data)) {
        $fields = [
            'mahasiswa' => [0, 100000],
            'tarif_mahasiswa' => [0, 9999999999999],
            'k2_kelas' => [0, 100000],
            'k2_hari' => [0, 100000],
            'k2_tarif' => [0, 9999999999999],
            'k3_kelas' => [0, 100000],
            'k3_hari' => [0, 100000],
            'k3_tarif' => [0, 9999999999999],
        ];
        foreach ($fields as $field => [$min, $max]) {
            $val = $data[$field] ?? 0;
            if (filter_var($val, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]) === false) {
                throw new InvalidArgumentException('Periksa jumlah dan nominal komponen bisyarah. Gunakan bilangan bulat.');
            }
        }
        $total = ((int)($data['mahasiswa'] ?? 0) * (int)($data['tarif_mahasiswa'] ?? 0))
            + ((int)($data['k2_hari'] ?? 0) * (int)($data['k2_tarif'] ?? 0))
            + ((int)($data['k3_hari'] ?? 0) * (int)($data['k3_tarif'] ?? 0));
        if ($total < 1 || $total > 9999999999999) {
            throw new InvalidArgumentException('Total honor harus antara Rp 1 dan Rp 9.999.999.999.999.');
        }
        return $total;
    }

    foreach (['hadir', 'mahasiswa', 'tarif_hadir', 'tarif_mahasiswa'] as $field) {
        $max = str_starts_with($field, 'tarif') ? 9999999999999 : 100000;
        if (filter_var($data[$field] ?? null, FILTER_VALIDATE_INT, ['options' => [
            'min_range' => $field === 'hadir' ? 1 : 0, 'max_range' => $max,
        ]]) === false) {
            throw new InvalidArgumentException('Periksa jumlah kehadiran dan tarif. Gunakan bilangan bulat tanpa pemisah.');
        }
    }
    if (isset($data['kelas']) && filter_var($data['kelas'], FILTER_VALIDATE_INT, ['options' => [
        'min_range' => 1, 'max_range' => 100000,
    ]]) === false) {
        throw new InvalidArgumentException('Jumlah kelas harus bilangan bulat minimal 1.');
    }
    $total = $data['hadir'] * $data['tarif_hadir'] + $data['mahasiswa'] * $data['tarif_mahasiswa'];
    if ($total < 1 || $total > 9999999999999) {
        throw new InvalidArgumentException('Total honor harus antara Rp 1 dan Rp 9.999.999.999.999.');
    }
    return $total;
}

function bisyarahSave(PDO $db, array $data, array $sessions): void
{
    $source = $data['sumber'] ?? 'manual';
    $name = trim($data['penerima'] ?? '');
    $activity = trim($data['kegiatan'] ?? '');
    $date = $data['tanggal'] ?? '';
    $kelas = isset($data['kelas']) ? (int)$data['kelas'] : 1;
    if ($name === '' || mb_strlen($name) > 150 || $activity === '' || mb_strlen($activity) > 180
        || !preg_match('/^([1-9]\d{3})-(\d{2})-(\d{2})$/D', $date, $parts)
        || !checkdate($parts[2], $parts[3], $parts[1])) {
        throw new InvalidArgumentException('Lengkapi penerima, kegiatan dan tanggal yang valid.');
    }

    if (bisyarahIsThreeComponent($data)) {
        bisyarahTotal($data);
        $k1Nama = mb_substr(trim((string)($data['k1_nama'] ?? 'Koreksi Soal')) ?: 'Koreksi Soal', 0, 80);
        $k2Nama = mb_substr(trim((string)($data['k2_nama'] ?? 'Konsumsi tes')) ?: 'Konsumsi tes', 0, 80);
        $k3Nama = mb_substr(trim((string)($data['k3_nama'] ?? 'Tutorial')) ?: 'Tutorial', 0, 80);
        $k2Kelas = (int)($data['k2_kelas'] ?? 0);
        $k2Hari = (int)($data['k2_hari'] ?? 0);
        $k2Tarif = (int)($data['k2_tarif'] ?? 0);
        $k3Kelas = (int)($data['k3_kelas'] ?? 0);
        $k3Hari = (int)($data['k3_hari'] ?? 0);
        $k3Tarif = (int)($data['k3_tarif'] ?? 0);
        $hadirCompat = max(1, $k3Hari ?: $k2Hari);
        $kelasCompat = max(1, $k3Kelas ?: $k2Kelas);

        $stmt = $db->prepare('INSERT INTO keuangan_bisyarah
            (penerima,kegiatan,tanggal,sumber,kelas,hadir,mahasiswa,tarif_hadir,tarif_mahasiswa,
             k1_nama,k2_nama,k2_kelas,k2_hari,k2_tarif,k3_nama,k3_kelas,k3_hari,k3_tarif)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $stmt->execute([
            $name, $activity, $date, $source, $kelasCompat, $hadirCompat, (int)($data['mahasiswa'] ?? 0),
            $k3Tarif, (int)($data['tarif_mahasiswa'] ?? 0),
            $k1Nama, $k2Nama, $k2Kelas, $k2Hari, $k2Tarif, $k3Nama, $k3Kelas, $k3Hari, $k3Tarif,
        ]);
        return;
    }

    bisyarahTotal(['kelas' => $kelas] + $data);
    if ($source !== 'manual') {
        $session = $sessions[$source] ?? null;
        if (!$session || $session['mahasiswa'] !== (int)$data['mahasiswa'] || $session['kegiatan'] !== $activity
            || $session['tanggal'] !== $date || (int)$data['hadir'] !== 1) {
            throw new InvalidArgumentException('Presensi berubah atau tidak sesuai. Muat ulang dan pilih kembali sesi.');
        }
    }
    $stmt = $db->prepare('INSERT INTO keuangan_bisyarah
        (penerima,kegiatan,tanggal,sumber,kelas,hadir,mahasiswa,tarif_hadir,tarif_mahasiswa) VALUES (?,?,?,?,?,?,?,?,?)');
    $stmt->execute([$name,$activity,$date,$source,$kelas,$data['hadir'],$data['mahasiswa'],$data['tarif_hadir'],$data['tarif_mahasiswa']]);
}

function bisyarahRelease(PDO $db, string $mode, string $target, int $tarifHadir, int $tarifMahasiswa): array
{
    $catalog = bisyarahReleaseCatalog($db);
    $group = $catalog[$mode][$target] ?? null;
    if (!$group || empty($group['rows'])) {
        throw new InvalidArgumentException('Kegiatan tidak ditemukan atau belum memiliki data kehadiran.');
    }
    $sumber = $group['sumber'];
    $kegiatan = mb_substr($group['label'], 0, 180);

    $find = $db->prepare('SELECT id, transaksi_id FROM keuangan_bisyarah WHERE penerima=? AND sumber=? AND kegiatan=? AND tanggal=?');
    $insert = $db->prepare('INSERT INTO keuangan_bisyarah
        (penerima,kegiatan,tanggal,sumber,kelas,hadir,mahasiswa,tarif_hadir,tarif_mahasiswa) VALUES (?,?,?,?,?,?,?,?,?)');
    $update = $db->prepare('UPDATE keuangan_bisyarah
        SET kelas=?, hadir=?, mahasiswa=?, tarif_hadir=?, tarif_mahasiswa=? WHERE id=? AND transaksi_id IS NULL');

    $created = 0;
    $updated = 0;
    $skipped = 0;

    $db->beginTransaction();
    try {
        foreach ($group['rows'] as $row) {
            bisyarahTotal([
                'kelas' => $row['kelas'],
                'hadir' => $row['hadir'],
                'mahasiswa' => $row['mahasiswa'],
                'tarif_hadir' => $tarifHadir,
                'tarif_mahasiswa' => $tarifMahasiswa,
            ]);
            $find->execute([$row['penerima'], $sumber, $kegiatan, $row['tanggal']]);
            $existing = $find->fetch(PDO::FETCH_ASSOC);
            if ($existing) {
                if ($existing['transaksi_id']) {
                    $skipped++;
                } else {
                    $update->execute([
                        $row['kelas'],
                        $row['hadir'],
                        $row['mahasiswa'],
                        $tarifHadir,
                        $tarifMahasiswa,
                        $existing['id'],
                    ]);
                    $updated++;
                }
            } else {
                $insert->execute([
                    $row['penerima'],
                    $kegiatan,
                    $row['tanggal'],
                    $sumber,
                    $row['kelas'],
                    $row['hadir'],
                    $row['mahasiswa'],
                    $tarifHadir,
                    $tarifMahasiswa,
                ]);
                $created++;
            }
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }

    return ['created' => $created, 'updated' => $updated, 'skipped' => $skipped, 'label' => $kegiatan];
}

function bisyarahReleaseScheme(PDO $db, array $cfg): array
{
    $sourceType = (string)($cfg['source_type'] ?? '');
    $kegiatan = mb_substr(trim((string)($cfg['kegiatan'] ?? '')), 0, 180);
    $tanggal = (string)($cfg['tanggal'] ?? '');
    if ($kegiatan === '' || !preg_match('/^([1-9]\d{3})-(\d{2})-(\d{2})$/D', $tanggal, $parts)
        || !checkdate($parts[2], $parts[3], $parts[1])) {
        throw new InvalidArgumentException('Lengkapi nama kegiatan dan tanggal yang valid.');
    }

    $k1Nama = mb_substr(trim((string)($cfg['k1_nama'] ?? 'Koreksi Soal')) ?: 'Koreksi Soal', 0, 80);
    $k2Nama = mb_substr(trim((string)($cfg['k2_nama'] ?? 'Konsumsi tes')) ?: 'Konsumsi tes', 0, 80);
    $k3Nama = mb_substr(trim((string)($cfg['k3_nama'] ?? 'Tutorial')) ?: 'Tutorial', 0, 80);
    $k1Tarif = (int)($cfg['k1_tarif'] ?? 0);
    $k2Tarif = (int)($cfg['k2_tarif'] ?? 0);
    $k3Tarif = (int)($cfg['k3_tarif'] ?? 0);
    $k2DefaultHari = max(0, (int)($cfg['k2_default_hari'] ?? 0));
    $includeInputNilai = !empty($cfg['include_input_nilai']);
    $inputNilaiNama = mb_substr(trim((string)($cfg['input_nilai_nama'] ?? 'ZAINUL UMAMI, S.Pd.I (Input Nilai)')) ?: 'Input Nilai', 0, 150);

    $catalog = bisyarahReleaseCatalog($db);
    $group = $catalog['jenis'][$sourceType] ?? null;
    if (!$group || empty($group['rows'])) {
        throw new InvalidArgumentException('Sumber presensi tidak ditemukan atau belum memiliki data kehadiran.');
    }

    $sumber = "Skema-$sourceType";
    $rowsToSave = [];
    $sumMhs = 0;

    foreach ($group['rows'] as $row) {
        $sumMhs += (int)$row['mahasiswa'];
        $isPretes = str_starts_with($sourceType, 'Pretes');
        $k2Hari = $isPretes ? (int)$row['hadir'] : ($k2DefaultHari > 0 ? $k2DefaultHari : (int)$row['hadir']);
        $k3Hari = (int)$row['hadir'];
        $rowsToSave[] = [
            'penerima' => $row['penerima'],
            'mahasiswa' => (int)$row['mahasiswa'],
            'k2_kelas' => (int)$row['kelas'],
            'k2_hari' => $k2Hari,
            'k3_kelas' => (int)$row['kelas'],
            'k3_hari' => $k3Hari,
        ];
    }

    $inputNilaiMhs = $sourceType === 'Tutorial' ? (bisyarahTutorialPassedCount($db) ?? $sumMhs) : $sumMhs;
    if ($includeInputNilai && $inputNilaiMhs > 0 && $k1Tarif > 0) {
        $rowsToSave[] = [
            'penerima' => $inputNilaiNama,
            'mahasiswa' => $inputNilaiMhs,
            'k2_kelas' => 0,
            'k2_hari' => 0,
            'k3_kelas' => 0,
            'k3_hari' => 0,
        ];
    }

    $find = $db->prepare('SELECT id, transaksi_id FROM keuangan_bisyarah WHERE penerima=? AND sumber=? AND kegiatan=? AND tanggal=?');
    $insert = $db->prepare('INSERT INTO keuangan_bisyarah
        (penerima,kegiatan,tanggal,sumber,kelas,hadir,mahasiswa,tarif_hadir,tarif_mahasiswa,
         k1_nama,k2_nama,k2_kelas,k2_hari,k2_tarif,k3_nama,k3_kelas,k3_hari,k3_tarif)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $update = $db->prepare('UPDATE keuangan_bisyarah
        SET kelas=?, hadir=?, mahasiswa=?, tarif_hadir=?, tarif_mahasiswa=?,
            k1_nama=?, k2_nama=?, k2_kelas=?, k2_hari=?, k2_tarif=?,
            k3_nama=?, k3_kelas=?, k3_hari=?, k3_tarif=?
        WHERE id=? AND transaksi_id IS NULL');

    $created = $updated = $skipped = 0;
    $db->beginTransaction();
    try {
        foreach ($rowsToSave as $r) {
            $payload = [
                'mahasiswa' => $r['mahasiswa'],
                'tarif_mahasiswa' => $k1Tarif,
                'k2_kelas' => $r['k2_kelas'],
                'k2_hari' => $r['k2_hari'],
                'k2_tarif' => $k2Tarif,
                'k3_kelas' => $r['k3_kelas'],
                'k3_hari' => $r['k3_hari'],
                'k3_tarif' => $k3Tarif,
            ];
            bisyarahTotal($payload);
            $hadirCompat = max(1, $r['k3_hari'] ?: $r['k2_hari']);
            $kelasCompat = max(1, $r['k3_kelas'] ?: $r['k2_kelas']);

            $find->execute([$r['penerima'], $sumber, $kegiatan, $tanggal]);
            $existing = $find->fetch(PDO::FETCH_ASSOC);
            if ($existing) {
                if ($existing['transaksi_id']) {
                    $skipped++;
                } else {
                    $update->execute([
                        $kelasCompat, $hadirCompat, $r['mahasiswa'], $k3Tarif, $k1Tarif,
                        $k1Nama, $k2Nama, $r['k2_kelas'], $r['k2_hari'], $k2Tarif,
                        $k3Nama, $r['k3_kelas'], $r['k3_hari'], $k3Tarif,
                        $existing['id'],
                    ]);
                    $updated++;
                }
            } else {
                $insert->execute([
                    $r['penerima'], $kegiatan, $tanggal, $sumber,
                    $kelasCompat, $hadirCompat, $r['mahasiswa'], $k3Tarif, $k1Tarif,
                    $k1Nama, $k2Nama, $r['k2_kelas'], $r['k2_hari'], $k2Tarif,
                    $k3Nama, $r['k3_kelas'], $r['k3_hari'], $k3Tarif,
                ]);
                $created++;
            }
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }

    return ['created' => $created, 'updated' => $updated, 'skipped' => $skipped, 'label' => $kegiatan];
}

function bisyarahReleaseNonKurikulum(PDO $db, array $cfg): array
{
    $kegiatan = mb_substr(trim((string)($cfg['kegiatan'] ?? '')), 0, 180);
    $tanggal = (string)($cfg['tanggal'] ?? '');
    if ($kegiatan === '' || !preg_match('/^([1-9]\d{3})-(\d{2})-(\d{2})$/D', $tanggal, $parts)
        || !checkdate($parts[2], $parts[3], $parts[1])) {
        throw new InvalidArgumentException('Lengkapi nama kegiatan dan tanggal yang valid.');
    }

    $kompNama = mb_substr(trim((string)($cfg['komponen_nama'] ?? 'Honor Kegiatan')) ?: 'Honor Kegiatan', 0, 80);
    $jumlah = filter_var($cfg['jumlah'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]);
    $tarif = filter_var($cfg['tarif'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 9999999999999]]);
    if ($jumlah === false || $tarif === false) {
        throw new InvalidArgumentException('Jumlah dan nominal honor harus bilangan bulat minimal 1.');
    }

    $names = [];
    $selected = $cfg['penerima_pilih'] ?? [];
    if (is_array($selected)) {
        foreach ($selected as $n) {
            $clean = mb_substr(trim((string)$n), 0, 150);
            if ($clean !== '' && !in_array($clean, $names, true)) {
                $names[] = $clean;
            }
        }
    }
    $extra = (string)($cfg['penerima_tambahan'] ?? '');
    foreach (preg_split('/[\r\n,;]+/', $extra) ?: [] as $n) {
        $clean = mb_substr(trim($n), 0, 150);
        if ($clean !== '' && !in_array($clean, $names, true)) {
            $names[] = $clean;
        }
    }
    if (!$names) {
        throw new InvalidArgumentException('Pilih atau isi minimal satu nama penerima.');
    }

    $sumber = 'Non-Kurikulum';
    $find = $db->prepare('SELECT id, transaksi_id FROM keuangan_bisyarah WHERE penerima=? AND sumber=? AND kegiatan=? AND tanggal=?');
    $insert = $db->prepare('INSERT INTO keuangan_bisyarah
        (penerima,kegiatan,tanggal,sumber,kelas,hadir,mahasiswa,tarif_hadir,tarif_mahasiswa,
         k1_nama,k2_nama,k2_kelas,k2_hari,k2_tarif,k3_nama,k3_kelas,k3_hari,k3_tarif)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $update = $db->prepare('UPDATE keuangan_bisyarah
        SET kelas=?, hadir=?, mahasiswa=?, tarif_hadir=?, tarif_mahasiswa=?,
            k1_nama=?, k2_nama=?, k2_kelas=?, k2_hari=?, k2_tarif=?,
            k3_nama=?, k3_kelas=?, k3_hari=?, k3_tarif=?
        WHERE id=? AND transaksi_id IS NULL');

    $created = $updated = $skipped = 0;
    $db->beginTransaction();
    try {
        foreach ($names as $penerima) {
            $find->execute([$penerima, $sumber, $kegiatan, $tanggal]);
            $existing = $find->fetch(PDO::FETCH_ASSOC);
            if ($existing) {
                if ($existing['transaksi_id']) {
                    $skipped++;
                } else {
                    $update->execute([
                        1, $jumlah, 0, $tarif, 0,
                        '-', '-', 0, 0, 0,
                        $kompNama, 1, $jumlah, $tarif,
                        $existing['id'],
                    ]);
                    $updated++;
                }
            } else {
                $insert->execute([
                    $penerima, $kegiatan, $tanggal, $sumber,
                    1, $jumlah, 0, $tarif, 0,
                    '-', '-', 0, 0, 0,
                    $kompNama, 1, $jumlah, $tarif,
                ]);
                $created++;
            }
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }

    return ['created' => $created, 'updated' => $updated, 'skipped' => $skipped, 'label' => $kegiatan];
}

function bisyarahUpdateRow(PDO $db, int $id, array $data): void
{
    $stmt = $db->prepare('SELECT * FROM keuangan_bisyarah WHERE id=? AND transaksi_id IS NULL');
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        throw new InvalidArgumentException('Data tidak ditemukan atau sudah lunas.');
    }
    $name = trim((string)($data['penerima'] ?? $row['penerima']));
    if ($name === '' || mb_strlen($name) > 150) {
        throw new InvalidArgumentException('Nama penerima tidak valid.');
    }
    $payload = [
        'mahasiswa' => (int)($data['mahasiswa'] ?? $row['mahasiswa']),
        'tarif_mahasiswa' => (int)($data['tarif_mahasiswa'] ?? $row['tarif_mahasiswa']),
        'k2_kelas' => (int)($data['k2_kelas'] ?? $row['k2_kelas']),
        'k2_hari' => (int)($data['k2_hari'] ?? $row['k2_hari']),
        'k2_tarif' => (int)($data['k2_tarif'] ?? $row['k2_tarif']),
        'k3_kelas' => (int)($data['k3_kelas'] ?? $row['k3_kelas']),
        'k3_hari' => (int)($data['k3_hari'] ?? $row['k3_hari']),
        'k3_tarif' => (int)($data['k3_tarif'] ?? $row['k3_tarif']),
    ];
    bisyarahTotal($payload);
    $hadirCompat = max(1, $payload['k3_hari'] ?: $payload['k2_hari']);
    $kelasCompat = max(1, $payload['k3_kelas'] ?: $payload['k2_kelas']);

    $db->prepare('UPDATE keuangan_bisyarah
        SET penerima=?, kelas=?, hadir=?, mahasiswa=?, tarif_hadir=?, tarif_mahasiswa=?,
            k2_kelas=?, k2_hari=?, k2_tarif=?, k3_kelas=?, k3_hari=?, k3_tarif=?
        WHERE id=? AND transaksi_id IS NULL')
        ->execute([
            $name, $kelasCompat, $hadirCompat, $payload['mahasiswa'], $payload['k3_tarif'], $payload['tarif_mahasiswa'],
            $payload['k2_kelas'], $payload['k2_hari'], $payload['k2_tarif'],
            $payload['k3_kelas'], $payload['k3_hari'], $payload['k3_tarif'],
            $id,
        ]);
}

function bisyarahPay(PDO $db, int $id): void
{
    $db->beginTransaction();
    try {
        $lock = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $stmt = $db->prepare('SELECT * FROM keuangan_bisyarah WHERE id=? AND transaksi_id IS NULL' . $lock);
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new InvalidArgumentException('Honor sudah dibayar atau tidak ditemukan.');
        }
        $total = bisyarahTotal($row);
        $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
        if (bisyarahIsThreeComponent($row)) {
            $detail = "{$row['tanggal']} · {$row['kegiatan']} · "
                . ($row['k1_nama'] ?: 'Koreksi') . " {$row['mahasiswa']}×{$row['tarif_mahasiswa']} + "
                . ($row['k2_nama'] ?: 'Komp2') . " {$row['k2_hari']}×{$row['k2_tarif']} + "
                . ($row['k3_nama'] ?: 'Komp3') . " {$row['k3_hari']}×{$row['k3_tarif']}";
        } else {
            $kelas = (int)($row['kelas'] ?? 1);
            $detail = "{$row['tanggal']} · {$row['kegiatan']} · {$row['hadir']} hadir ({$kelas} kelas) × {$row['tarif_hadir']} + {$row['mahasiswa']} mahasiswa × {$row['tarif_mahasiswa']}";
        }
        $db->prepare("INSERT INTO keuangan_transaksi
            (tanggal,jenis,nama,kategori,keterangan,jumlah_item,nilai_per_item,jumlah)
            VALUES (?,'pengeluaran',?,'Bisyarah',?,1,?,?)")
            ->execute([$today,$row['penerima'],$detail,$total,$total]);
        $db->prepare('UPDATE keuangan_bisyarah SET transaksi_id=? WHERE id=?')->execute([$db->lastInsertId(),$id]);
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}
