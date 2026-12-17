<?php
// Cron, every 15 minutes:  php /home/<user>/decision-dossier/cron/sync.php
// Pulls the Google Sheets into the cache, rebuilds playing-time curves, then checks every room for alerts.
require __DIR__ . '/../src/bootstrap.php';
$lock = fopen(sys_get_temp_dir() . '/dossier-sync.lock', 'c');
if (!flock($lock, LOCK_EX | LOCK_NB)) exit("Another sync is running\n");
$t = microtime(true);
$out = Sync::run();
$n = Alerts::run();
printf("[%s] synced %s; %d alerts; %.1fs\n", now(), json_encode($out), $n, microtime(true) - $t);
