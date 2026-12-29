<?php
/**
 * The head coach write-up on each school section: which side of the ball they come from, career path, and what it means for the player.
 * Sentences are built from Coaches Import (up to seven past jobs) and the coach tracker. "Good to know" facts come from data/head_coaches.json
 * until a Depth Lead edits them in the admin; both are stored by coach, so a new hire never inherits the old coach's facts.
 */
final class HeadCoach {
  const OFF = ['OC', 'QB', 'RB', 'FB', 'WR', 'IWR', 'TE', 'OL', 'ASTOL', 'ASSOC', 'OFF-AST', 'O-ANA', 'QC-OFF', 'PASSG', 'PASSG-O', 'RUNG'];
  const DEF = ['DC', 'DL', 'DE', 'DT', 'NT', 'EDGE', 'LB', 'ILB', 'OLB', 'DB', 'CB', 'S', 'NB', 'DEF-AST', 'D-ANA', 'QC-DEF', 'PASSG-D', 'PASSD', 'RUNG-D'];
  const POS = ['QB' => ['QB'], 'RB' => ['RB'], 'WR' => ['WR', 'IWR'], 'TE' => ['TE'], 'OL' => ['OL'], 'DL' => ['DL', 'DE', 'DT', 'NT', 'EDGE'], 'LB' => ['LB', 'ILB', 'OLB'], 'DB' => ['DB', 'CB', 'S', 'NB'], 'KP' => ['ST'], 'LS' => ['ST']];
  const POSNAME = ['QB' => 'quarterbacks', 'RB' => 'running backs', 'WR' => 'wide receivers', 'TE' => 'tight ends', 'OL' => 'the offensive line', 'DL' => 'the defensive line', 'LB' => 'linebackers', 'DB' => 'defensive backs', 'KP' => 'special teams', 'LS' => 'special teams'];
  const TITLES = ['HC' => 'head coach', 'OC' => 'offensive coordinator', 'DC' => 'defensive coordinator', 'ST' => 'special teams coach', 'QB' => 'quarterbacks coach', 'RB' => 'running backs coach', 'WR' => 'wide receivers coach', 'IWR' => 'receivers coach', 'TE' => 'tight ends coach',
    'OL' => 'offensive line coach', 'ASTOL' => 'assistant offensive line coach', 'DL' => 'defensive line coach', 'EDGE' => 'edge rushers coach', 'LB' => 'linebackers coach', 'ILB' => 'inside linebackers coach', 'OLB' => 'outside linebackers coach', 'DB' => 'defensive backs coach', 'CB' => 'cornerbacks coach', 'S' => 'safeties coach', 'AHC' => 'assistant head coach', 'GA' => 'graduate assistant'];
  // Codes in Coaches Import that are not on the Schools tab.
  const PLACES = ['NFL' => 'the NFL', 'D2' => 'a Division II school', 'D3' => 'a Division III school', 'HS' => 'a high school', 'JUCO' => 'a junior college', 'SDakSt' => 'South Dakota State', 'Elon' => 'Elon', 'Maine' => 'Maine', 'NH' => 'New Hampshire', 'URI' => 'Rhode Island', 'Sam' => 'Samford', 'TNT' => 'Tennessee Tech',
    'Merc' => 'Mercer', 'Idaho' => 'Idaho', 'UNI' => 'Northern Iowa', 'SoUT' => 'Southern Utah', 'JSU' => 'Jackson State', 'Word' => 'Incarnate Word', 'MTSt' => 'Montana State', 'Furm' => 'Furman', 'SCSt' => 'South Carolina State', 'IdaSt' => 'Idaho State', 'David' => 'Davidson', 'ETSU' => 'East Tennessee State', 'GardW' => 'Gardner-Webb',
    'UC-D' => 'UC Davis', 'HC' => 'Holy Cross', 'FAMU' => 'Florida A&M', 'PView' => 'Prairie View A&M', 'NCCent' => 'North Carolina Central', 'TNSt' => 'Tennessee State', 'Lehigh' => 'Lehigh', 'SIU' => 'Southern Illinois', 'SELA' => 'Southeastern Louisiana', 'HouB' => 'Houston Baptist', 'WebSt' => 'Weber State'];

  /** ['lean' => 'Offense-first head coach', 'text' => paragraph, 'facts' => [...]] for one school and position group, or null without tracker data. */
  public static function build(string $ab, array $tp, string $pos): ?array {
    $h = $tp['hc'] ?? null; if (!$h) return null;
    $known = self::known()[$h['id']] ?? []; $c = self::career($h['name'], $ab); $jobs = $c['jobs'];
    $L = self::last($h['name']); $school = self::place($ab); $yr = Tracker::YEAR; $s = [];
    // Which side of the ball
    $calls = array_values(array_filter(['Offense', 'Defense'], fn($x) => $h['id'] !== '' && $tp[$x === 'Offense' ? 'off' : 'def']['id'] === $h['id']));
    $y = ['Offense' => 0, 'Defense' => 0]; $co = ['Offense' => 0, 'Defense' => 0];
    foreach ($jobs as $j) foreach ([['Offense', self::OFF, 'OC'], ['Defense', self::DEF, 'DC']] as [$side, $codes, $top]) {
      if (array_intersect($j['roles'], $codes)) $y[$side] += $j['n'];
      if (in_array($top, $j['roles'], true)) $co[$side] += $j['n'];
    }
    $lean = count($calls) === 1 ? $calls[0] : ($known['lean'] ?? ($y['Offense'] >= 2 * $y['Defense'] && $y['Offense'] ? 'Offense' : ($y['Defense'] >= 2 * $y['Offense'] && $y['Defense'] ? 'Defense' : '')));
    $o = $lean === 'Offense' ? 'offensive' : 'defensive'; $what = strtolower($lean);
    if ($lean) {
      $exp = $co[$lean] > 0 ? ", with " . ($c['full'] ? '' : 'at least ') . "{$co[$lean]} " . self::pl($co[$lean], 'season') . " as " . ($o === 'offensive' ? 'an' : 'a') . " $o coordinator" : '';
      if ($calls) $s[] = "$L is an $what-first head coach who also calls the $what$exp.";
      else $s[] = "$L comes from the $o side of the ball$exp.";
      $s[0] = str_replace('an defense', 'a defense', $s[0]);
    } elseif ($y['Offense'] && $y['Defense']) $s[] = "$L has coached on both sides of the ball: {$y['Offense']} " . self::pl($y['Offense'], 'season') . " on offense and {$y['Defense']} on defense.";
    // How that lands on this player's side
    $mine = in_array($pos, Dossier::OFF, true) ? 'Offense' : (in_array($pos, Dossier::DEF, true) ? 'Defense' : '');
    if ($mine && !in_array($mine, $calls, true)) {
      $pc = $tp[$mine === 'Offense' ? 'off' : 'def']['name']; $H = self::last($pc) === $L ? $h['name'] : $L;
      if ($pc !== '') $s[] = $lean === $mine ? "$pc calls the " . strtolower($mine) . ", the side $H knows best." : "$pc runs the " . strtolower($mine) . ', so that is the voice a ' . self::person($pos) . ' will hear most.';
    }
    // Career path
    $now = array_values(array_filter($jobs, fn($j) => strcasecmp($j['ab'], $ab) === 0));
    $first = Tracker::firstSeason($h['hired']);
    $hc = array_values(array_filter($jobs, fn($j) => $j['roles'][0] === 'HC'));
    if (isset($known['path'])) $s[] = $known['path'];
    elseif ($hc) {
      $n = count(array_unique(array_merge(...array_map(fn($j) => range($j['from'], $j['to']), $hc))));
      $s[] = "Before this job, $L spent " . ($c['full'] ? '' : 'at least ') . "$n " . self::pl($n, 'season') . ' as a head coach ' . self::stops(self::merge($hc)) . '.';
    } elseif ($jobs) {
      $j = $jobs[0]; $full = $c['full']; $same = strcasecmp($j['ab'], $ab) === 0;
      $s[] = $same ? "$school promoted $L from " . self::title($j) . '. ' . ($full ? "It is $L's first head coaching job." : '')
        : ($full ? "This is $L's first head coaching job. $L was " : "$L was ") . self::title($j) . ' ' . self::stops([$j]) . ' before this.';
    }
    if ($now && $now[0] !== $jobs[0] || $now && isset($known['path'])) $s[] = "$L knows the school, having been " . self::title($now[0]) . ' there (' . self::span($now[0]['from'], $now[0]['to']) . ').';
    // Coached this position
    $at = array_values(array_filter($jobs, fn($j) => array_intersect($j['roles'], self::POS[$pos] ?? [])));
    if ($at) $s[] = "$L has coached " . self::POSNAME[$pos] . ' ' . self::stops(array_slice(self::merge($at), 0, 3)) . '.';
    $nfl = array_values(array_filter($jobs, fn($j) => $j['ab'] === 'NFL'));
    if ($nfl && !array_filter(array_merge($at, isset($known['path']) ? [] : $hc, $hc || $jobs[0]['ab'] !== 'NFL' ? [] : [$jobs[0]]), fn($j) => $j['ab'] === 'NFL')) { $n = array_sum(array_column($nfl, 'n')); $s[] = "$L also coached in the NFL for $n " . self::pl($n, 'season') . '.'; }
    // Stability
    if ($first !== null) {
      $nth = $yr - $first + 1;
      if ($nth >= 5) $s[] = "$yr will be the " . Tracker::ord($nth) . " season at $school for $L.";
      elseif ($nth === 1) $s[] = "With a new head coach for $yr, the depth chart may be more open than usual.";
    }
    if ($c['age'] && $c['age'] <= 38 && empty($known['age_unsure'])) $s[] = "At {$c['age']}, $L is one of the youngest head coaches in FBS.";
    return ['lean' => $calls ? ($lean ? "$lean-first, calls the $what" : 'Calls plays on both sides') : ($lean ? "$lean background" : ''), 'text' => implode(' ', $s), 'facts' => self::facts($h['id'])];
  }

  // ---------- facts ----------
  private static function known(): array { static $k = null; return $k ??= json_decode((string) @file_get_contents(__DIR__ . '/../data/head_coaches.json'), true) ?: []; }
  public static function facts(string $id): array {
    if ($id === '') return [];
    $mine = setting("hc_note_$id");
    return $mine !== null ? array_values(array_filter(array_map('trim', explode("\n", $mine)))) : (self::known()[$id]['facts'] ?? []);
  }
  public static function saveFacts(string $id, string $text): void { if (preg_match('/^C\d+$/', $id)) set_setting("hc_note_$id", trim(str_replace("\r", '', $text))); }

  // ---------- career history ----------
  /** 'full' means the list reaches back to about age 30, so a missing head coaching job is unlikely. Past jobs, newest first, from Coaches Import. A job there at another school is the one the coach just left. */
  public static function career(string $name, string $ab): array {
    $rows = array_values(array_filter(Db::all("SELECT school, role, name, data FROM coaches WHERE name LIKE ?", [self::last($name, true) . '%']), fn($r) => Dossier::same($r['name'], $name)));
    if (!$rows) $rows = array_values(array_filter(Db::all("SELECT school, role, name, data FROM coaches WHERE name LIKE ?", ['%' . self::last($name) . '%']), fn($r) => Dossier::same($r['name'], $name)));
    $d = array_map(fn($r) => json_decode($r['data'], true) + ['school' => $r['school'], 'role' => $r['role']], $rows);
    $here = array_values(array_filter($d, fn($r) => strcasecmp($r['school'], $ab) === 0));
    if (!$here && count(array_unique(array_filter(array_column($d, 'age')))) > 1) return ['jobs' => [], 'full' => false, 'age' => null]; // two coaches share the name
    $r = $here[0] ?? $d[0] ?? null; if (!$r) return ['jobs' => [], 'full' => false, 'age' => null];
    $jobs = []; $age = is_numeric($r['age'] ?? '') ? (int) $r['age'] : null;
    if (!$here && $r['school'] !== '' && (int) $r['first'] > 1980 && (int) $r['first'] < Tracker::YEAR) $jobs[] = [$r['school'], $r['role'], $r['first'] . '-' . (Tracker::YEAR - 1)];
    // Listed here under another job title: an assistant who was just promoted.
    if ($here && !in_array('HC', preg_split('#[/,\s]+#', strtoupper($r['role'])), true) && (int) $r['first'] > 1980 && (int) $r['first'] < Tracker::YEAR) $jobs[] = [$r['school'], $r['role'], $r['first'] . '-' . (Tracker::YEAR - 1)];
    $out = [];
    foreach (array_merge($jobs, $r['past'] ?? []) as [$sch, $role, $years]) {
      if ($sch === '' || $role === '' || !preg_match('/^\'?(\d{2,4})(?:-(\d{2,4}))?$/', trim($years), $m)) continue;
      $full = fn($v) => strlen($v) === 4 ? (int) $v : (int) $v + ((int) $v > 50 ? 1900 : 2000);
      $from = $full($m[1]); $to = isset($m[2]) ? $full($m[2]) : $from; $place = self::place($sch); if ($place === '' || $to < $from) continue;
      $out[] = ['ab' => $sch, 'place' => $place, 'raw' => $role, 'roles' => array_map(fn($p) => preg_replace('/^CO-/', '', $p), explode('/', strtoupper($role))), 'from' => $from, 'to' => $to, 'n' => $to - $from + 1];
    }
    return ['jobs' => $out, 'full' => $age && $out && count($r['past'] ?? []) < 7 && $age - (Tracker::YEAR - 1 - min(array_column($out, 'from'))) <= 30, 'age' => $age];
  }
  private static function place(string $ab): string { return Db::val("SELECT name FROM schools WHERE LOWER(ab)=LOWER(?)", [$ab]) ?? (self::PLACES[$ab] ?? ''); }
  private static function last(string $n, bool $first = false): string { $p = preg_split('/\s+/', trim(preg_replace('/,?\s+(Jr|Sr|II|III|IV)\.?$/i', '', $n))); return $first ? $p[0] : end($p); }
  private static function title(array $j): string {
    $co = str_starts_with(strtoupper($j['raw']), 'CO-') ? 'co-' : '';
    foreach ($j['roles'] as $r) if ($r !== 'AHC' && isset(self::TITLES[$r])) return $co . self::TITLES[$r];
    return self::TITLES[$j['roles'][0]] ?? 'an assistant';
  }
  /** Joins back-to-back jobs at the same place into one span. */
  private static function merge(array $jobs): array {
    $out = [];
    foreach ($jobs as $j) { $k = count($out) - 1; if ($k >= 0 && $out[$k]['ab'] === $j['ab'] && $j['to'] >= $out[$k]['from'] - 1) $out[$k]['from'] = min($out[$k]['from'], $j['from']); else $out[] = $j; }
    return $out;
  }
  private static function span(int $a, int $b): string { return $a === $b ? (string) $a : $a . '-' . ($a < 2000 && $b >= 2000 ? $b : substr((string) $b, 2)); }
  /** "at Duke (2022-23) and Penn State (2014-17)", with "in" for the NFL. */
  private static function stops(array $jobs): string {
    $by = []; foreach ($jobs as $j) $by[$j['ab']][] = $j; // two stints at one place read as one stop
    $mixed = isset($by['NFL']) && count($by) > 1; $x = []; $i = 0;
    foreach ($by as $g) { $j = $g[0]; $x[] = ($i++ === 0 || $mixed ? ($j['ab'] === 'NFL' ? 'in ' : 'at ') : '') . $j['place'] . ' (' . implode(', ', array_map(fn($k) => self::span($k['from'], $k['to']), $g)) . ')'; }
    return self::join($x);
  }
  private static function pl(int $n, string $w): string { return $n === 1 ? $w : $w . 's'; }
  private static function join(array $x): string { $l = array_pop($x); return $x ? implode(', ', $x) . ' and ' . $l : $l; }
  private static function person(string $pos): string { return ['QB' => 'quarterback', 'RB' => 'running back', 'WR' => 'receiver', 'TE' => 'tight end', 'OL' => 'lineman', 'DL' => 'lineman', 'LB' => 'linebacker', 'DB' => 'defensive back'][$pos] ?? 'player'; }
}
