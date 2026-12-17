<?php
// One-time (and yearly) load of US zip codes with coordinates, from GeoNames (CC BY 4.0).
//   php bin/load_zips.php            downloads https://download.geonames.org/export/zip/US.zip
//   php bin/load_zips.php US.txt     uses a file you already have
require __DIR__ . '/../src/bootstrap.php';
$file = $argv[1] ?? null;
if (!$file) {
  $zip = sys_get_temp_dir() . '/US.zip';
  file_put_contents($zip, file_get_contents('https://download.geonames.org/export/zip/US.zip')) or exit("Download failed\n");
  $z = new ZipArchive(); $z->open($zip) === true or exit("Bad zip\n");
  $file = sys_get_temp_dir() . '/US.txt'; file_put_contents($file, $z->getFromName('US.txt'));
}
$pdo = Db::pdo(); $pdo->beginTransaction(); $n = 0;
foreach (new SplFileObject($file) as $line) {
  $f = explode("\t", rtrim((string) $line, "\r\n")); if (count($f) < 11) continue;
  // country, zip, city, state name, state code, ..., lat (9), lng (10)
  Db::upsert('zips', ['zip' => $f[1], 'city' => $f[2], 'state' => $f[4], 'lat' => (float) $f[9], 'lng' => (float) $f[10]], 'zip'); $n++;
}
$pdo->commit();
echo "Loaded $n zip codes\n";
