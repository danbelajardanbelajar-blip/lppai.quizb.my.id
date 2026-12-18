<?php

function ensureBisyarah(PDO $db): void
{
    $db->exec("CREATE TABLE IF NOT EXISTS keuangan_bisyarah (
        id INT AUTO_INCREMENT PRIMARY KEY,
        penerima VARCHAR(150) NOT NULL, kegiatan VARCHAR(180) NOT NULL,
        tanggal DATE NOT NULL, sumber VARCHAR(80) NOT NULL,
        hadir INT NOT NULL, mahasiswa INT NOT NULL,
        tarif_hadir BIGINT NOT NULL, tarif_mahasiswa BIGINT NOT NULL,
        transaksi_id INT UNIQUE, dibuat TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE (penerima, sumber, kegiatan, tanggal),
        FOREIGN KEY (transaksi_id) REFERENCES keuangan_transaksi(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function bisyarahSessions(PDO $db): array
{
    $sessions = [];
    $queries = [
        'Tutorial' => "SELECT c.id, c.nama_kelas AS nama, c.dosen_pengampu AS petugas,
            a.pertemuan_ke AS sesi, MIN(DATE(a.tanggal)) AS tanggal, COUNT(DISTINCT a.user_id) AS jumlah
            FROM tutorial_attendance a JOIN tutorial_classes c ON c.id=a.tutorial_class_id
            WHERE LOWER(TRIM(a.status_hadir))='hadir'
            GROUP BY c.id,c.nama_kelas,c.dosen_pengampu,a.pertemuan_ke ORDER BY tanggal DESC",
        'Pretes' => "SELECT s.id, s.ruangan AS nama, s.penguji AS petugas,
            DATE(r.attended_at) AS sesi, DATE(r.attended_at) AS tanggal, COUNT(DISTINCT r.registration_id) AS jumlah
            FROM pretes_attendance_records r JOIN pretes_attendance_sessions s ON s.id=r.session_id
            GROUP BY s.id,s.ruangan,s.penguji,DATE(r.attended_at) ORDER BY tanggal DESC",
    ];
    foreach ($queries as $type => $sql) {
        try {
            foreach ($db->query($sql) as $row) {
                $key = "$type-{$row['id']}-{$row['sesi']}";
                $label = "$type {$row['nama']}" . ($type === 'Tutorial' ? " · Pertemuan {$row['sesi']}" : " · Sesi {$row['id']}");
                $sessions[$key] = [
                    'kegiatan' => mb_substr($label, 0, 180), 'tanggal' => $row['tanggal'],
                    'mahasiswa' => (int)$row['jumlah'], 'petugas' => (string)$row['petugas'],
                ];
            }
        } catch (PDOException $e) {
            error_log("Presensi Bisyarah $type: " . $e->getMessage());
        }
    }
    $groups = [];
    foreach ($sessions as $key => $s) {
        $type = str_starts_with($key, 'Tutorial-') ? 'Tutorial' : 'Pretes';
        if (!isset($groups[$type])) {
            $groups[$type] = ['sesi' => 0, 'mahasiswa' => 0, 'tanggal' => $s['tanggal']];
        }
        $groups[$type]['sesi']++;
        $groups[$type]['mahasiswa'] += $s['mahasiswa'];
        if (strcmp((string)$s['tanggal'], (string)$groups[$type]['tanggal']) > 0) {
            $groups[$type]['tanggal'] = $s['tanggal'];
        }
    }
    foreach ($groups as $type => $g) {
        $label = $type === 'Tutorial'
            ? "Tutorial · Semua Kelas ({$g['sesi']} sesi)"
            : "Pretes · Semua Sesi ({$g['sesi']} sesi)";
        $sessions["Jenis-$type"] = [
            'kegiatan' => mb_substr($label, 0, 180),
            'tanggal' => $g['tanggal'],
            'hadir' => $g['sesi'],
            'mahasiswa' => $g['mahasiswa'],
            'petugas' => $type === 'Tutorial' ? 'Tim Dosen Tutorial' : 'Tim Penguji Pretes',
        ];
    }
    return $sessions;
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
    $total = $data['hadir'] * $data['tarif_hadir'] + $data['mahasiswa'] * $data['tarif_mahasiswa'];
    if ($total < 1 || $total > 9999999999999) {
        throw new InvalidArgumentException('Total honor harus antara Rp 1 dan Rp 9.999.999.999.999.');
    }
    return $total;
}

function bisyarahSave(PDO $db, array $data, array $sessions): void
{
    $source = $data['sumber'] ?? '';
    $name = trim($data['penerima'] ?? '');
    $activity = trim($data['kegiatan'] ?? '');
    $date = $data['tanggal'] ?? '';
    if ($name === '' || mb_strlen($name) > 150 || $activity === '' || mb_strlen($activity) > 180
        || !preg_match('/^([1-9]\d{3})-(\d{2})-(\d{2})$/D', $date, $parts)
        || !checkdate($parts[2], $parts[3], $parts[1])) {
        throw new InvalidArgumentException('Lengkapi penerima, kegiatan dan tanggal yang valid.');
    }
    bisyarahTotal($data);
    if ($source !== 'manual') {
        $session = $sessions[$source] ?? null;
        $expectedHadir = (int)($session['hadir'] ?? 1);
        if (!$session || $session['mahasiswa'] !== (int)$data['mahasiswa'] || $session['kegiatan'] !== $activity
            || $session['tanggal'] !== $date || (int)$data['hadir'] !== $expectedHadir) {
            throw new InvalidArgumentException('Presensi berubah atau tidak sesuai. Muat ulang dan pilih kembali sesi.');
        }
    }
    $stmt = $db->prepare('INSERT INTO keuangan_bisyarah
        (penerima,kegiatan,tanggal,sumber,hadir,mahasiswa,tarif_hadir,tarif_mahasiswa) VALUES (?,?,?,?,?,?,?,?)');
    $stmt->execute([$name,$activity,$date,$source,$data['hadir'],$data['mahasiswa'],$data['tarif_hadir'],$data['tarif_mahasiswa']]);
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
        $detail = "{$row['tanggal']} · {$row['kegiatan']} · {$row['hadir']} hadir × {$row['tarif_hadir']} + {$row['mahasiswa']} mahasiswa × {$row['tarif_mahasiswa']}";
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
