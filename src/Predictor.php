<?php
/**
 * Playing Time Predictor. Implements the spec in "Decision Dossier: Playing Time Predictor spec".
 * Rooms are built from cached sheet rows; each player gets an adjusted rating (used only for ranking,
 * never shown), the room is simulated N times, and rank -> playing time comes from empirical FBS curves.
 */
final class Predictor {
  // Rating column per sheet group (KP and LS sheets have no OVER).
  const RATING = ['KP' => null, 'LS' => 'LGSN'];
  // Share column that the empirical curve is built from, and the headline metric.
  const GROUPS = [
    'QB' => ['share' => 'Pass%', 'headline' => 'start', 'label' => 'Chance to start'],
    'RB' => ['share' => 'Run%',  'headline' => 'share', 'label' => 'Projected carry share'],
    'WR' => ['share' => 'Targ%', 'headline' => 'share', 'label' => 'Projected target share'],
    'TE' => ['share' => 'Targ%', 'headline' => 'share', 'label' => 'Projected target share'],
    'OL' => ['share' => 'OL%',   'headline' => 'start', 'label' => 'Chance to start'],
    'DL' => ['share' => 'DEF%',  'headline' => 'share', 'label' => 'Projected snap share'],
    'LB' => ['share' => 'DEF%',  'headline' => 'share', 'label' => 'Projected snap share'],
    'DB' => ['share' => 'DEF%',  'headline' => 'share', 'label' => 'Projected snap share'],
    'KP' => ['share' => null,    'headline' => 'start', 'label' => 'Chance to start'],
    'LS' => ['share' => 'LS%',   'headline' => 'start', 'label' => 'Chance to start'],
  ];
  const EXP = ['Full-Time'=>0.75,'Starter'=>0.75,'Co-Starter'=>0.6,'1/2'=>0.6,'2/3'=>0.5,'1/3'=>0.4,'Rotational'=>0.4,'1/4'=>0.3,
               'Injured'=>0.3,'1/5'=>0.25,'Spot Duty'=>0.25,'Backup'=>0.15,'Spell'=>0.15];
  const DEV = ['FR' => 0.5, 'SO' => 0.3, 'JR' => 0.1];
  const N = 5000;

  /** Season from the sheets' Control tab: while 26, YER counts the current season. */
  public static function minYer(): int { return ((int) (setting('season') ?? 26)) >= 27 ? 1 : 2; }

  public static function f($x): float { return is_numeric($x) ? (float) $x : 0.0; }

  public static function rating(array $r, string $group): float {
    if ($group === 'KP') return self::f(($r['Pos2'] ?: $r['Pos']) === 'P' ? ($r['PUNT'] ?? 0) : ($r['KICK'] ?? 0));
    return self::f($r[self::RATING[$group] ?? 'OVER'] ?? 0);
  }

  /** Detailed position used to narrow the room (Pos2, with alignment fallback). */
  public static function detail(array $r, string $group): string {
    $d = trim($r['Pos2'] ?? '') ?: trim($r['Pos'] ?? '');
    $f = fn($k) => self::f($r[$k] ?? 0);
    switch ($group) {
      case 'DL':
        if (in_array($d, ['DT','NT','DE','EDGE'])) return $d;
        $in = $f('snap_counts_dl_a_gap') + $f('snap_counts_dl_b_gap') + $f('snap_counts_dl_over_t'); $out = $f('snap_counts_dl_outside_t');
        return ($in + $out > 20) ? ($in >= $out ? 'DT' : 'EDGE') : 'DT';
      case 'LB': return in_array($d, ['OLB','EDGE']) ? $d : (in_array($d, ['ILB','MLB']) ? $d : 'LB');
      case 'DB': return in_array($d, ['CB','SCB','SS','FS','S']) ? $d : 'DB';
      case 'OL':
        $s = ['LT'=>$f('snap_counts_lt'),'LG'=>$f('snap_counts_lg'),'C'=>$f('snap_counts_ce'),'RG'=>$f('snap_counts_rg'),'RT'=>$f('snap_counts_rt')];
        arsort($s); return array_sum($s) > 20 ? array_key_first($s) : ($d ?: 'OL');
      case 'KP': return ($d === 'P') ? 'P' : 'K';
      default: return $d ?: $group;
    }
  }

  /** Which detailed positions compete with each other. */
  public static function subgroup(string $group, string $detail): string {
    $map = [
      'DL' => ['DT'=>'interior','NT'=>'interior','DE'=>'edge','EDGE'=>'edge'],
      'LB' => ['ILB'=>'middle','MLB'=>'middle','LB'=>'middle','OLB'=>'outside','EDGE'=>'outside'],
      'DB' => ['CB'=>'CB','SCB'=>'SCB','SS'=>'S','FS'=>'S','S'=>'S','DB'=>'DB'],
      'OL' => ['LT'=>'tackle','RT'=>'tackle','LG'=>'interior','C'=>'interior','RG'=>'interior','OL'=>'interior'],
      'KP' => ['K'=>'K','P'=>'P'],
    ];
    return $map[$group][$detail] ?? $group;
  }

  public static function front(string $defStyle): int {
    return (str_starts_with($defStyle, '3') || str_contains($defStyle, 'Tite')) ? 3 : 4;
  }

  /** Starting spots for a room, from the school's scheme where it matters. */
  public static function starters(string $group, string $sub, string $defStyle): int {
    $front = self::front($defStyle); $five = str_contains($defStyle, '-5');
    return match ($group) {
      'QB','TE','KP','LS' => 1, 'RB' => 1, 'WR' => 3,
      'OL' => $sub === 'tackle' ? 2 : 3,
      'DL' => $sub === 'interior' ? ($front === 3 ? 3 : 2) : 2,
      'LB' => $sub === 'outside' ? ($front === 3 && !$five ? 2 : 0) : (str_starts_with($defStyle, '4-3') ? 3 : ($defStyle === '3-4' ? 2 : 2)),
      'DB' => match ($sub) { 'CB' => 2, 'SCB' => $five ? 1 : 0, 'S' => 2, default => 2 },
      default => 1,
    };
  }

  public static function status(array $r): string {
    if (($r['NFL'] ?? '') === 'TRUE') return 'NFL Draft';
    $yer = trim($r['YER'] ?? '');
    if ($yer === '' || (int) $yer < self::minYer()) return 'Out of eligibility';
    // A committed transfer is moved in the sheet: School = new school, Prev School = old school, Portal and Signed TRUE.
    // So a signed portal player listed at this school is an incoming transfer, not a departure.
    if (($r['Portal'] ?? '') === 'TRUE' && ($r['WD'] ?? '') !== 'TRUE') {
      if (($r['Signed'] ?? '') !== 'TRUE') return 'In portal';
      return trim($r['Prev School'] ?? '') !== '' && ($r['Prev School'] ?? '') !== ($r['School'] ?? '') ? 'Incoming transfer' : 'Signed elsewhere';
    }
    if (($r['R-Yr'] ?? '') === '27') return 'Incoming recruit';
    if (($r['Signed'] ?? '') === 'TRUE') return 'Incoming transfer';
    return 'Returning';
  }

  /** Recruiting stars from R-Star: 1-5, 'NR' when the sheet shows '-', null when blank. */
  public static function stars(array $r) { $v = trim((string) ($r['R-Star'] ?? '')); return ctype_digit($v) && $v !== '0' ? (int) $v : ($v === '-' ? 'NR' : null); }

  /** Average share by rank across FBS rooms. Built during sync and stored in settings. */
  public static function buildCurves(): array {
    $schools = Db::all("SELECT ab, data FROM schools WHERE level='fbs'");
    $curves = [];
    foreach (self::GROUPS as $g => $cfg) {
      if (!$cfg['share']) continue;
      $rows = array_map(fn($x) => json_decode($x['data'], true), Db::all("SELECT data FROM sheet_players WHERE pos_group=?", [$g]));
      $bySchool = [];
      foreach ($rows as $r) $bySchool[$r['School'] ?? ''][] = $r;
      $acc = [];
      foreach ($schools as $s) {
        $style = json_decode($s['data'], true)['DEF Style'] ?? '';
        $rooms = [];
        foreach ($bySchool[$s['ab']] ?? [] as $r) $rooms[self::subgroup($g, self::detail($r, $g))][] = self::f($r[$cfg['share']] ?? 0);
        foreach ($rooms as $sub => $vals) {
          rsort($vals); $key = "$g|$sub|" . (in_array($g, ['DL','LB','DB']) ? self::front($style) : 0);
          foreach (array_slice($vals, 0, 10) as $i => $v) $acc[$key][$i][] = $v;
        }
      }
      foreach ($acc as $key => $ranks) $curves[$key] = array_map(fn($a) => round(array_sum($a) / max(1, count($a)), 4), $ranks);
    }
    set_setting('curves', json_encode($curves));
    return $curves;
  }

  /**
   * Predict one client's 2027 room at one school.
   * $client: ['sheet' => row, 'group' => 'QB', 'rating' => float|null, 'role' => PT/Role Tag override|null]
   * (overrides are for players our sheets lack data on, e.g. D2 transfers)
   */
  public static function room(array $client, string $school, int $seed = 7): array {
    $g = $client['group']; $me = $client['sheet'];
    $det = self::detail($me, $g); $sub = self::subgroup($g, $det);
    $sch = json_decode(Db::val("SELECT data FROM schools WHERE ab=?", [$school]) ?? '{}', true);
    $style = Tracker::scheme($school) ?? ($sch['DEF Style'] ?? '4-2-5'); // the 2027 defensive play-caller's scheme when known
    $newStaff = in_array($sch['Status'] ?? '', ['New Hire','Interim']);
    // EDGE players: show the whole defensive line plus the team's OLBs, and compete against every edge rusher (DE, EDGE, OLB).
    $edge = $det === 'EDGE' && in_array($g, ['DL', 'LB'], true);
    $rows = $edge
      ? array_map(fn($x) => json_decode($x['data'], true) + ['_g' => $x['pos_group']], Db::all("SELECT pos_group, data FROM sheet_players WHERE pos_group IN ('DL','LB') AND school=?", [$school]))
      : array_map(fn($x) => json_decode($x['data'], true) + ['_g' => $g], Db::all("SELECT data FROM sheet_players WHERE pos_group=? AND school=?", [$g, $school]));
    $current = []; $pool = [];
    foreach ($rows as $r) {
      if (($r['ID'] ?? '') === ($me['ID'] ?? '-')) continue;
      $rg = $r['_g']; $d = self::detail($r, $rg);
      if ($edge) {
        if ($rg === 'LB' && !in_array($d, ['OLB', 'EDGE'], true)) continue;     // only OLBs from the linebacker room
        $competes = $rg === 'LB' || self::subgroup('DL', $d) === 'edge';
      } else {
        if (self::subgroup($g, $d) !== $sub && !($g === 'DB' && $d === 'DB')) continue;
        $competes = true;
      }
      $st = self::status($r); $rt = self::rating($r, $rg);
      $current[] = ['name' => $r['Name'], 'pos' => $d, 'yr' => $r['Year'] ?? '', 'rating' => $rt, 'dc' => $r['DC1'] ?? '', 'role' => $r['PT/Role Tag'] ?? '',
                    'prev' => $r['Prev School'] ?? '', 'stars' => self::stars($r), 'share' => round(100 * self::f($r[self::GROUPS[$g]['share'] ?? ''] ?? 0)), 'status' => $st];
      if (!$competes || !in_array($st, ['Returning','Incoming recruit','Incoming transfer'])) continue;
      $ret = $st === 'Returning';
      $pool[] = ['name' => $r['Name'], 'pos' => $d, 'rating' => $rt, 'tag' => $st, 'me' => false, 'stars' => self::stars($r),
        'adj' => $rt + ($ret ? (self::EXP[$r['PT/Role Tag'] ?? ''] ?? 0) : 0.3 * ($st === 'Incoming transfer'))
               + (self::DEV[$ret ? ($r['Year'] ?? '') : 'FR'] ?? 0) + ($ret ? 0.4 * ($newStaff ? 0.5 : 1) : 0),
        'sd' => $st === 'Incoming recruit' ? 1.5 : ($ret ? 0.6 : 1.0)];
    }
    $myRating = $client['rating'] ?? self::rating($me, $g);
    $lvl = strtolower($me['Level'] ?? '');
    $pool[] = ['name' => $me['Name'], 'pos' => $det, 'rating' => $myRating, 'tag' => 'Incoming transfer', 'me' => true, 'stars' => self::stars($me),
      'adj' => $myRating + (!empty($client['role']) ? (self::EXP[$client['role']] ?? 0) : self::blockedExperience($me, $g)),
      'sd' => $lvl === 'fbs' ? 0.9 : 1.3];
    $starters = $edge ? 2 : self::starters($g, $sub, $style);
    $curves = json_decode(setting('curves') ?? '{}', true);
    $curve = $edge ? ($curves['DL|edge|' . self::front($style)] ?? null) : ($curves["$g|$sub|" . (in_array($g, ['DL','LB','DB']) ? self::front($style) : 0)] ?? null);
    mt_srand($seed);
    $n = count($pool); $startC = array_fill(0, $n, 0); $shareT = array_fill(0, $n, 0.0); $rankT = array_fill(0, $n, 0);
    for ($k = 0; $k < self::N; $k++) {
      $score = [];
      foreach ($pool as $i => $p) $score[$i] = $p['adj'] + $p['sd'] * self::gauss();
      arsort($score); $rank = 0;
      foreach ($score as $i => $_) {
        if ($rank < max(1, $starters)) $startC[$i]++;
        $shareT[$i] += $curve[$rank] ?? 0; $rankT[$i] += $rank + 1; $rank++;
      }
    }
    foreach ($pool as $i => &$p) {
      $p['start'] = (int) round(100 * $startC[$i] / self::N);
      $p['share'] = (int) round(100 * $shareT[$i] / self::N);
      $p['avgrank'] = round($rankT[$i] / self::N, 2);
      unset($p['adj'], $p['sd']); // adjusted rating is for ranking only, never shown
    }
    unset($p);
    usort($pool, fn($a, $b) => $a['avgrank'] <=> $b['avgrank']);
    $mine = array_values(array_filter($pool, fn($p) => $p['me']))[0];
    return ['school' => $school, 'group' => $g, 'detail' => $det, 'sub' => $edge ? 'edge' : $sub, 'edge' => $edge, 'starters' => $starters, 'scheme' => $style,
            'headline' => self::GROUPS[$g]['headline'] === 'start' ? $mine['start'] : $mine['share'],
            'label' => self::GROUPS[$g]['label'], 'me' => $mine, 'predicted' => $pool, 'current' => $current];
  }

  /** Experience credit; a backup blocked by much better starters is not penalized for low snaps. */
  public static function blockedExperience(array $me, string $g): float {
    $base = self::EXP[$me['PT/Role Tag'] ?? ''] ?? 0;
    if ($base >= 0.6) return $base;
    $rows = array_map(fn($x) => json_decode($x['data'], true), Db::all("SELECT data FROM sheet_players WHERE pos_group=? AND school=?", [$g, $me['School'] ?? '']));
    $mine = self::rating($me, $g); $ahead = 0;
    foreach ($rows as $r) if (($r['ID'] ?? '') !== ($me['ID'] ?? '') && self::rating($r, $g) > $mine + 1.5 && (self::EXP[$r['PT/Role Tag'] ?? ''] ?? 0) >= 0.6) $ahead++;
    return $ahead ? max($base, 0.6) : $base;
  }

  private static function gauss(): float {
    $u = mt_rand(1, mt_getrandmax()) / mt_getrandmax(); $v = mt_rand(1, mt_getrandmax()) / mt_getrandmax();
    return sqrt(-2 * log($u)) * cos(2 * M_PI * $v);
  }
}
