<?php
// One-time setup:  php bin/install.php "Mark Taylor" mark@example.com
// Creates the tables and the first admin user (prompts for a password).
require __DIR__ . '/../src/bootstrap.php';
Db::migrate();
echo "Tables ready.\n";
if ($argc >= 3) {
  echo "Password for {$argv[2]} (10+ characters): ";
  system('stty -echo 2>/dev/null'); $pw = trim((string) fgets(STDIN)); system('stty echo 2>/dev/null'); echo "\n";
  if (strlen($pw) < 10) exit("Password too short\n");
  Db::upsert('users', ['email' => strtolower($argv[2]), 'name' => $argv[1], 'pass_hash' => password_hash($pw, PASSWORD_DEFAULT), 'created_at' => now()], 'email');
  echo "User {$argv[2]} saved.\n";
}
