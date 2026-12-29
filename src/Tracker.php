<?php
/**
 * Coach tracker ("7 Coaches NEW" sheet): who calls the offense and defense at each school in 2027, their style and numbers.
 * sync() pulls the tracker into coach_profiles, one JSON row per school. If the tracker can't be read, the last good copy stays.
 */
final class Tracker {
  const SHEET = '14lIvm5CnYIGNRS0V3vG71HXL5_R2XuBxPOh6Cs1HbKA';
  const YEAR = 2027;            // the season every room and staff is projected for
  const HISTORY = 3;            // seasons of play-calling history to show
  const TABS = ['feed' => "'Play Caller Feed'!A1:BN", 'history' => "'Profile History'!A1:X", 'staff' => 'Assignments!A1:S', 'ratings' => 'Ratings!A3:P', 'model' => "'Model Numbers'!A3:S5"];

  /** Plain-English style notes. First match wins, so specific names come before general ones. */
  const STYLES = [
    'Offense' => [
      'triple option' => 'Option football. The quarterback reads defenders and runs or pitches; passes are rare.',
      'run-and-shoot' => 'Four receivers who adjust their routes to the coverage. Very pass-heavy.',
      'air raid' => 'Pass-first spread with three or four receivers and quick decisions for the quarterback.',
      'dirt raid' => 'Air Raid formations with a heavier run game.',
      'veer-and-shoot' => 'Very wide receiver splits, tempo and deep shots off the run game.',
      'slow mesh' => 'The quarterback rides the handoff a beat longer to read the defense before giving or throwing.',
      'go-go' => 'Option principles from spread looks, with extra backs in motion.',
      'pistol' => 'Quarterback in a short shotgun with the back behind, which keeps the downhill run game.',
      'spread option' => 'Spread formations where the quarterback is a real part of the run game.',
      'rpo' => 'Run-pass options. The quarterback reads a defender and hands off or throws quickly.',
      'wide zone' => 'Outside zone runs that set up play-action and bootlegs.',
      'inside zone' => 'Spread formations built around downhill zone runs.',
      'heavy 12' => 'Two-tight-end sets, a physical run game and play-action.',
      'play action' => 'Run first, then play-action throws down the field.',
      'motion' => 'Spread looks with heavy pre-snap motion to create matchups.',
      'run heavy' => 'Spread formations that lean on the run.',
      'power spread' => 'Spread formations with a physical, downhill run game.',
      'power' => 'Physical run game with pulling linemen.',
      'run first' => 'Leans on the run to set up the pass.', 'run-first' => 'Leans on the run to set up the pass.',
      'pass heavy' => 'Spread formations that lean on the pass.',
      'tempo' => 'Spread formations at a fast pace, which adds snaps.',
      'balanced' => 'Spread formations with an even run and pass mix.',
      'pro spread' => 'Pro-style passing concepts run from spread formations.',
      'pro style' => 'NFL-style concepts, varied formations and work under center.', 'pro-style' => 'NFL-style concepts, varied formations and work under center.',
      'multiple' => 'Changes formations and personnel from week to week.',
      'spread' => 'Three or more receivers to space the field.',
    ],
    'Defense' => [
      'tampa 2' => 'Two deep safeties, with the middle linebacker dropping deep in coverage.',
      '3-3-5' => 'Three linemen, three linebackers and five defensive backs.',
      '4-2-5' => 'Four linemen, two linebackers and five defensive backs.',
      '3-4' => 'Three linemen, with outside linebackers who often rush the passer.',
      '4-3' => 'Four linemen and three linebackers.',
      'multiple' => 'Changes fronts from week to week.',
    ],
  ];

  // ---------- reading ----------
  /** One school's profile, or null when the tracker hasn't been synced yet. */
  public static function profile(string $ab): ?array {
    try { $j = Db::val("SELECT data FROM coach_profiles WHERE LOWER(school)=LOWER(?)", [$ab]); }
    catch (Throwable $e) { return null; } // table not created until the first sync after the update
    return $j ? json_decode($j, true) : null;
  }
  /** Defensive scheme of the 2027 play-caller; null when unknown. */
  public static function scheme(string $ab): ?string {
    $s = self::profile($ab)['def']['style'] ?? '';
    return $s === '' ? null : $s;
  }

  // ---------- syncing ----------
  public static function sync(): string {
    try {
      Db::migrate(); // adds coach_profiles on servers installed before it existed
      $id = cfg('sheets')['coaches'] ?? self::SHEET;
      $t = [];
      foreach (self::TABS as $k => $range) $t[$k] = Sheets::table($id, $range);
      $n = self::store(self::build($t));
      set_setting('tracker_sync', now()); set_setting('tracker_error', '');
      return (string) $n;
    } catch (Throwable $e) {
      try { set_setting('tracker_error', substr($e->getMessage(), 0, 400)); } catch (Throwable $e2) {}
      return 'failed: ' . $e->getMessage();
    }
  }
  public static function store(array $profiles): int {
    foreach ($profiles as $ab => $p) Db::upsert('coach_profiles', ['school' => $ab, 'data' => json_encode($p, JSON_UNESCAPED_UNICODE), 'synced_at' => now()], 'school');
    return count($profiles);
  }

  /** $t: feed, history, staff, ratings and model rows as associative arrays. Returns [school => profile]. */
  public static function build(array $t): array {
    $need = ['Team ID', 'Offensive Play Caller', 'Defensive Play Caller', 'Next Offensive Play Caller', 'Next Defensive Play Caller', 'Off. Numbers Basis', 'Def. Numbers Basis', 'Model Run %', 'Model Havoc %'];
    if ($miss = array_diff($need, array_keys($t['feed'][0] ?? []))) throw new RuntimeException('Play Caller Feed is missing columns: ' . implode(', ', $miss));
    $feed = array_filter($t['feed'], fn($r) => $r['Team ID'] !== '' && !self::broken($r)); // a sheet caught mid-recalculation keeps its last good copy
    if (count($feed) < 100) throw new RuntimeException('Play Caller Feed has only ' . count($feed) . ' usable rows');
    $hist = []; foreach ($t['history'] as $r) if ($r['Coach ID'] !== '') $hist[$r['Role']][$r['Coach ID']][] = $r;
    $staff = []; foreach ($t['staff'] as $r) if ($r['Team ID'] !== '') $staff[$r['Team ID']][] = $r;
    $rate = []; foreach ($t['ratings'] as $r) $rate[$r['Role']][$r['Coach ID']] = $r;
    $names = []; foreach ($feed as $r) $names[$r['Team ID']] = $r['School'];
    $avg = []; foreach ($t['model'] as $r) if ($r['Play Caller'] === 'FBS average') $avg[$r['Side']] = $r;
    $out = [];
    foreach ($feed as $r) {
      $s = $staff[$r['Team ID']] ?? [];
      $out[$r['Team ID']] = ['hc' => self::head($s, $rate['HC'] ?? []), 'off' => self::caller($r, 'Offense', $s, $hist, $names, $rate), 'def' => self::caller($r, 'Defense', $s, $hist, $names, $rate),
        'avg' => ['run' => self::num($avg['Offense']['Run %'] ?? ''), 'neutral' => self::num($avg['Offense']['Neutral Run %'] ?? ''), 'plays' => self::num($avg['Offense']['Plays/Game'] ?? ''), 'sec' => self::num($avg['Offense']['Sec/Play'] ?? ''),
                  'havoc' => self::num($avg['Defense']['Havoc %'] ?? ''), 'sack' => self::num($avg['Defense']['Sack %'] ?? ''), 'tfl' => self::num($avg['Defense']['TFL %'] ?? ''), 'blitz' => self::num($avg['Defense']['Blitz %'] ?? '')]];
    }
    // Rank the 2027 play-callers who have real games behind their numbers. 1 = most (or fastest).
    foreach (['off' => ['sec' => 1, 'plays' => -1, 'pass' => -1, 'passpg' => -1, 'runpg' => -1, 'rating' => -1], 'def' => ['havoc' => -1, 'sack' => -1, 'tfl' => -1, 'blitz' => -1, 'rating' => -1]] as $side => $cols)
      foreach ($cols as $k => $dir) {
        $v = [];
        foreach ($out as $ab => $p) if ($p[$side]['real'] && $p[$side][$k] !== null) $v[$ab] = $p[$side][$k];
        foreach ($v as $ab => $x) $out[$ab][$side]['rank'][$k] = [1 + count(array_filter($v, fn($y) => $dir > 0 ? $y < $x : $y > $x)), count($v)];
      }
    return $out;
  }

  private static function broken(array $r): bool { foreach ($r as $v) if (preg_match('/^(#(REF|N\/A|VALUE|NAME|DIV|ERROR|NUM|NULL)|Loading)/', (string) $v)) return true; return false; }
  public static function num($v): ?float { $v = str_replace(['%', ','], '', trim((string) $v)); return is_numeric($v) ? (float) $v : null; }
  private static function known($v): string { $v = trim((string) $v); return in_array(strtoupper($v), ['TBD', 'NONE', ''], true) ? '' : $v; }
  private static function name($v): string { return preg_replace('/\s*\(\d{4}\)$/', '', trim((string) $v)); } // "Matt Mitchell (1994)" tells apart two coaches in the sheet

  /** "Dec 2025" -> first season on the job (hires from September on count for the next season). */
  public static function firstSeason(string $hired): ?int {
    $ts = preg_match('/^[A-Z][a-z]{2} \d{4}$/', $hired) ? strtotime("1 $hired") : false;
    return $ts ? (int) date('Y', $ts) + ((int) date('n', $ts) >= 9 ? 1 : 0) : null;
  }
  private static function job(?array $a): array {
    $st = $a['Effective Status'] ?? ''; $first = self::firstSeason($a['Hired'] ?? '');
    $badge = str_starts_with($st, 'Interim') ? 'Interim' : ($st === 'Departing' ? 'Leaving' : ($st === 'Incoming' || ($first !== null && $first >= self::YEAR) ? 'New for ' . self::YEAR : ''));
    if ($badge === '' && $first) { $n = self::YEAR - $first + 1; $badge = self::ord($n) . ' season in ' . self::YEAR; }
    return ['hired' => $a['Hired'] ?? '', 'badge' => $badge];
  }
  public static function ord(int $n): string { return $n . (in_array($n % 100, [11, 12, 13]) ? 'th' : (['th', 'st', 'nd', 'rd'][$n % 10] ?? 'th')); }

  /** The head coach for 2027: an incoming hire first, then the coach in the job, then an interim. */
  private static function head(array $staff, array $rate): ?array {
    $rank = fn($a) => match (true) { $a['Effective Status'] === 'Incoming' => 0, $a['Effective Status'] === 'Active' => 1, str_starts_with($a['Effective Status'], 'Interim') => 2, default => 9 };
    $hc = array_values(array_filter($staff, fn($a) => in_array($a['Role Code'], ['HC', 'Int. HC'], true) && $rank($a) < 9));
    if (!$hc) return null;
    usort($hc, fn($a, $b) => $rank($a) <=> $rank($b));
    $a = $hc[0]; $r = $rate[$a['Coach ID']] ?? null;
    return ['id' => $a['Coach ID'], 'name' => self::name($a['Coach']), 'security' => $a['Job Security'] ?? '', 'rating' => $r && self::num($r['Seasons Counted'] ?? '') > 0 ? self::num($r['Overall Rating (after 2026 grades)'] ?? '') : null] + self::job($a);
  }

  /** The 2027 play-caller for one side: "Next" in the feed when a change is coming, otherwise the current caller. */
  private static function caller(array $r, string $side, array $staff, array $hist, array $names, array $rate): array {
    $o = $side === 'Offense'; $ab = $o ? 'Off.' : 'Def.'; $adj = $o ? 'Offensive' : 'Defensive';
    $next = trim($r["Next $adj Play Caller"] ?? '') !== '';
    $m = $next ? 'Next ' : '';
    $now = self::known($r["$adj Play Caller"]);
    $name = self::known($next ? $r["Next $adj Play Caller"] : $r["$adj Play Caller"]);
    $id = trim($r["$m$ab Caller ID"] ?? ''); $basis = $r["$m$ab Numbers Basis"] ?? '';
    // Their job at this school; the row that carries the play-calling duty wins.
    $rows = array_values(array_filter($staff, fn($a) => $id !== '' && $a['Coach ID'] === $id && !in_array($a['Effective Status'], ['Former'], true)));
    usort($rows, fn($a, $b) => (int) str_starts_with($b['Play Caller'], $side) <=> (int) str_starts_with($a['Play Caller'], $side));
    $job = $rows[0] ?? null;
    $c = ['id' => $id, 'name' => self::name($name), 'role' => $job['Role'] ?? '', 'now' => $next && $now !== '' ? self::name($now) : '', 'style' => self::known($r["$m$ab Style"] ?? ''),
          'real' => str_starts_with($basis, 'Real games'), 'basis' => $basis, 'rank' => [], 'rating' => null] + self::job($job);
    if ($next && $name !== '') $c['badge'] = 'New for ' . self::YEAR;
    $c['about'] = self::about($side, $c['style']);
    // An unnamed caller, or one on the FBS average, has no numbers of their own.
    $has = $name !== '' && $basis !== 'FBS average';
    $g = fn($col) => $has ? self::num($r["{$m}Model $col"] ?? '') : null;
    $rows = $id === '' ? [] : ($hist[$side][$id] ?? []);
    usort($rows, fn($a, $b) => (int) $b['Season'] <=> (int) $a['Season']);
    $c['seasons'] = count($rows);
    $c['history'] = array_map(fn($h) => ['season' => (int) $h['Season'], 'team' => $names[$h['Team ID']] ?? $h['Team Shown'], 'level' => $h['Level (blank = FBS)'], 'style' => self::known($h['Style That Season']), 'label' => $h['Label'],
      'rank' => self::num($h['Pace or Havoc Rank']), 'of' => self::num($h['Teams Ranked']), 'shared' => $h['Play Calling Assumed or Shared'] === 'Yes']
      + ($o ? ['plays' => self::num($h['Plays/Game']), 'run' => self::num($h['Run %']), 'pass' => self::num($h['Pass %'])]
            : ['havoc' => self::num($h['Havoc %']), 'sack' => self::num($h['Sack %']), 'tfl' => self::num($h['TFL %']), 'blitz' => self::num($h['Blitz %'])]), array_slice($rows, 0, self::HISTORY));
    // "Real games" in the feed can be all FCS. Only coaches with FBS games are ranked, and only graded ones show a rating (the tracker starts everyone at 4.0).
    $c['fbs'] = array_sum(array_map(fn($h) => $h['Level (blank = FBS)'] === '' ? (int) $h['Games'] : 0, $rows));
    $c['real'] = $c['real'] && $c['fbs'] >= 4;
    $q = $rate[$side][$id] ?? null;
    if ($c['real'] && $q && (self::num($q['2026 Grade']) !== null || self::num($q['Seasons Counted']) > 0)) $c['rating'] = self::num($r["$m$ab Rating (1-10)"] ?? '');
    if ($o) {
      $c += ['label' => $has ? $r["{$m}Model Pace"] : '', 'sec' => $g('Sec/Play'), 'plays' => $g('Plays/Game'), 'run' => $g('Run %'), 'neutral' => $g('Neutral Run %')];
      $c['pass'] = $c['run'] === null ? null : round(100 - $c['run'], 1);
      $c['runpg'] = $c['run'] === null || $c['plays'] === null ? null : round($c['plays'] * $c['run'] / 100, 1);
      $c['passpg'] = $c['runpg'] === null ? null : round($c['plays'] - $c['runpg'], 1);
    } else {
      // The model fills a missing blitz rate with the FBS average, so take blitz only from a season it was measured.
      $blitz = array_values(array_filter(array_column($c['history'], 'blitz'), fn($b) => $b !== null));
      $c += ['label' => $has ? $r["{$m}Model Aggressiveness"] : '', 'havoc' => $g('Havoc %'), 'sack' => $g('Sack %'), 'tfl' => $g('TFL %'), 'blitz' => $has ? ($blitz[0] ?? null) : null];
    }
    return $c;
  }
  public static function about(string $side, string $style): string {
    $s = strtolower($style);
    foreach (self::STYLES[$side] as $k => $txt) if ($s !== '' && str_contains($s, $k)) return $txt;
    return '';
  }

  // ---------- what it means for the player ----------
  /** $share: the player's projected share of carries (RB) or targets (WR, TE).
   *  1-3 short lines tying the play-caller's numbers to the player's position. Every number comes from the tracker. */
  public static function means(array $p, string $pos, int $share = 0): array {
    $out = [];
    $rk = fn($c, $k, $word) => isset($c['rank'][$k]) ? ', ' . self::ord($c['rank'][$k][0]) . " $word of {$c['rank'][$k][1]} FBS play-callers" : '';
    if (in_array($pos, Dossier::OFF, true)) {
      $c = $p['off']; if ($c['plays'] === null || $c['run'] === null) return [];
      $n = fn($x) => (string) round($x);
      if ($pos === 'RB') $out[] = 'About ' . $n($c['runpg']) . ' run plays a game to share' . $rk($c, 'runpg', 'most') . '.';
      elseif ($pos === 'OL') $out[] = 'About ' . $n($c['runpg']) . ' run-blocking and ' . $n($c['passpg']) . ' pass-blocking snaps a game.';
      else $out[] = 'About ' . $n($c['passpg']) . ' pass plays a game' . $rk($c, 'passpg', 'most') . '.';
      if ($pos === 'RB' && $share > 0) $out[] = "At a projected $share% of the carries, that is roughly " . $n($c['runpg'] * $share / 100) . ' a game.';
      if (in_array($pos, ['WR', 'TE'], true) && $share > 0) $out[] = "At a projected $share% target share, that is roughly " . $n($c['passpg'] * $share / 100) . ' targets a game.';
      if (in_array($c['label'], ['Very Fast', 'Fast'], true)) $out[] = ucfirst(strtolower($c['label'])) . " tempo ({$c['sec']} seconds a play)" . $rk($c, 'sec', 'fastest') . '. Tempo tests conditioning and gives a defense less time to substitute.';
      elseif (in_array($c['label'], ['Very Slow', 'Slow'], true)) $out[] = ucfirst(strtolower($c['label'])) . " tempo ({$c['sec']} seconds a play), so each snap counts for more.";
      $d = $c['neutral'] !== null && $p['avg']['neutral'] !== null ? $c['neutral'] - $p['avg']['neutral'] : 0;
      if (abs($d) >= 4) $out[] = 'Leans ' . ($d > 0 ? 'run' : 'pass') . " in neutral situations: {$c['neutral']}% run, against an FBS average of {$p['avg']['neutral']}%.";
    } elseif (in_array($pos, Dossier::DEF, true)) {
      $c = $p['def']; if ($c['havoc'] === null) return [];
      if ($pos === 'DB' && preg_match('/^(multiple )?\d-\d-5/i', $c['style'])) $out[] = 'Five defensive backs in the base look, so the nickel plays close to full-time.';
      if ($pos === 'DL' && $c['sack'] !== null) $out[] = "Sacks on {$c['sack']}% of opponent plays" . $rk($c, 'sack', 'highest') . '.';
      if ($pos !== 'DB' && $c['tfl'] !== null) $out[] = "Tackles for loss on {$c['tfl']}% of opponent plays" . $rk($c, 'tfl', 'highest') . '.';
      if ($pos !== 'DL' && $c['blitz'] !== null) $out[] = "Blitzed on {$c['blitz']}% of plays in the latest season measured, against an FBS average of {$p['avg']['blitz']}%.";
      if ($pos === 'DB' || count($out) < 2) $out[] = "Havoc on {$c['havoc']}% of opponent plays" . $rk($c, 'havoc', 'highest') . '.';
    }
    return $out;
  }
  /** One line for written updates, e.g. "Collin Klein (Head Coach), Power Spread, 58% run, fast pace, new for 2027". */
  public static function line(array $c, bool $off): string {
    if ($c['name'] === '') return 'not named yet for ' . self::YEAR;
    $bits = array_filter([$c['style'], $off ? ($c['run'] !== null ? round($c['run']) . '% run, ' . (100 - round($c['run'])) . '% pass' : '') : ($c['havoc'] !== null ? $c['havoc'] . '% havoc rate' : ''),
      $c['label'] ? strtolower($c['label']) . ($off ? ' pace' : '') : '', str_starts_with($c['badge'], 'New') ? strtolower($c['badge']) : '']);
    if ($c['name'] !== '' && $c['basis'] === 'Estimate') $bits[] = 'numbers are estimates';
    return $c['name'] . ($c['role'] ? " ({$c['role']})" : '') . ($bits ? ', ' . implode(', ', $bits) : '');
  }
}
