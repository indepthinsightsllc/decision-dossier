<?php
// Usage: php tests/fixture_test.php <config.php> <fixtures dir>
// Loads JSON dumps of the sheets into SQLite and runs the predictor for known cases.
$GLOBALS['CFG'] = require $argv[1];
function cfg(string $k) { return $GLOBALS['CFG'][$k] ?? null; }
foreach (['Db','Sheets','Tracker','HeadCoach','Sync','Predictor','Dossier'] as $c) require_once __DIR__ . "/../src/$c.php";
function now(): string { return date('Y-m-d H:i:s'); }
function setting(string $k): ?string { return Db::val("SELECT v FROM settings WHERE k=?", [$k]); }
function set_setting(string $k, string $v): void { Db::upsert('settings', ['k' => $k, 'v' => $v], 'k'); }
@unlink(str_replace('sqlite:', '', cfg('db')['dsn']));
Db::migrate();
$fx = $argv[2];
Db::pdo()->beginTransaction();
foreach (['QB' => 'qb.json', 'DL' => 'dl.json', 'WR' => 'wr.json', 'TE' => 'te.json', 'RB' => 'rb.json'] as $g => $f) if (is_file("$fx/$f")) echo "$g ", Sync::players($g, Sheets::assoc(json_decode(file_get_contents("$fx/$f"), true)['values'])), "\n";
$s = json_decode(file_get_contents("$fx/schools.json"), true)['values'];
echo "schools ", Sync::schools(array_merge([['banner']], $s)), "\n";
Db::pdo()->commit();
set_setting('season', '26');
Predictor::buildCurves();
$check = function ($id, $g, $schools, $rating = null, $role = null) {
  $me = json_decode(Db::val("SELECT data FROM sheet_players WHERE id=?", [$id]), true);
  foreach ($schools as $sc) {
    $r = Predictor::room(['sheet' => $me, 'group' => $g, 'rating' => $rating, 'role' => $role], $sc);
    printf("%-18s %-7s %-8s %-9s headline=%3d%% start=%3d%% share=%3d%% top=%s\n", $me['Name'], $sc, $r['detail'], $r['sub'], $r['headline'], $r['me']['start'], $r['me']['share'],
      implode(', ', array_map(fn($p) => $p['name'] . ' ' . $p['start'] . '/' . $p['share'], array_slice($r['predicted'], 0, 3))));
  }
};
$check('0101028', 'QB', ['KSt', 'Illini', 'Tol', 'Mem'], 11.55, 'Full-Time');   // Ethan Hamby
$glenn = Db::val("SELECT id FROM sheet_players WHERE name='Ameir Glenn'");
$check($glenn, 'DL', ['GATech', 'MissSt', 'UNC']);
$curves = json_decode(setting('curves'), true);
foreach (['QB|QB|0', 'DL|interior|4', 'DL|interior|3', 'DL|edge|4'] as $k) echo "$k ", json_encode(array_slice($curves[$k] ?? [], 0, 6)), "\n";
// Coach tracker (needs feed, history, staff, ratings and model dumps from the "7 Coaches NEW" sheet)
if (is_file("$fx/feed.json")) {
  $t = [];
  foreach (array_keys(Tracker::TABS) as $k) $t[$k] = Sheets::assoc(json_decode(file_get_contents("$fx/$k.json"), true)['values']);
  $p = Tracker::build($t, Tracker::targets());
  echo 'tracker ', Tracker::store($p), ' schools, no head coach: ', count(array_filter($p, fn($x) => !$x['hc'])), "\n";
  foreach (['KSt', 'Mem', 'Ore', 'Army'] as $sc) echo "$sc  ", Tracker::line($p[$sc]['off'], true), '  |  ', Tracker::line($p[$sc]['def'], false), "\n";
  echo 'with targets by position: ', count(array_filter($p, fn($x) => !empty($x['off']['targets']))), "\n";
  echo str_contains(json_encode(array_map(fn($x) => [Tracker::forClient($x, 'QB'), Tracker::forClient($x, 'DB')], $p)), '"rating"') ? "FAIL: coach ratings reach client pages\n" : "ratings stripped for clients\n";
  try { Tracker::build(['feed' => array_slice($t['feed'], 0, 50)] + $t); echo "FAIL: short feed accepted\n"; } catch (RuntimeException $e) { echo "short feed rejected\n"; }
}
