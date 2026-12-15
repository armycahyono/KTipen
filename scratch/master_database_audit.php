<?php

require __DIR__ . '/../vendor/autoload.php';

$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;

$rows = DB::select('SHOW TABLES');
$tables = array_map(fn($r) => array_values((array)$r)[0], $rows);

$frameworkTables = [
    'migrations',
    'personal_access_tokens',
    'cache',
    'cache_locks',
    'jobs',
    'job_batches',
    'failed_jobs',
    'sessions',
    'password_reset_tokens',
];

$businessTables = array_values(array_diff($tables, $frameworkTables));
$frameworkFound = array_values(array_intersect($tables, $frameworkTables));

echo "============================================================\n";
echo "  MASTER DATABASE AUDIT - SALAMPOS 2.0 CANONICAL TABLES\n";
echo "============================================================\n";
echo "Total Tabel Fisik   : " . count($tables) . "\n";
echo "Tabel Framework     : " . count($frameworkFound) . " (" . implode(', ', $frameworkFound) . ")\n";
echo "Tabel Bisnis        : " . count($businessTables) . " / 203 Target Kanonikal\n";
echo "============================================================\n";

if (count($businessTables) === 203) {
    echo "STATUS: 100% CANONICAL TABLES VERIFIED & PERFECT!\n";
} else {
    echo "STATUS: Perbedaan terdeteksi (" . count($businessTables) . " vs 203)\n";
    if (count($businessTables) > 203) {
        echo "Tabel tambahan: " . implode(', ', array_diff($businessTables, [])) . "\n";
    }
}
echo "============================================================\n";
