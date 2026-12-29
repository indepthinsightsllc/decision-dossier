<?php
declare(strict_types=1);
date_default_timezone_set('America/Chicago');
$GLOBALS['CFG'] = require __DIR__ . '/../config.php';
function cfg(string $k) { return $GLOBALS['CFG'][$k] ?? null; }
foreach (['Db','Sheets','Tracker','HeadCoach','Sync','Predictor','Auth','Alerts','Dossier','Updates'] as $c) require_once __DIR__ . "/$c.php";
function now(): string { return date('Y-m-d H:i:s'); }
function setting(string $k): ?string { return Db::val("SELECT v FROM settings WHERE k=?", [$k]); }
function set_setting(string $k, string $v): void { Db::upsert('settings', ['k' => $k, 'v' => $v], 'k'); }
function h($s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function token(int $n = 16): string { return bin2hex(random_bytes($n)); }
function miles(float $la1, float $lo1, float $la2, float $lo2): int {
  $r = 3958.8; $d = sin(deg2rad($la2 - $la1) / 2) ** 2 + cos(deg2rad($la1)) * cos(deg2rad($la2)) * sin(deg2rad($lo2 - $lo1) / 2) ** 2;
  return (int) round(2 * $r * asin(sqrt($d)));
}
