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
        transaksi_id INT UNIQUE, dibuat TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE (penerima, sumber, kegiatan, tanggal),
        FOREIGN KEY (transaksi_id) REFERENCES keuangan_transaksi(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $col = $db->query("SHOW COLUMNS FROM keuangan_bisyarah LIKE 'kelas'")->fetch();
        if (!$col) {
            $db->exec("ALTER TABLE keuangan_bisyarah ADD COLUMN kelas INT NOT NULL DEFAULT 1 AFTER sumber");
        }
    }
}

function bisyarahRawSessions(PDO $db): array
{
    $rows = [];
    $queries = [
        'Tutorial' => "SELECT c.id AS class_id, c.nama_kelas AS nama, c.dosen_pengampu AS petugas,
            a.pertemuan_ke AS sesi, MIN(DATE(a.tanggal)) AS tanggal, COUNT(DISTINCT a.user_id) AS jumlah
            FROM tutorial_attendance a JOIN tutorial_classes c ON c.id=a.tutorial_class_id
            WHERE LOWER(TRIM(a.status_hadir))='hadir'
            GROUP BY c.id,c.nama_kelas,c.dosen_pengampu,a.pertemuan_ke ORDER BY tanggal DESC",
        'Pretes' => "SELECT s.id AS class_id, s.ruangan AS nama, s.penguji AS petugas,
            DATE(r.attended_at) AS sesi, DATE(r.attended_at) AS tanggal, COUNT(DISTINCT r.registration_id) AS jumlah
            FROM pretes_attendance_records r JOIN pretes_attendance_sessions s ON s.id=r.session_id
            GROUP BY s.id,s.ruangan,s.penguji,DATE(r.attended_at) ORDER BY tanggal DESC",
    ];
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

function bisyarahClassStudentCounts(PDO $db): array
{
    $counts = [];
    $queries = [
        'Tutorial' => "SELECT a.tutorial_class_id AS class_id, COUNT(DISTINCT a.user_id) AS jumlah
            FROM tutorial_attendance a
            WHERE LOWER(TRIM(a.status_hadir))='hadir'
            GROUP BY a.tutorial_class_id",
        'Pretes' => "SELECT r.session_id AS class_id, COUNT(DISTINCT r.registration_id) AS jumlah
            FROM pretes_attendance_records r
            GROUP BY r.session_id",
    ];
    foreach ($queries as $type => $sql) {
        try {
            foreach ($db->query($sql) as $row) {
                $counts["$type-{$row['class_id']}"] = (int)$row['jumlah'];
            }
        } catch (PDOException $e) {
            error_log("Peserta Bisyarah $type: " . $e->getMessage());
        }
    }
    return $counts;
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
                    $bucket[$dosen]['mahasiswa'] += ($classCounts[$classKey] ?? $row['jumlah']);
                }
                if (strcmp($row['tanggal'], $bucket[$dosen]['tanggal']) > 0) {
                    $bucket[$dosen]['tanggal'] = $row['tanggal'];
                }
            }
            unset($bucket);
        }
    }

    $finalize = static function (array $groups, string $prefix): array {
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

    return [
        'jenis' => $finalize($jenisMap, 'Jenis'),
        'kelas' => $finalize($kelasMap, 'Kelas'),
    ];
}

function bisyarahTotal(array $data): int
{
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
        $kelas = (int)($row['kelas'] ?? 1);
        $detail = "{$row['tanggal']} · {$row['kegiatan']} · {$row['hadir']} hadir ({$kelas} kelas) × {$row['tarif_hadir']} + {$row['mahasiswa']} mahasiswa × {$row['tarif_mahasiswa']}";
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
