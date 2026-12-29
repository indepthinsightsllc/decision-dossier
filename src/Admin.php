<?php
/** Admin backend pages for the Depth Lead team. Plain server-rendered HTML, no build step. */
final class Admin {
  const ROLES = ['', 'Full-Time', 'Starter', 'Co-Starter', '1/2', '2/3', '1/3', 'Rotational', '1/4', 'Injured', '1/5', 'Spot Duty', 'Backup', 'Spell'];
  const STATES = ['AL','AK','AZ','AR','CA','CO','CT','DE','DC','FL','GA','HI','ID','IL','IN','IA','KS','KY','LA','ME','MD','MA','MI','MN','MS','MO','MT','NE','NV','NH','NJ','NM','NY','NC','ND','OH','OK','OR','PA','RI','SC','SD','TN','TX','UT','VT','VA','WA','WV','WI','WY'];

  public static function page(string $title, string $body, bool $nav = true): string {
    $flash = ''; Auth::start();
    if (!empty($_SESSION['flash'])) { $flash = '<div class="flash">' . h($_SESSION['flash']) . '</div>'; unset($_SESSION['flash']); }
    $menu = $nav ? '<nav><a href="/admin" class="brand">CFB DEPTH<small>Decision Dossier admin</small></a><a href="/admin">Accounts' . self::badge() . '</a><a href="/admin/team">Team</a><a href="/admin/logout">Sign out</a></nav>' : '';
    return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">'
      . '<title>' . h($title) . '</title><link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700&family=Inter:wght@400;500;600;700&family=Roboto+Mono:wght@500&display=swap" rel="stylesheet"><style>' . self::CSS . '</style></head><body>' . $menu . '<main>' . $flash . $body . '</main></body></html>';
  }
  const CSS = <<<'CSS'
:root{--ink:#111827;--mute:#6b7280;--line:#e5e7eb;--bg:#f9fafb;--acc:#0057ff;--navy:#1a1a2e;--warn:#c2410c}
*{box-sizing:border-box}body{margin:0;font:15px/1.5 Inter,system-ui,-apple-system,Segoe UI,sans-serif;color:var(--ink);background:var(--bg);-webkit-font-smoothing:antialiased}
h1,h2,.brand{font-family:"Barlow Condensed",Inter,sans-serif;color:var(--navy)}
nav{display:flex;gap:20px;align-items:center;padding:12px 24px;background:#fff;border-bottom:1px solid var(--line);flex-wrap:wrap}nav a{color:#374151;text-decoration:none;font-weight:600;font-size:14px}nav a:hover{color:var(--acc)}
nav a:first-child{margin-inline-end:auto}.brand{font-size:24px;font-weight:700;line-height:1}.brand small{display:block;font:600 10px Inter,sans-serif;letter-spacing:.14em;text-transform:uppercase;color:var(--mute)}
main{max-width:1060px;margin:0 auto;padding:28px 24px}h1{font-size:34px;margin:0 0 4px;font-weight:700}h2{font-size:23px;margin:30px 0 10px;font-weight:700}
.card{background:#fff;border:1px solid var(--line);border-radius:10px;padding:16px 18px;margin-bottom:14px;box-shadow:0 1px 2px #0000000d}
table{width:100%;border-collapse:separate;border-spacing:0;background:#fff;border:1px solid var(--line);border-radius:10px;overflow:hidden}th,td{text-align:start;padding:10px 12px;border-bottom:1px solid var(--line);vertical-align:top}tr:last-child td{border-bottom:0}
th{font-size:11px;text-transform:uppercase;letter-spacing:.08em;color:var(--mute);background:var(--bg)}
a{color:var(--acc)}label{display:block;font-size:12px;font-weight:600;color:var(--mute);margin-bottom:10px}
input,select,textarea{display:block;width:100%;margin-top:4px;padding:9px 11px;border:1px solid #d1d5db;border-radius:8px;font:inherit;color:inherit;background:#fff}
input:focus,select:focus,textarea:focus{outline:2px solid #bfdbfe;border-color:var(--acc)}
textarea{min-height:70px}.row{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px}
button,.btn{display:inline-block;padding:9px 16px;border-radius:8px;border:1px solid var(--acc);background:var(--acc);color:#fff;font:600 14px Inter,sans-serif;cursor:pointer;text-decoration:none}
button:hover,.btn:hover{background:#0047d6}.ghost{background:#fff;color:var(--acc)}.ghost:hover{background:#eff6ff}.danger{background:#fff;color:var(--warn);border-color:#fdba74}
.flash{background:#eff6ff;border:1px solid #bfdbfe;color:#1e3a8a;padding:10px 14px;border-radius:8px;margin-bottom:16px;font-weight:600}
.mute{color:var(--mute);font-size:13px}.pill{display:inline-block;padding:1px 8px;border-radius:5px;font-size:12px;font-weight:600;background:#f3f4f6}.signed{background:#fefce8;color:#a16207;border:1px solid #fde68a}
.copy{font-family:"Roboto Mono",ui-monospace,monospace;font-size:13px;background:var(--bg);border:1px solid var(--line);padding:8px 10px;border-radius:8px;word-break:break-all}
.inline{display:inline}.alert{border-inline-start:4px solid var(--warn)}
#results div{padding:8px 10px;border-bottom:1px solid var(--line);cursor:pointer}#results div:hover{background:#eff6ff}
CSS;

  /** Unread room alerts, shown as a red count next to Accounts on every admin page. */
  public static function badge(): string {
    try { $n = (int) Db::val("SELECT COUNT(*) FROM alerts WHERE seen=0 AND kind<>'update_note'"); } catch (Throwable $e) { $n = 0; }
    return $n ? ' <span title="Unread room alerts" style="display:inline-block;min-width:20px;padding:0 6px;border-radius:99px;background:#dc2626;color:#fff;font-size:12px;line-height:20px;text-align:center">' . $n . '</span>' : '';
  }
  public static function form(string $action, string $inner, string $cls = ''): string {
    return '<form method="post" action="' . h($action) . '" class="' . $cls . '"><input type="hidden" name="csrf" value="' . h(Auth::csrf()) . '">' . $inner . '</form>';
  }
  public static function leads(?int $sel, string $name = 'depth_lead_id'): string {
    $o = '<option value="">—</option>';
    foreach (Db::all("SELECT id,name FROM users ORDER BY name") as $u) $o .= '<option value="' . $u['id'] . '"' . ((int) $sel === (int) $u['id'] ? ' selected' : '') . '>' . h($u['name']) . '</option>';
    return "<select name=\"$name\">$o</select>";
  }
  public static function link(string $p): string { return rtrim((string) cfg('base_url'), '/') . $p; }
  public static function money($v): ?int { $v = preg_replace('/[^0-9.]/', '', (string) $v); return $v === '' ? null : (int) round((float) $v); }

  /** City + state (+ zip picked from the dropdown) -> stored location with coordinates for distance. */
  public static function locate(array $p): array {
    $city = trim($p['city'] ?? ''); $state = strtoupper(trim($p['state'] ?? '')); $zip = trim($p['zip'] ?? '');
    $z = $zip ? Db::one("SELECT * FROM zips WHERE zip=?", [$zip]) : Db::one("SELECT * FROM zips WHERE LOWER(city)=LOWER(?) AND state=? ORDER BY zip LIMIT 1", [$city, $state]);
    return ['city' => $city ?: ($z['city'] ?? null), 'state' => $state ?: ($z['state'] ?? null), 'zip' => $z['zip'] ?? ($zip ?: null), 'lat' => $z['lat'] ?? null, 'lng' => $z['lng'] ?? null];
  }
  public static function locationFields(array $c = []): string {
    $st = ''; foreach (self::STATES as $s) $st .= "<option" . (($c['state'] ?? '') === $s ? ' selected' : '') . ">$s</option>";
    $zip = h($c['zip'] ?? '');
    return '<div class="row"><label>Hometown city<input name="city" id="city" value="' . h($c['city'] ?? '') . '" autocomplete="off"></label>'
      . '<label>State<select name="state" id="state"><option value=""></option>' . $st . '</select></label>'
      . '<label>Zip (fills in from city and state)<select name="zip" id="zip">' . ($zip ? "<option selected>$zip</option>" : '') . '</select></label></div>'
      . <<<'JS'
<script>{const c=document.getElementById('city'),s=document.getElementById('state'),z=document.getElementById('zip');
const go=async()=>{if(!c.value||!s.value)return;const r=await (await fetch('/api/zips?city='+encodeURIComponent(c.value)+'&state='+s.value)).json();const cur=z.value;
z.innerHTML=r.length?r.map(x=>`<option${x.zip===cur?' selected':''}>${x.zip}</option>`).join(''):'<option value="">No match: check spelling</option>'};
c.addEventListener('change',go);s.addEventListener('change',go)}</script>
JS;
  }

  /** One-time setup page: tables, first admin, zip codes, first sheet sync. */
  public static function setup(bool $post): string {
    @set_time_limit(600);
    $log = [];
    $step = function (string $label, callable $fn) use (&$log) {
      try { $r = $fn(); $log[] = "✓ $label" . ($r !== null ? ": $r" : ''); return true; }
      catch (Throwable $e) { $log[] = "✗ $label: " . $e->getMessage(); return false; }
    };
    $step('PHP ' . PHP_VERSION . ' with curl, openssl, PDO MySQL and zip', function () {
      foreach (['curl', 'openssl', 'pdo_mysql', 'zip'] as $x) if (!extension_loaded($x)) throw new RuntimeException("missing PHP extension $x");
      if (PHP_VERSION_ID < 80100) throw new RuntimeException('PHP 8.1 or newer is needed'); return null; });
    $step('Database connection and tables', function () { Db::migrate(); return null; });
    $step('Google key file', function () { $k = json_decode((string) @file_get_contents(cfg('google_key_file')), true);
      if (empty($k['client_email'])) throw new RuntimeException('not found at ' . cfg('google_key_file')); return 'share the sheets with ' . $k['client_email']; });
    $form = '';
    if ($post) {
      $email = strtolower(trim($_POST['email'] ?? '')); $pw = $_POST['password'] ?? '';
      if (filter_var($email, FILTER_VALIDATE_EMAIL) && strlen($pw) >= 10) {
        $step("Admin user $email", function () use ($email, $pw) { Db::upsert('users', ['email' => $email, 'name' => trim($_POST['name'] ?? 'Admin'), 'pass_hash' => password_hash($pw, PASSWORD_DEFAULT), 'created_at' => now()], 'email'); return null; });
      } elseif ($email || $pw) $log[] = '✗ Admin user: use a valid email and a password of 10+ characters';
      if (!empty($_POST['zips'])) $step('US zip codes', function () {
        $zip = sys_get_temp_dir() . '/US.zip';
        $data = @file_get_contents('https://download.geonames.org/export/zip/US.zip'); if (!$data) throw new RuntimeException('download failed');
        file_put_contents($zip, $data); $z = new ZipArchive(); $z->open($zip); $txt = $z->getFromName('US.txt'); $n = 0;
        Db::pdo()->beginTransaction();
        foreach (explode("\n", $txt) as $line) { $f = explode("\t", rtrim($line, "\r")); if (count($f) < 11) continue;
          Db::upsert('zips', ['zip' => $f[1], 'city' => $f[2], 'state' => $f[4], 'lat' => (float) $f[9], 'lng' => (float) $f[10]], 'zip'); $n++; }
        Db::pdo()->commit(); return "$n loaded"; });
      if (!empty($_POST['sync'])) $step('First sheet sync', fn() => json_encode(Sync::run()));
    }
    $users = (int) (Db::val("SELECT COUNT(*) FROM users") ?? 0);
    $zips = (int) (Db::val("SELECT COUNT(*) FROM zips") ?? 0);
    $form = self::form('', '<div class="row"><label>Your name<input name="name"></label><label>Email<input name="email" type="email"></label><label>Password (10+ characters)<input name="password" type="password"></label></div>'
      . '<label><input type="checkbox" name="zips" value="1" style="display:inline;width:auto"' . ($zips ? '' : ' checked') . '> Load US zip codes (' . number_format($zips) . ' loaded now)</label>'
      . '<label><input type="checkbox" name="sync" value="1" style="display:inline;width:auto" checked> Run the first sheet sync (takes 1 to 3 minutes)</label><button>Run setup</button>');
    return self::page('Setup', '<h1>Decision Dossier setup</h1><p class="mute">Admin users: ' . $users . '. When everything shows ✓, remove setup_key from config.php.</p><div class="card"><pre style="white-space:pre-wrap;margin:0">' . h(implode("\n", $log)) . '</pre></div><div class="card">' . $form . '</div>', false);
  }

  public static function login(bool $err): string {
    return self::page('Sign in', '<div class="card" style="max-width:380px;margin:60px auto"><h1>Decision Dossier</h1><p class="mute">CFBDepth team sign in</p>'
      . ($err ? '<p style="color:var(--warn)">Email or password is wrong.</p>' : '')
      . self::form('/admin/login', '<label>Email<input name="email" type="email" required autofocus></label><label>Password<input name="password" type="password" required></label><button>Sign in</button>') . '</div>', false);
  }

  public static function gatePage(string $title, ?bool $wrong): string {
    $form = $wrong === null ? '' : self::form('', '<label>Passcode<input name="passcode" inputmode="numeric" autocomplete="one-time-code" required autofocus></label>'
      . ($wrong ? '<p style="color:var(--warn)">That passcode is not right.</p>' : '') . '<button>Open</button>');
    return self::page($title, '<div class="card" style="max-width:400px;margin:80px auto;text-align:center;padding:28px"><div class="brand" style="font-size:30px">CFB DEPTH<small>Private Decision Dossier</small></div><h1>' . h($title) . '</h1>'
      . ($wrong === null ? '' : '<p class="mute">Enter the passcode from your Depth Lead.</p>') . $form . '</div>', false);
  }

  public static function agentBar(array $a, array $players, int $pick): string {
    $o = ''; foreach ($players as $p) $o .= '<option value="' . (int) $p['id'] . '"' . ((int) $p['id'] === $pick ? ' selected' : '') . '>' . h($p['name'] ?? 'Player') . '</option>';
    return '<div style="background:#1a1a2e;color:#fff;padding:10px max(4vw,16px);display:flex;gap:12px;align-items:center;flex-wrap:wrap;font:600 14px Inter,system-ui,sans-serif">'
      . '<b>' . h($a['name']) . '</b><label style="display:flex;gap:8px;align-items:center;margin-inline-start:auto">Player'
      . '<select onchange="location.search=\'?p=\'+this.value" style="padding:6px 8px;border-radius:6px;font:inherit">' . $o . '</select></label></div>';
  }

  public static function home(array $me): string {
    $alerts = Db::all("SELECT a.*, c.account_id FROM alerts a JOIN clients c ON c.id=a.client_id WHERE a.seen=0 AND a.kind<>'update_note' ORDER BY a.id DESC LIMIT 50");
    $al = $alerts ? '<div class="card alert"><b>' . count($alerts) . ' new room alerts</b><ul>' . implode('', array_map(fn($x) => '<li><a href="/admin/client/' . $x['client_id'] . '">' . h($x['message']) . '</a> <span class="mute">' . h($x['created_at']) . '</span></li>', $alerts))
      . '</ul>' . self::form('/admin/alerts/seen', '<button class="ghost">Mark all read</button>') . '</div>' : '';
    $rows = '';
    foreach (Db::all("SELECT a.*, u.name AS lead_name, (SELECT COUNT(*) FROM clients c WHERE c.account_id=a.id) n FROM accounts a LEFT JOIN users u ON u.id=a.depth_lead_id ORDER BY a.name") as $a)
      $rows .= '<tr><td><a href="/admin/account/' . $a['id'] . '">' . h($a['name']) . '</a></td><td>' . ($a['kind'] === 'agent' ? 'Agent' : 'Individual') . '</td><td>' . (int) $a['n'] . '</td><td>' . h($a['lead_name']) . '</td></tr>';
    $sync = setting('last_sync');
    $ci = json_decode(setting('coach_issues') ?? '[]', true) ?: [];
    $al .= $ci ? '<details class="card"><summary><b>' . count($ci) . ' coaching mismatches between the Schools tab and Coaches Import</b></summary><table><tbody>'
      . implode('', array_map(fn($x) => '<tr><td>' . h($x[0]) . '</td><td>' . h($x[1]) . '</td><td>' . h($x[2]) . '</td><td>' . h($x[3]) . '</td></tr>', $ci)) . '</tbody></table></details>' : '';
    if ($te = setting('tracker_error')) {
      $k = json_decode((string) @file_get_contents((string) cfg('google_key_file')), true);
      $al .= '<div class="card alert"><b>The coach tracker could not be read.</b> ' . (setting('tracker_sync') ? 'Dossiers are using the copy from ' . h(setting('tracker_sync')) . '.' : 'Dossiers are using the older coach data until it can.')
        . (str_contains($te, '403') ? ' Share the <a href="https://docs.google.com/spreadsheets/d/' . h(cfg('sheets')['coaches'] ?? Tracker::SHEET) . '/edit">tracker sheet</a> as Viewer with <b>' . h($k['client_email'] ?? 'the service account') . '</b>, then sync again.' : '') . '<br><span class="mute">' . h($te) . '</span></div>';
    }
    return self::page('Decision Dossier', '<h1>Accounts</h1><p class="mute">Last sheet sync: ' . h($sync ?: 'never') . ' · Coach tracker: ' . h(setting('tracker_sync') ?? 'never') . ' · Season ' . h(setting('season') ?? '26') . '</p>' . $al
      . '<table><thead><tr><th>Name</th><th>Type</th><th>Players</th><th>Depth Lead</th></tr></thead><tbody>' . ($rows ?: '<tr><td colspan="4" class="mute">No accounts yet.</td></tr>') . '</tbody></table>'
      . '<h2>New account</h2><div class="card">' . self::form('/admin/account/new', '<div class="row"><label>Type<select name="kind"><option value="individual">Individual (player or parent)</option><option value="agent">Agent (many players)</option></select></label>'
      . '<label>Name<input name="name" required placeholder="Player, family or agency name"></label><label>Contact (optional)<input name="contact"></label><label>Depth Lead' . self::leads((int) $me['id']) . '</label></div><button>Create account</button>') . '</div>'
      . self::form('/admin/sync', '<button class="ghost">Sync sheets now</button> <span class="mute">Runs automatically every 15 minutes.</span>'));
  }

  public static function account(array $a): string {
    $clients = Db::all("SELECT c.*, s.name, s.school FROM clients c LEFT JOIN sheet_players s ON s.id=c.sheet_id WHERE c.account_id=? ORDER BY s.name", [$a['id']]);
    $rows = '';
    foreach ($clients as $c) {
      $n = (int) Db::val("SELECT COUNT(*) FROM offers WHERE client_id=?", [$c['id']]);
      $sg = Db::val("SELECT school FROM offers WHERE client_id=? AND signed=1", [$c['id']]);
      $rows .= '<tr><td><a href="/admin/client/' . $c['id'] . '">' . h($c['name'] ?? $c['sheet_id']) . '</a></td><td>' . h($c['pos_group']) . '</td><td>' . h($c['school']) . '</td><td>' . ($c['no_offers'] ? 'No current offers' : $n) . ($sg ? ' <span class="pill signed">Signed ' . h($sg) . '</span>' : '') . '</td></tr>';
    }
    $agent = $a['kind'] === 'agent';
    $share = $agent ? '<div class="card"><b>Agent link</b> (all players, with a dropdown)<p class="copy">' . h(self::link('/a/' . $a['token'])) . '</p>'
      . self::form("/admin/account/{$a['id']}/passcode", '<label class="inline"><input type="checkbox" name="newlink" value="1" style="display:inline;width:auto"> Also make a new link (old one stops working)</label> <button class="ghost">New passcode</button>') . '</div>' : '';
    $add = ($agent || !$clients) ? '<h2>Add player</h2><div class="card">' . self::form('/admin/client/new', '<input type="hidden" name="account_id" value="' . $a['id'] . '">'
      . '<label>Find player in the database<input id="q" placeholder="Start typing a name" autocomplete="off"></label><div id="results"></div><input type="hidden" name="sheet_id" id="sheet_id"><p id="picked" class="mute"></p>'
      . self::locationFields() . '<div class="row"><label>Depth Lead' . self::leads((int) $a['depth_lead_id']) . '</label>'
      . '<label>Rating override (blank = use the sheet)<input name="rating_override" inputmode="decimal"></label><label>2026 role override (for players without a role tag)<select name="role_override">' . self::roles('') . '</select></label></div><button>Add player</button>')
      . <<<'JS'
<script>{const q=document.getElementById('q'),r=document.getElementById('results');let t;
q.addEventListener('input',()=>{clearTimeout(t);t=setTimeout(async()=>{if(q.value.length<2){r.innerHTML='';return}
const d=await (await fetch('/api/players?q='+encodeURIComponent(q.value))).json();
r.innerHTML=d.map(p=>`<div data-id="${p.id}" data-l="${(p.name+' · '+p.pos+' · '+p.school).replace(/"/g,'')}"><b>${p.name}</b> · ${p.pos} · ${p.school} · ${p.year} · RATING ${(+p.rating).toFixed(2)}</div>`).join('')||'<div>No match</div>'},200)});
r.addEventListener('click',e=>{const d=e.target.closest('[data-id]');if(!d)return;document.getElementById('sheet_id').value=d.dataset.id;document.getElementById('picked').textContent='Selected: '+d.dataset.l;r.innerHTML=''})}</script>
JS . '</div>' : '';
    return self::page($a['name'], '<p class="mute"><a href="/admin">Accounts</a></p><h1>' . h($a['name']) . '</h1><p class="mute">' . ($agent ? 'Agent' : 'Individual') . ' account</p>'
      . '<table><thead><tr><th>Player</th><th>Group</th><th>School</th><th>Offers</th></tr></thead><tbody>' . ($rows ?: '<tr><td colspan="4" class="mute">No players yet.</td></tr>') . '</tbody></table>'
      . $share . $add . '<h2>Account details</h2><div class="card">' . self::form("/admin/account/{$a['id']}/save", '<div class="row"><label>Name<input name="name" value="' . h($a['name']) . '"></label><label>Contact<input name="contact" value="' . h($a['contact']) . '"></label><label>Depth Lead' . self::leads((int) $a['depth_lead_id']) . '</label></div><button class="ghost">Save</button>') . '</div>'
      . self::form("/admin/account/{$a['id']}/delete", '<label style="max-width:300px">Delete this account and its players: type DELETE<input name="confirm"></label><button class="danger">Delete account</button>'));
  }
  private static function roles(?string $sel): string { $o = ''; foreach (self::ROLES as $r) $o .= '<option value="' . h($r) . '"' . ($r === (string) $sel ? ' selected' : '') . '>' . h($r ?: '— use the sheet —') . '</option>'; return $o; }

  public static function client(array $c): string {
    $me = $c['sheet'] ?? []; $name = $me['Name'] ?? ('Player ' . $c['sheet_id']);
    $offers = Db::all("SELECT * FROM offers WHERE client_id=? ORDER BY signed DESC, id", [$c['id']]);
    $fbs = Db::all("SELECT ab,name FROM schools WHERE LOWER(level)='fbs' ORDER BY name");
    $have = array_column($offers, 'school');
    $opt = '<option value="">Pick a school</option>'; foreach ($fbs as $s) if (!in_array($s['ab'], $have, true)) $opt .= '<option value="' . h($s['ab']) . '">' . h($s['name']) . '</option>';
    $names = array_column($fbs, 'name', 'ab');
    $pred = [];
    foreach ($offers as $o) { try { $pred[$o['id']] = Predictor::room(['sheet' => $me, 'group' => $c['pos_group'], 'rating' => $c['rating_override'] !== null ? (float) $c['rating_override'] : null, 'role' => $c['role_override']], $o['school'])['headline']; } catch (Throwable $e) { $pred[$o['id']] = null; } }
    $rows = '';
    foreach ($offers as $o) {
      $sign = $o['signed'] ? self::form("/admin/offer/{$o['id']}/unsign", '<span class="pill signed">Signed ' . h(substr((string) $o['signed_at'], 0, 10)) . '</span> <button class="ghost">Undo</button>', 'inline')
                           : self::form("/admin/offer/{$o['id']}/sign", '<button class="ghost" onclick="return confirm(\'Mark Signed? The Dossier and alerts will then track only this school.\')">Mark Signed</button>', 'inline');
      $rows .= '<tr><td><b>' . h($names[$o['school']] ?? $o['school']) . '</b><br><span class="mute">Predictor ' . ($pred[$o['id']] === null ? '—' : $pred[$o['id']] . '%') . '</span></td><td>'
        . self::form("/admin/offer/{$o['id']}/save", '<div class="row"><label>NIL hard dollars<input name="nil_amount" inputmode="numeric" value="' . h($o['nil_amount']) . '" placeholder="TBD"></label><label>Other NIL terms<input name="nil_notes" value="' . h($o['nil_notes']) . '"></label></div><button class="ghost">Save</button>')
        . '</td><td>' . $sign . '<br><br>' . self::form("/admin/offer/{$o['id']}/delete", '<button class="danger" onclick="return confirm(\'Remove this offer?\')">Remove</button>', 'inline') . '</td></tr>';
    }
    // Coach ratings stay in the admin; Tracker::forClient() strips them from every client page.
    $rt = '';
    foreach ($offers as $o) {
      if (!$tp = Tracker::profile($o['school'])) continue;
      $cell = fn($x) => '<td>' . (empty($x['name']) ? '<span class="mute">Not named yet</span>' : h($x['name']) . '<br>' . ($x['rating'] !== null ? '<b>' . number_format($x['rating'], 1) . '</b>/10' . (isset($x['rank']['rating']) ? ' <span class="mute">' . Tracker::ord($x['rank']['rating'][0]) . ' of ' . $x['rank']['rating'][1] . '</span>' : '') : '<span class="mute">No rating yet</span>')) . '</td>';
      $rt .= '<tr><td><b>' . h($names[$o['school']] ?? $o['school']) . '</b></td>' . $cell($tp['off']) . $cell($tp['def']) . $cell($tp['hc']) . '</tr>';
    }
    if ($rt) $rt = '<h2>Coach ratings (internal)</h2><p class="mute">Only the CFBDepth team sees these. They never appear on the Dossier or in written updates.</p><table><thead><tr><th>School</th><th>Offensive play-caller</th><th>Defensive play-caller</th><th>Head coach</th></tr></thead><tbody>' . $rt . '</tbody></table>';
    $hn = '';
    foreach ($offers as $o) {
      $hc = Tracker::profile($o['school'])['hc'] ?? null; if (!$hc || $hc['id'] === '') continue;
      $hn .= self::form('/admin/headcoach/save', '<input type="hidden" name="coach_id" value="' . h($hc['id']) . '"><input type="hidden" name="client_id" value="' . (int) $c['id'] . '"><label>' . h($hc['name']) . ', ' . h($names[$o['school']] ?? $o['school'])
        . '<textarea name="facts">' . h(implode("\n", HeadCoach::facts($hc['id']))) . '</textarea></label><button class="ghost">Save</button>', 'card');
    }
    if ($hn) $rt .= '<h2>Head coach facts</h2><p class="mute">Shown to clients as "Good to know" under the head coach write-up, one fact per line. Saved for the coach, so every Dossier with this coach gets it.</p>' . $hn;
    $alerts = Db::all("SELECT * FROM alerts WHERE client_id=? AND kind<>'update_note' ORDER BY id DESC LIMIT 30", [$c['id']]);
    $notes = Db::all("SELECT * FROM alerts WHERE client_id=? AND kind='update_note' ORDER BY id DESC LIMIT 20", [$c['id']]);
    try { $initial = $me ? Updates::initial($c) : ''; } catch (Throwable $e) { $initial = ''; }
    $copy = '<button type="button" class="ghost" onclick="navigator.clipboard.writeText(this.previousElementSibling.value);this.textContent=\'Copied\'">Copy</button>';
    $updates = '<h2>Written updates</h2><div class="card"><b>Initial look</b> <span class="mute">(edit before sending; rebuilt from the latest data each time you open this page)</span>'
      . '<textarea style="min-height:320px;font-family:ui-monospace,monospace;font-size:13px">' . h($initial) . '</textarea>' . $copy . '</div>'
      . ($notes ? '<div class="card"><b>Quick updates</b> <span class="mute">(1-2 lines, written when a room changes)</span>' . implode('', array_map(fn($n) => '<p class="mute" style="margin:12px 0 2px">' . h($n['created_at']) . '</p><textarea style="min-height:60px">' . h($n['message']) . '</textarea>' . $copy, $notes)) . '</div>' : '');
    $acct = Db::one("SELECT * FROM accounts WHERE id=?", [$c['account_id']]);
    $rating = $c['rating_override'] !== null ? (float) $c['rating_override'] : ($me ? Predictor::rating($me, $c['pos_group']) : 0);
    return self::page($name, '<p class="mute"><a href="/admin">Accounts</a> / <a href="/admin/account/' . $c['account_id'] . '">' . h($acct['name'] ?? '') . '</a></p>'
      . '<h1>' . h($name) . '</h1><p class="mute">' . h(($me['Pos2'] ?? '') ?: $c['pos_group']) . ' · ' . h($me['School'] ?? '') . ' · ' . h($me['Year'] ?? '') . ' · RATING ' . number_format($rating, 2) . (($st = Predictor::stars($me)) ? ' · ' . (is_int($st) ? str_repeat('★', $st) : $st) : '') . ($me ? '' : ' · <b>Not found in the latest sync</b>') . '</p>'
      . '<div class="card"><b>Dossier link</b> (this player only)<p class="copy">' . h(self::link('/d/' . $c['token'])) . '</p><a class="btn ghost" href="/admin/client/' . $c['id'] . '/preview" target="_blank">Preview Dossier</a> '
      . self::form("/admin/client/{$c['id']}/passcode", '<label class="inline"><input type="checkbox" name="newlink" value="1" style="display:inline;width:auto"> Also make a new link</label> <button class="ghost">New passcode</button>', 'inline') . '</div>'
      . '<h2>Offers</h2><table><thead><tr><th>School</th><th>NIL</th><th></th></tr></thead><tbody>' . ($rows ?: '<tr><td colspan="3" class="mute">' . ($c['no_offers'] ? 'No current offers.' : 'No offers yet.') . '</td></tr>') . '</tbody></table>'
      . '<div class="card" style="margin-top:12px">' . self::form("/admin/client/{$c['id']}/offer", '<div class="row"><label>Add offer (FBS)<select name="school" required>' . $opt . '</select></label><label>NIL hard dollars<input name="nil_amount" inputmode="numeric" placeholder="TBD"></label><label>Other NIL terms<input name="nil_notes"></label></div><button>Add offer</button>') . '</div>'
      . '<h2>Player details</h2><div class="card">' . self::form("/admin/client/{$c['id']}/save", self::locationFields($c)
        . '<div class="row"><label>Depth Lead' . self::leads((int) $c['depth_lead_id']) . '</label><label>Rating override (blank = use the sheet)<input name="rating_override" value="' . h($c['rating_override']) . '"></label><label>2026 role override<select name="role_override">' . self::roles($c['role_override']) . '</select></label></div>'
        . '<label><input type="checkbox" name="no_offers" value="1" style="display:inline;width:auto"' . ($c['no_offers'] ? ' checked' : '') . '> No current offers</label>'
        . '<label>Internal notes (not shown on the Dossier)<textarea name="notes">' . h($c['notes']) . '</textarea></label><button>Save</button>') . '</div>'
      . $rt . $updates . '<h2>Room alerts</h2>' . ($alerts ? '<table><tbody>' . implode('', array_map(fn($x) => '<tr><td>' . h($x['message']) . '</td><td class="mute">' . h($x['created_at']) . '</td></tr>', $alerts)) . '</tbody></table>' : '<p class="mute">No changes yet. Each sync compares every offer\'s room with the last snapshot.</p>')
      . '<h2>Remove</h2>' . self::form("/admin/client/{$c['id']}/delete", '<label style="max-width:300px">Remove this player: type DELETE<input name="confirm"></label><button class="danger">Remove player</button>'));
  }

  public static function team(): string {
    $rows = implode('', array_map(fn($u) => '<tr><td>' . h($u['name']) . '</td><td>' . h($u['email']) . '</td></tr>', Db::all("SELECT name,email FROM users ORDER BY name")));
    return self::page('Team', '<h1>Team</h1><p class="mute">Depth Leads who can sign in. Alerts go to each player\'s Depth Lead by email.</p><table><tbody>' . $rows . '</tbody></table>'
      . '<h2>Test alert email</h2><div class="card">' . self::form('/admin/team/test', '<p class="mute" style="margin-top:0">Sends a sample alert to your own sign-in email, from ' . h(cfg('mail_from')) . '. Check spam if it doesn\'t arrive within a few minutes.</p><button class="ghost">Send test email</button>') . '</div>'
      . '<h2>Add or reset a team member</h2><div class="card">' . self::form('/admin/team', '<div class="row"><label>Name<input name="name" required></label><label>Email<input name="email" type="email" required></label><label>Password (10+ characters)<input name="password" type="password" required minlength="10"></label></div><button>Save</button>') . '</div>');
  }

  public static function deleteClient(int $id): void {
    foreach (Db::all("SELECT id FROM offers WHERE client_id=?", [$id]) as $o) Db::q("DELETE FROM snapshots WHERE offer_id=?", [$o['id']]);
    Db::q("DELETE FROM offers WHERE client_id=?", [$id]); Db::q("DELETE FROM alerts WHERE client_id=?", [$id]); Db::q("DELETE FROM clients WHERE id=?", [$id]);
  }
}
