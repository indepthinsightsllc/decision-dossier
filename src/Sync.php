<?php
/** Pulls the position sheets and 700 MASTER into the local cache. Run by cron every 15 minutes. */
final class Sync {
  // Columns the app needs; everything else in the sheets is ignored to keep the cache small.
  const KEEP = ['ID','Name','Pos','Pos2','School','Prev School','Portal','Enter Date','Signed','Sign Date','WD','NFL','Retire','Year','Level','Conf',
    'R-Yr','R-Star','R-Rate','State','HT','WT','YER','OVER','KICK','PUNT','LGSN','DC1','Status','StatusUp','PT/Role Tag','Snaps TY',
    'Pass%','Run%','Targ%','OL%','DEF%','LS%','Kick%','Punt%','slot_rate','targets',
    'snap_counts_lt','snap_counts_lg','snap_counts_ce','snap_counts_rg','snap_counts_rt',
    'snap_counts_dl_a_gap','snap_counts_dl_b_gap','snap_counts_dl_over_t','snap_counts_dl_outside_t'];
  /** MySQL refuses text longer than its column, which would stop the whole sync over one school typed out in full. */
  private static function cut(string $s, int $n): string { return mb_substr($s, 0, $n); }
  public static function players(string $group, array $rows): int {
    $n = 0; $t = now();
    foreach ($rows as $r) {
      if (empty($r['ID']) || empty($r['Name'])) continue;
      $keep = array_intersect_key($r, array_flip(self::KEEP));
      Db::upsert('sheet_players', ['id' => $r['ID'], 'pos_group' => $group, 'name' => self::cut($r['Name'], 120), 'school' => self::cut($r['School'] ?? '', 12), 'data' => json_encode($keep), 'synced_at' => $t], 'id');
      $n++;
    }
    return $n;
  }
  public static function schools(array $vals): int {
    // Schools tab has a banner row above the header row.
    $rows = Sheets::assoc(array_slice($vals, 1)); $t = now(); $n = 0;
    foreach ($rows as $r) {
      if (empty($r['Abbreviation'])) continue;
      $r['Status'] = $r['Status'] ?? '';
      Db::upsert('schools', ['ab' => $r['Abbreviation'], 'name' => $r['School Name'], 'level' => $r['Level'], 'data' => json_encode($r), 'synced_at' => $t], 'ab'); $n++;
    }
    return $n;
  }
  public static function coaches(array $vals): int {
    Db::q("DELETE FROM coaches"); $n = 0;
    foreach (array_slice($vals, 2) as $r) {
      if (empty($r[0]) || (empty($r[3]) && empty($r[12]))) continue; // a coach between jobs still has a career history
      Db::insert('coaches', ['school' => self::cut($r[3] ?? '', 12), 'role' => self::cut($r[4] ?? '', 20), 'name' => self::cut($r[0], 120), 'data' => json_encode([
        'hired' => $r[8] ?? '', 'first' => $r[9] ?? '', 'tenure' => $r[10] ?? '', 'status' => $r[11] ?? '',
        'age' => $r[2] ?? '',
        'past' => array_values(array_filter(array_map(fn($i) => [$r[$i] ?? '', $r[$i + 1] ?? '', $r[$i + 2] ?? ''], range(12, 30, 3)), fn($p) => $p[0] !== ''))])]);
      $n++;
    }
    return $n;
  }
  /** Full sync from Google. */
  public static function run(): array {
    $out = [];
    foreach (cfg('sheets')['positions'] as $g => $s) $out[$g] = self::players($g, Sheets::table($s['id'], $s['tab'] . '!A1:KZ'));
    $m = cfg('sheets')['master'];
    $out['schools'] = self::schools(self::raw($m, 'Schools!A1:CZ'));
    $out['coaches'] = self::coaches(self::raw($m, "'Coaches Import'!A1:AJ"));
    $out['season'] = self::season(self::raw(cfg('sheets')['positions']['QB']['id'], 'Control!A1:F10'));
    $out['tracker'] = Tracker::sync(); // never stops the rest of the sync
    $out['coach_issues'] = count(self::coachCheck());
    Predictor::buildCurves();
    set_setting('last_sync', now());
    return $out;
  }
  /** Flags FBS schools where the Schools tab and Coaches Import disagree on the head coach or coordinators. Shown in the admin. */
  public static function coachCheck(): array {
    $norm = fn($n) => preg_replace('/[^a-z]/', '', strtolower(preg_replace('/\b(jr|sr|ii|iii|iv)\b\.?/i', '', (string) $n)));
    $issues = [];
    foreach (Db::all("SELECT ab,name,data FROM schools WHERE LOWER(level)='fbs' ORDER BY name") as $s) {
      $d = json_decode($s['data'], true);
      $hc = Dossier::coach($s['ab'], ['HC']); $oc = Dossier::coach($s['ab'], ['OC']); $dc = Dossier::coach($s['ab'], ['DC']);
      $all = array_map(fn($r) => $norm($r['name']), Db::all("SELECT name FROM coaches WHERE LOWER(school)=LOWER(?)", [$s['ab']]));
      $hcS = trim($d['Head Coach'] ?? '');
      if (!$hc && in_array(strtoupper($hcS), ['', 'TBD'], true)) {}
      elseif (!$hc) $issues[] = [$s['name'], 'Head coach', "Schools tab: $hcS", 'No HC row in Coaches Import'];
      elseif ($hcS && $norm($hcS) !== $norm($hc['n'])) $issues[] = [$s['name'], 'Head coach', "Schools tab: $hcS", "Coaches Import: {$hc['n']}"];
      foreach ([['OFF Play Caller', $oc, 'OC', 'Offense play caller'], ['DEF Play Caller', $dc, 'DC', 'Defense play caller']] as [$col, $co, $r, $lab]) {
        $pc = trim($d[$col] ?? '');
        if ($pc === '' || strtoupper($pc) === 'TBD' || strtoupper($pc) === 'NULL') continue;
        if (!in_array($norm($pc), $all, true)) $issues[] = [$s['name'], $lab, "Schools tab: $pc", 'Not on this school in Coaches Import'];
        elseif ($co && $norm($pc) !== $norm($co['n']) && $norm($pc) !== $norm($hc['n'] ?? '')) $issues[] = [$s['name'], $lab, "Schools tab: $pc", "Coaches Import $r: {$co['n']}"];
      }
    }
    set_setting('coach_issues', json_encode($issues));
    return $issues;
  }
  /** The sheets' Control tab holds the current season (26 now, 27 after late February). */
  public static function season(array $vals): string {
    foreach ($vals as $r) foreach ($r as $v) if (preg_match('/^(?:20)?(2\d)$/', trim((string) $v), $mm)) { set_setting('season', $mm[1]); return $mm[1]; }
    return setting('season') ?? '26';
  }
  private static function raw(string $id, string $range): array { return Sheets::values($id, $range); }
}
