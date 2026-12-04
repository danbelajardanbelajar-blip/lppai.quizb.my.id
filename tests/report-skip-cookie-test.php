<?php
require __DIR__ . '/../includes/report-skip.php';

$cases = [
    [['user_id' => 1, 'role' => 'admin'], false, 'set'],
    [['user_id' => 1, 'role' => 'admin'], true, null],
    [['user_id' => 2, 'role' => 'mahasiswa', 'admin_login_as' => 1], false, 'set'],
    [['user_id' => 2, 'role' => 'mahasiswa'], true, 'clear'],
    [['user_id' => 3, 'role' => 'dosen'], false, null],
    [[], true, 'clear'],
    [[], false, null],
];
foreach ($cases as $i => [$session, $cookie, $expected]) {
    if (reportSkipAction($session, $cookie) !== $expected) {
        fwrite(STDERR, "FAIL kasus $i\n");
        exit(1);
    }
}
echo "report-skip OK (" . count($cases) . " kasus)\n";
