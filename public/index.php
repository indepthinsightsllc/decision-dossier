<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/Admin.php';

header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');

$path = '/' . trim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/', '/');
$post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$m = [];
$is = function (string $re) use ($path, &$m): bool { return (bool) preg_match("#^$re$#", $path, $m); };

try {
  // ---------- Public share links ----------
  if ($is('/d/([a-f0-9]{32})')) {             // one player's Dossier (Individual, or a single player sent by an agent)
    header('X-Robots-Tag: noindex');
    $c = Db::one("SELECT * FROM clients WHERE token=?", [$m[1]]);
    if (!$c) { http_response_code(404); exit(Admin::gatePage('Link not found', null)); }
    if (!Auth::gate('client', $c)) exit(Admin::gatePage('Private Decision Dossier', isset($_POST['passcode'])));
    $full = Dossier::client((int) $c['id']);
    if (!$full['sheet']) exit(Admin::gatePage('This Dossier is being updated. Check back shortly.', null));
    exit(Dossier::render(Dossier::build($full), $full['sheet']['Name'] . ' · Decision Dossier'));
  }
  if ($is('/a/([a-f0-9]{32})')) {             // Agent view: all of the agent's players, with a dropdown
    header('X-Robots-Tag: noindex');
    $a = Db::one("SELECT * FROM accounts WHERE token=? AND kind='agent'", [$m[1]]);
    if (!$a) { http_response_code(404); exit(Admin::gatePage('Link not found', null)); }
    if (!Auth::gate('account', $a)) exit(Admin::gatePage('Private Decision Dossier · ' . $a['name'], isset($_POST['passcode'])));
    $players = Db::all("SELECT c.id, s.name FROM clients c LEFT JOIN sheet_players s ON s.id=c.sheet_id WHERE c.account_id=? ORDER BY s.name", [$a['id']]);
    if (!$players) exit(Admin::gatePage('No players have been added yet.', null));
    $pick = (int) ($_GET['p'] ?? $players[0]['id']);
    if (!in_array($pick, array_map('intval', array_column($players, 'id')), true)) $pick = (int) $players[0]['id'];
    $full = Dossier::client($pick);
    if (!$full['sheet']) exit(Admin::gatePage('This Dossier is being updated. Check back shortly.', null));
    $html = Dossier::render(Dossier::build($full), ($full['sheet']['Name'] ?? '') . ' · Decision Dossier');
    exit(str_replace('<!--TOPBAR-->', Admin::agentBar($a, $players, $pick), $html));
  }

  // ---------- One-time web setup (no SSH needed). Works only while 'setup_key' is set in config.php ----------
  if ($is('/setup')) {
    header('X-Robots-Tag: noindex');
    $key = (string) cfg('setup_key');
    if (strlen($key) < 16 || !hash_equals($key, (string) ($_GET['key'] ?? ''))) { http_response_code(404); exit('Not found'); }
    exit(Admin::setup($post));
  }

  // ---------- Admin ----------
  if ($path === '/' ) { header('Location: /admin'); exit; }
  if ($is('/admin/login')) {
    $err = false;
    if ($post) { Auth::checkCsrf(); if (Auth::login($_POST['email'] ?? '', $_POST['password'] ?? '')) { header('Location: /admin'); exit; } $err = true; }
    exit(Admin::login($err));
  }
  if ($is('/admin/logout')) { Auth::logout(); header('Location: /admin/login'); exit; }

  if (str_starts_with($path, '/admin') || str_starts_with($path, '/api')) {
    $me = Auth::require();
    if ($post) Auth::checkCsrf();
    $go = function (string $to, ?string $flash = null) { if ($flash) $_SESSION['flash'] = $flash; header("Location: $to"); exit; };

    if ($is('/api/players')) {                  // player search for "add client"
      header('Content-Type: application/json');
      $q = '%' . trim($_GET['q'] ?? '') . '%';
      $rows = Db::all("SELECT id,name,school,pos_group,data FROM sheet_players WHERE name LIKE ? ORDER BY name LIMIT 25", [$q]);
      exit(json_encode(array_map(function ($r) { $d = json_decode($r['data'], true);
        return ['id' => $r['id'], 'name' => $r['name'], 'school' => $r['school'], 'group' => $r['pos_group'], 'pos' => $d['Pos2'] ?: ($d['Pos'] ?? ''), 'year' => $d['Year'] ?? '', 'rating' => Predictor::rating($d, $r['pos_group'])]; }, $rows)));
    }
    if ($is('/api/zips')) {                     // city + state -> zip codes
      header('Content-Type: application/json');
      exit(json_encode(Db::all("SELECT zip FROM zips WHERE LOWER(city)=LOWER(?) AND state=? ORDER BY zip", [trim($_GET['city'] ?? ''), strtoupper(trim($_GET['state'] ?? ''))])));
    }

    if ($is('/admin')) exit(Admin::home($me));
    if ($is('/admin/sync') && $post) {
      $out = Sync::run(); $n = Alerts::run();
      $go('/admin', 'Synced: ' . implode(', ', array_map(fn($k, $v) => "$k $v", array_keys($out), $out)) . ". $n new alerts.");
    }
    if ($is('/admin/alerts/seen') && $post) { Db::q("UPDATE alerts SET seen=1"); $go('/admin'); }

    if ($is('/admin/team/test') && $post) {
      $ok = @mail($me['email'], 'Dossier alert test', "This is a test of Decision Dossier alert emails.\n\nReal alerts list each room change and include a ready-to-send note for the agent.\n\nAdmin: " . cfg('base_url') . "/admin\n", 'From: ' . cfg('mail_from'));
      $go('/admin/team', $ok ? "Test email sent to {$me['email']}. Check spam if it doesn't arrive in a few minutes." : 'The server could not send mail. Check that mail_from in config.php is an address on cfbdepth.com.');
    }
    if ($is('/admin/team')) {
      if ($post) {
        $email = strtolower(trim($_POST['email'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($_POST['password'] ?? '') < 10) $go('/admin/team', 'Use a valid email and a password of at least 10 characters.');
        $id = Db::val("SELECT id FROM users WHERE email=?", [$email]);
        if ($id) Db::q("UPDATE users SET name=?, pass_hash=? WHERE id=?", [trim($_POST['name']), password_hash($_POST['password'], PASSWORD_DEFAULT), $id]);
        else Db::insert('users', ['name' => trim($_POST['name']), 'email' => $email, 'pass_hash' => password_hash($_POST['password'], PASSWORD_DEFAULT), 'created_at' => now()]);
        $go('/admin/team', 'Saved ' . $email);
      }
      exit(Admin::team());
    }

    if ($is('/admin/account/new') && $post) {
      $kind = $_POST['kind'] === 'agent' ? 'agent' : 'individual';
      $code = Auth::passcode();
      $id = Db::insert('accounts', ['kind' => $kind, 'name' => trim($_POST['name']), 'contact' => trim($_POST['contact'] ?? ''), 'depth_lead_id' => (int) $_POST['depth_lead_id'] ?: null,
        'token' => token(), 'passcode_hash' => password_hash($code, PASSWORD_DEFAULT), 'created_at' => now()]);
      $go("/admin/account/$id", $kind === 'agent' ? "Agent passcode: $code (shown once, copy it now)" : 'Account created. Add the player below.');
    }
    if ($is('/admin/account/(\d+)')) {
      $a = Db::one("SELECT * FROM accounts WHERE id=?", [$m[1]]) ?? $go('/admin', 'Account not found');
      exit(Admin::account($a));
    }
    if ($is('/admin/account/(\d+)/(save|passcode|delete)') && $post) {
      $id = (int) $m[1];
      if ($m[2] === 'save') { Db::q("UPDATE accounts SET name=?, contact=?, depth_lead_id=? WHERE id=?", [trim($_POST['name']), trim($_POST['contact'] ?? ''), (int) $_POST['depth_lead_id'] ?: null, $id]); $go("/admin/account/$id", 'Saved'); }
      if ($m[2] === 'passcode') {
        $code = Auth::passcode();
        Db::q("UPDATE accounts SET passcode_hash=?, token=? WHERE id=?", [password_hash($code, PASSWORD_DEFAULT), !empty($_POST['newlink']) ? token() : Db::val("SELECT token FROM accounts WHERE id=?", [$id]), $id]);
        $go("/admin/account/$id", "New agent passcode: $code (shown once, copy it now)" . (!empty($_POST['newlink']) ? '. The old link no longer works.' : ''));
      }
      if ($m[2] === 'delete' && ($_POST['confirm'] ?? '') === 'DELETE') {
        foreach (Db::all("SELECT id FROM clients WHERE account_id=?", [$id]) as $c) Admin::deleteClient((int) $c['id']);
        Db::q("DELETE FROM accounts WHERE id=?", [$id]); $go('/admin', 'Account deleted');
      }
      $go("/admin/account/$id");
    }

    if ($is('/admin/headcoach/save') && $post) {
      HeadCoach::saveFacts($_POST['coach_id'] ?? '', $_POST['facts'] ?? '');
      $go('/admin/client/' . (int) ($_POST['client_id'] ?? 0), 'Head coach facts saved');
    }
    if ($is('/admin/client/new') && $post) {
      $sheet = Db::one("SELECT * FROM sheet_players WHERE id=?", [trim($_POST['sheet_id'] ?? '')]);
      $aid = (int) $_POST['account_id'];
      if (!$sheet) $go("/admin/account/$aid", 'Pick a player from the search list.');
      $code = Auth::passcode();
      $loc = Admin::locate($_POST);
      $id = Db::insert('clients', ['account_id' => $aid, 'sheet_id' => $sheet['id'], 'pos_group' => $sheet['pos_group'],
        'rating_override' => is_numeric($_POST['rating_override'] ?? '') ? (float) $_POST['rating_override'] : null, 'role_override' => trim($_POST['role_override'] ?? '') ?: null,
        'city' => $loc['city'], 'state' => $loc['state'], 'zip' => $loc['zip'], 'lat' => $loc['lat'], 'lng' => $loc['lng'],
        'token' => token(), 'passcode_hash' => password_hash($code, PASSWORD_DEFAULT),
        'depth_lead_id' => (int) ($_POST['depth_lead_id'] ?? 0) ?: Db::val("SELECT depth_lead_id FROM accounts WHERE id=?", [$aid]), 'no_offers' => 0, 'notes' => '', 'created_at' => now()]);
      $go("/admin/client/$id", "Dossier passcode for {$sheet['name']}: $code (shown once, copy it now)");
    }
    if ($is('/admin/client/(\d+)')) {
      $c = Dossier::client((int) $m[1]) ?? $go('/admin', 'Player not found');
      exit(Admin::client($c));
    }
    if ($is('/admin/client/(\d+)/preview')) {
      $c = Dossier::client((int) $m[1]) ?? $go('/admin');
      exit(Dossier::render(Dossier::build($c), 'Preview · ' . ($c['sheet']['Name'] ?? '')));
    }
    if ($is('/admin/client/(\d+)/(save|passcode|offer|delete)') && $post) {
      $id = (int) $m[1];
      $c = Db::one("SELECT * FROM clients WHERE id=?", [$id]) ?? $go('/admin');
      switch ($m[2]) {
        case 'save':
          $loc = Admin::locate($_POST);
          Db::q("UPDATE clients SET city=?, state=?, zip=?, lat=?, lng=?, depth_lead_id=?, rating_override=?, role_override=?, no_offers=?, notes=? WHERE id=?",
            [$loc['city'], $loc['state'], $loc['zip'], $loc['lat'], $loc['lng'], (int) $_POST['depth_lead_id'] ?: null,
             is_numeric($_POST['rating_override'] ?? '') ? (float) $_POST['rating_override'] : null, trim($_POST['role_override'] ?? '') ?: null,
             !empty($_POST['no_offers']) ? 1 : 0, trim($_POST['notes'] ?? ''), $id]);
          $go("/admin/client/$id", 'Saved');
        case 'passcode':
          $code = Auth::passcode();
          Db::q("UPDATE clients SET passcode_hash=?, token=? WHERE id=?", [password_hash($code, PASSWORD_DEFAULT), !empty($_POST['newlink']) ? token() : $c['token'], $id]);
          $go("/admin/client/$id", "New Dossier passcode: $code (shown once, copy it now)" . (!empty($_POST['newlink']) ? '. The old link no longer works.' : ''));
        case 'offer':
          $school = $_POST['school'] ?? '';
          if (!Db::val("SELECT 1 FROM schools WHERE ab=? AND LOWER(level)='fbs'", [$school])) $go("/admin/client/$id", 'Pick an FBS school from the list.');
          if (Db::val("SELECT 1 FROM offers WHERE client_id=? AND school=?", [$id, $school])) $go("/admin/client/$id", 'That school is already listed.');
          Db::insert('offers', ['client_id' => $id, 'school' => $school, 'nil_amount' => Admin::money($_POST['nil_amount'] ?? ''), 'nil_notes' => trim($_POST['nil_notes'] ?? ''), 'signed' => 0, 'created_at' => now()]);
          Db::q("UPDATE clients SET no_offers=0 WHERE id=?", [$id]);
          Alerts::run();                       // take the first snapshot so later changes alert
          $go("/admin/client/$id", 'Offer added');
        case 'delete':
          if (($_POST['confirm'] ?? '') === 'DELETE') { $aid = $c['account_id']; Admin::deleteClient($id); $go("/admin/account/$aid", 'Player removed'); }
          $go("/admin/client/$id", 'Type DELETE to confirm.');
      }
    }
    if ($is('/admin/offer/(\d+)/(save|sign|unsign|delete)') && $post) {
      $o = Db::one("SELECT * FROM offers WHERE id=?", [$m[1]]) ?? $go('/admin');
      $cid = $o['client_id'];
      switch ($m[2]) {
        case 'save': Db::q("UPDATE offers SET nil_amount=?, nil_notes=? WHERE id=?", [Admin::money($_POST['nil_amount'] ?? ''), trim($_POST['nil_notes'] ?? ''), $o['id']]); $go("/admin/client/$cid", 'Offer saved');
        case 'sign':
          Db::q("UPDATE offers SET signed=0, signed_at=NULL WHERE client_id=?", [$cid]);
          Db::q("UPDATE offers SET signed=1, signed_at=? WHERE id=?", [now(), $o['id']]);
          $go("/admin/client/$cid", "Marked Signed with {$o['school']}. The Dossier and alerts now track only this school.");
        case 'unsign': Db::q("UPDATE offers SET signed=0, signed_at=NULL WHERE id=?", [$o['id']]); $go("/admin/client/$cid", 'Signed mark removed. Tracking all offers again.');
        case 'delete': Db::q("DELETE FROM snapshots WHERE offer_id=?", [$o['id']]); Db::q("DELETE FROM alerts WHERE offer_id=?", [$o['id']]); Db::q("DELETE FROM offers WHERE id=?", [$o['id']]); $go("/admin/client/$cid", 'Offer removed');
      }
    }
  }
  http_response_code(404); echo 'Not found';
} catch (Throwable $e) { // signed-in Depth Leads see what failed; clients never do
  error_log((string) $e);
  http_response_code(500); echo 'Something went wrong. The error was logged.';
  if (cfg('debug') || !empty($me)) echo '<pre>' . h($e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine()) . '</pre>';
}
