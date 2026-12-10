<?php
declare(strict_types=1);

// Clears the site's database for a fresh start of the servers and the game (src/Admin/SiteWipe.php).
// IRREVERSIBLE: run it only with the game servers stopped, and only when you really start from zero.
//
//   php bin/site_wipe.php                                 what would be cleared (preset accounts_gc), changes nothing
//   php bin/site_wipe.php --preset=accounts               ... another preset: accounts_gc | accounts | none
//   php bin/site_wipe.php --preset=accounts_gc --execute  clear: needs 'maintenance' => ['allow_wipe' => true] in config.php,
//                                                         asks to type «ОЧИСТИТИ <db name>», makes a full mysqldump first
//                                                         (storage/backups, or maintenance.backup_dir) and stops if it fails
//
// Presets: accounts_gc = player accounts and G-Coins stay, B-Coins and progress cleared; accounts = accounts stay, every
// balance 0; none = player accounts anonymised too, only admins / moderators stay. Payments are always kept.
// Logged to storage/logs/admin.log. Afterwards set allow_wipe back to false.

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap.php';

use Sam\Admin\SiteWipe;

$opts = getopt('', ['preset:', 'execute']);
$preset = (string) ($opts['preset'] ?? 'accounts_gc');
if (!in_array($preset, SiteWipe::PRESETS, true)) {
    fwrite(STDERR, "Unknown preset «{$preset}». Use: " . implode(' | ', SiteWipe::PRESETS) . "\n");
    exit(1);
}
$execute = isset($opts['execute']);

echo "Database: " . \Sam\Core\Config::get('db.name') . ", preset: $preset" . ($execute ? '' : ' (preview, nothing is changed)') . "\n\n";
$byAction = [];
foreach (SiteWipe::plan($preset) as $r) {
    $byAction[$r['action']][] = $r;
}
foreach (['clear', 'zero_bc', 'zero_all', 'delete_bc', 'delete_all', 'anonymize', 'players', 'keep', 'unknown'] as $a) {
    if (empty($byAction[$a])) {
        continue;
    }
    echo str_pad($a, 10) . ' ' . implode(', ', array_map(static fn ($r) => $r['table'] . (in_array($a, ['keep', 'unknown'], true) ? '' : ' ' . $r['rows']), $byAction[$a])) . "\n";
}
echo "\nkeep = untouched; unknown = a table this script does not know (untouched).\n";
if (!$execute) {
    exit(0);
}

if (!SiteWipe::allowed()) {
    fwrite(STDERR, "\nNot allowed: add 'maintenance' => ['allow_wipe' => true] to config.php first (and remove it afterwards).\n");
    exit(1);
}
$phrase = SiteWipe::phrase();
echo "\nThis cannot be undone (only the dump can bring the data back). Type «{$phrase}» to continue: ";
$typed = trim((string) fgets(STDIN));
if ($typed !== $phrase) {
    fwrite(STDERR, "Not confirmed, nothing changed.\n");
    exit(1);
}
echo "Dumping the database ...\n";
try {
    $file = SiteWipe::dump();
} catch (\Throwable $e) {
    fwrite(STDERR, 'Dump failed, nothing changed: ' . $e->getMessage() . "\n");
    exit(1);
}
echo "Dump: $file (" . number_format((int) filesize($file)) . " bytes)\nClearing ...\n";
$started = date('c');
try {
    $done = SiteWipe::run($preset);
} catch (\Throwable $e) {
    \Sam\Admin\Audit::log('site_wipe_failed', null, ['preset' => $preset, 'dump' => $file, 'error' => $e->getMessage(), 'by' => 'CLI bin/site_wipe.php']);
    fwrite(STDERR, 'FAILED: ' . $e->getMessage() . "\nRestore the dump if needed: mysql <db> < $file\n");
    exit(1);
}
\Sam\Admin\Audit::log('site_wipe', null, ['preset' => $preset, 'dump' => $file, 'started' => $started, 'rows' => $done, 'by' => 'CLI bin/site_wipe.php']);
foreach ($done as $t => $n) {
    echo "  $t: $n\n";
}
echo "Done. Now set 'allow_wipe' back to false in config.php.\n";
