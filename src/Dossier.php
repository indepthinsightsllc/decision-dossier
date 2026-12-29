<?php
/** Builds the data for one client's Dossier page from cached sheet data and the admin's entries. */
final class Dossier {
  const OFF = ['QB','RB','WR','TE','OL'], DEF = ['DL','LB','DB'];
  public static function client(int $id): ?array {
    $c = Db::one("SELECT * FROM clients WHERE id=?", [$id]); if (!$c) return null;
    $row = Db::one("SELECT data FROM sheet_players WHERE id=?", [$c['sheet_id']]);
    $c['sheet'] = $row ? json_decode($row['data'], true) : null;
    return $c;
  }
  /** Role match is loose because Coaches Import uses OC, co-OC, OC/WR, Co-DC and similar. School codes match case-insensitively (GASt vs GaSt). */
  public static function coach(string $school, array $roles): ?array {
    $rows = Db::all("SELECT * FROM coaches WHERE LOWER(school)=LOWER(?)", [$school]);
    foreach ($roles as $want) {
      $w = strtolower($want);
      $parts = fn($c) => preg_split('#[/,\s]+#', strtolower(str_replace('co-', '', $c['role'])));
      $hit = array_values(array_filter($rows, fn($c) => strtolower($c['role']) === $w))
          ?: array_values(array_filter($rows, fn($c) => $parts($c)[0] === $w))           // OC/QB before HC/OC
          ?: array_values(array_filter($rows, fn($c) => in_array($w, $parts($c), true)));
      if ($hit && strtoupper(trim($hit[0]['name'])) !== 'TBD') {
        $c = $hit[0]; $d = json_decode($c['data'], true);
        $prev = implode(', ', array_map(fn($p) => trim(($p[0] ?? '') . ' ' . ($p[1] ?? '') . ' (' . ($p[2] ?? '') . ')'), array_slice($d['past'] ?? [], 0, 2)));
        return ['n' => $c['name'], 'hired' => $d['hired'] ?? '', 'ten' => is_numeric($d['tenure'] ?? '') ? ((int) $d['tenure'] + 1) . self::ord((int) $d['tenure'] + 1) . ' season' : '', 'st' => $d['status'] ?? '', 'prev' => $prev];
      }
    }
    return null;
  }
  /** Same coach, ignoring case, punctuation and suffixes. */
  public static function same(string $a, string $b): bool {
    $n = fn($s) => preg_replace('/[^a-z]/', '', preg_replace('/\b(jr|sr|ii|iii|iv)\b\.?/', '', strtolower($s)));
    return $n($a) === $n($b);
  }
  public static function logo(string $ab): ?string {
    static $ids = null; $ids ??= json_decode(file_get_contents(__DIR__ . '/../data/espn_ids.json'), true);
    return isset($ids[$ab]) ? "https://a.espncdn.com/i/teamlogos/ncaa/500/{$ids[$ab]}.png" : null;
  }
  private static function ord(int $n): string { return in_array($n % 100, [11,12,13]) ? 'th' : (['th','st','nd','rd'][$n % 10] ?? 'th'); }
  /** Everything the page template needs: D (one entry per offer) and PL (player header). */
  public static function build(array $c): array {
    $me = $c['sheet']; $g = $c['pos_group'];
    $offers = Db::all("SELECT * FROM offers WHERE client_id=? ORDER BY signed DESC, id", [$c['id']]);
    if (array_filter($offers, fn($o) => $o['signed'])) $offers = array_values(array_filter($offers, fn($o) => $o['signed']));
    $D = [];
    foreach ($offers as $o) {
      $s = Db::one("SELECT * FROM schools WHERE ab=?", [$o['school']]); if (!$s) continue;
      $sd = json_decode($s['data'], true);
      $r = Predictor::room(['sheet' => $me, 'group' => $g, 'rating' => $c['rating_override'] !== null ? (float) $c['rating_override'] : null, 'role' => $c['role_override']], $o['school']);
      $hc = self::coach($o['school'], ['HC']) ?? ['n' => $sd['Head Coach'] ?? '', 'hired' => '', 'ten' => '', 'st' => $sd['Status'] ?? '', 'prev' => ''];
      $oc = self::coach($o['school'], ['OC']) ?? ['n' => $sd['OFF Play Caller'] ?? 'TBD', 'prev' => ''];
      $dc = self::coach($o['school'], ['DC']) ?? ['n' => $sd['DEF Play Caller'] ?? 'TBD', 'prev' => ''];
      // The coach tracker is the daily source for the 2027 staff; Coaches Import stays as the fallback.
      $tp = Tracker::profile($o['school']);
      if ($tp && $tp['hc']) $hc = ['n' => $tp['hc']['name'], 'hired' => $tp['hc']['hired'], 'ten' => $tp['hc']['badge'], 'st' => $tp['hc']['security'], 'prev' => self::same($hc['n'], $tp['hc']['name']) ? ($hc['prev'] ?? '') : ''];
      $mi = ($c['lat'] && ($z = Db::one("SELECT lat,lng FROM zips WHERE zip=?", [$sd['Zip'] ?? '']))) ? miles((float) $c['lat'], (float) $c['lng'], (float) $z['lat'], (float) $z['lng']) : null;
      $pred = array_map(fn($p) => ['Name' => $p['name'], 'pos' => $p['pos'], 'OVER' => round($p['rating'], 2), 'tag' => $p['tag'], 'start' => $p['start'], 'snap' => $p['share'], 'me' => $p['me'], 'stars' => $p['stars'] ?? null], $r['predicted']);
      $cur = array_map(fn($p) => ['name' => $p['name'], 'pos' => $p['pos'], 'yr' => $p['yr'], 'over' => $p['rating'], 'dc' => $p['dc'], 'role' => $p['role'], 'prev' => $p['prev'], 'status' => $p['status'], 'defp' => $p['share'], 'stars' => $p['stars'] ?? null], $r['current']);
      $D[] = ['id' => 's' . $o['id'], 'ab' => $o['school'], 'name' => $s['name'], 'mascot' => $sd['Mascot Name'] ?? '', 'city' => trim(($sd['City'] ?? '') . ', ' . ($sd['State'] ?? ''), ', '),
        'conf' => $sd['Conference'] ?? '', 'c1' => $sd['Color'] ?? '#333', 'c2' => $sd['2nd Color'] ?? '#fff', 'stadium' => $sd['Stadium'] ?? '', 'cap' => number_format((int) ($sd['Capacity'] ?? 0)),
        'img' => self::logo($o['school']), 'nil' => $o['nil_amount'] !== null ? (int) $o['nil_amount'] : null, 'nilx' => $o['nil_notes'] ?: 'None yet', 'signed' => (bool) $o['signed'],
        'hc' => $hc, 'oc' => $oc, 'dc' => $dc, 'off' => $sd['OFF Style'] ?? '', 'run' => round(100 * (float) ($sd['Proj OFF Run%'] ?? 0), 1), 'pass_' => round(100 * (float) ($sd['Proj OFF Pass%'] ?? 0), 1),
        'ppg' => $sd['Proj Plays PG'] ?? '', 'coach' => $tp ? Tracker::forClient($tp, $g) + ['means' => Tracker::means($tp, $g, (int) $r['me']['share']), 'story' => HeadCoach::build($o['school'], $tp, $g)] : null, 'dfs' => $r['scheme'], 'mi' => $mi, 'starters' => $r['starters'], 'predicted' => $pred, 'current' => $cur, 'headline' => $r['headline']];
    }
    $metric = Predictor::GROUPS[$g]['headline'] === 'start' ? 'start' : 'snap';
    $lead = Db::val("SELECT name FROM users WHERE id=?", [$c['depth_lead_id']]) ?? '';
    $home = trim(($c['city'] ?? '') . ', ' . ($c['state'] ?? ''), ', ');
    $yer = (int) ($me['YER'] ?? 0) - (Predictor::minYer() - 1);
    $rating = $c['rating_override'] !== null ? (float) $c['rating_override'] : Predictor::rating($me, $g);
    $PL = ['name' => $me['Name'], 'lead' => $lead, 'pos' => $g, 'metric' => $metric, 'metricName' => Predictor::GROUPS[$g]['label'], 'home' => $home . ($c['zip'] ? " ({$c['zip']})" : ''),
      'curLabel' => Predictor::detail($me, $g) === 'EDGE' && in_array($g, ['DL','LB']) ? 'Current defensive line and OLBs, with 2027 status' : '', 'roomShort' => in_array($g, self::DEF) ? Predictor::detail($me, $g) : '', 'room' => in_array($g, self::DEF) ? (Predictor::detail($me, $g) === 'EDGE' ? 'edge rushers (DE, EDGE, OLB)' : Predictor::detail($me, $g)) : '', 'snapcol' => in_array($g, self::DEF), 'poscol' => in_array($g, self::DEF) || $g === 'OL',
      'note' => 'Playing Time Predictor = ' . strtolower(Predictor::GROUPS[$g]['label']) . ' in 2027, from 5,000 simulations of each predicted room. Rooms update live as schools add transfers and signees.',
      'info' => [[$me['Pos2'] ?: $me['Pos'], 'Position'], [trim(($me['HT'] ?? '') . ' · ' . ($me['WT'] ?? ''), ' ·'), 'Height · weight'],
                 [max(0, $yer) . ' year' . ($yer == 1 ? '' : 's'), 'Eligibility left for 2027'], [number_format($rating, 2), 'CFBDepth RATING (0–20)'],
                 [is_int($st = Predictor::stars($me)) ? str_repeat('★', $st) : ($st ?? '—'), 'Recruiting stars'],
                 [$me['School'] ?? '', '2026 role: ' . trim(($me['DC1'] ?? '') . ' ' . ($c['role_override'] ?: ($me['PT/Role Tag'] ?? '')))], [$home ?: '—', 'Hometown']]];
    return ['D' => $D, 'PL' => $PL];
  }
  public static function render(array $data, string $title): string {
    $tpl = file_get_contents(__DIR__ . '/../views/dossier.html');
    $j = fn($x) => str_replace('</', '<\/', json_encode($x, JSON_UNESCAPED_UNICODE));
    return str_replace(['__DATA__', '__PL__', '<title>Decision Dossier example</title>'], [$j($data['D']), $j($data['PL']), '<title>' . h($title) . '</title>'], $tpl);
  }
}
