<?php
/**
 * Aturan admin: tutorial suatu program tidak boleh DIBUKA selama pretes program yang sama
 * masih aktif. Admin harus menutup (menyelesaikan) pretesnya dulu.
 *
 * Pretes "Semua" dihitung untuk kedua program. Pretes RPL hanya menahan tutorial RPL,
 * Pretes Reguler hanya menahan tutorial Reguler.
 */

if (!function_exists('pretesActivePeriodsForProgram')) {
    /** @return array<int,array<string,mixed>> periode pretes berstatus aktif yang mencakup program tsb. */
    function pretesActivePeriodsForProgram(PDO $pdo, string $program): array
    {
        $program = strtolower($program) === 'rpl' ? 'RPL' : 'Reguler';
        try {
            if (function_exists('ensurePretesPeriodTargetColumns')) ensurePretesPeriodTargetColumns($pdo);
            $rows = $pdo->query("SELECT id, periode, tahun_ajaran, target_program FROM master_pretes WHERE status = 'aktif' ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return [];
        }
        return array_values(array_filter($rows, static function (array $r) use ($program): bool {
            $target = (string)($r['target_program'] ?? 'Semua');
            return $target === 'Semua' || $target === '' || strcasecmp($target, $program) === 0;
        }));
    }
}

if (!function_exists('tutorialOpeningBlockedByPretes')) {
    /** Pesan untuk admin bila tutorial program ini belum boleh dibuka; null bila boleh. */
    function tutorialOpeningBlockedByPretes(PDO $pdo, string $program): ?string
    {
        $periods = pretesActivePeriodsForProgram($pdo, $program);
        if (!$periods) return null;
        $names = implode(', ', array_map(static fn($p) => (string)$p['periode'], $periods));
        $label = strtolower($program) === 'rpl' ? 'RPL' : 'Reguler';
        $menu = strtolower($program) === 'rpl' ? 'Pretes RPL' : 'Pretes Reguler';
        return "Tutorial {$label} belum bisa dibuka karena Pretes masih berjalan ({$names}). "
            . "Tutup dulu pretesnya: menu {$menu} › Penguji & Kuota Pretes, ubah status periode menjadi Selesai. Setelah itu buka tutorialnya.";
    }
}
