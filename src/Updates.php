<?php
/**
 * Written updates the Depth Lead can copy and send to the agent or player.
 * initial(): the first look (top 4 schools, competition, things to watch).
 * quick():   a 1-2 line note when a room changes.
 */
final class Updates {
  private static function stars($s): string { return is_int($s) ? " ($s-star)" : ''; }
  private static function pct(int $n, string $metric): string { return $metric === 'start' ? "$n% chance to start" : "$n% projected snap share"; }

  public static function initial(array $c): string {
    $data = Dossier::build($c); $PL = $data['PL']; $D = $data['D'];
    $metric = $PL['metric'];
    $mine = function ($s) use ($PL) { foreach ($s['predicted'] as $p) if ($p['Name'] === $PL['name']) return $p; return ['start' => 0, 'snap' => 0]; };
    usort($D, fn($a, $b) => $mine($b)[$metric] <=> $mine($a)[$metric]);
    $first = explode(' ', $PL['name'])[0];
    if (!$D) return "{$PL['name']}: no current offers yet. We'll send a full look at each room as offers come in.";
    $out = ["{$PL['name']}: initial look at his top " . min(4, count($D)) . ' (' . date('M j') . ')', ''];
    $out[] = 'Ranked by our Playing Time Predictor (' . strtolower($PL['metricName']) . ' in 2027):';
    foreach (array_slice($D, 0, 4) as $i => $s) $out[] = ($i + 1) . ". {$s['name']}: " . $mine($s)[$metric] . '%';
    $out[] = '';
    foreach (array_slice($D, 0, 4) as $i => $s) {
      $m = $mine($s); $v = $m[$metric];
      $rivals = array_values(array_filter($s['predicted'], fn($p) => $p['Name'] !== $PL['name']));
      $top = $rivals[0] ?? null;
      $out[] = strtoupper($s['name']) . ' (' . self::pct($v, $metric) . ')';
      $out[] = $v >= 60 ? "- Projects as the starter. $first is the top-ranked player in the 2027 room."
             : ($v >= 25 ? "- A real competition for the job." : "- An uphill climb for the starting job in 2027.");
      if ($top) {
        $who = "{$top['Name']}" . self::stars($top['stars'] ?? null) . ', RATING ' . number_format($top['OVER'], 2) . ', ' . strtolower($top['tag']);
        $out[] = $top[$metric] >= 10 ? "- Main competition: $who, projects at {$top[$metric]}%." : "- No serious competition projected. Next in line: $who.";
      }
      $gone = array_filter($s['current'], fn($p) => !in_array($p['status'], ['Returning', 'Incoming recruit', 'Incoming transfer']));
      if ($gone) $out[] = '- Leaving the room: ' . implode(', ', array_map(fn($p) => "{$p['name']} ({$p['status']})", array_slice(array_values($gone), 0, 3))) . '.';
      $coord = in_array($PL['pos'], Dossier::DEF) ? $s['dc'] : (in_array($PL['pos'], Dossier::OFF) ? $s['oc'] : null);
      $out[] = '- Staff: HC ' . $s['hc']['n'] . ($s['hc']['st'] ? " ({$s['hc']['st']})" : '') . ($coord && !$s['coach'] ? ', coordinator ' . rtrim($coord['n'], '.') : '') . '.';
      if ($s['coach'] && $coord) { $off = in_array($PL['pos'], Dossier::OFF); $out[] = '- ' . ($off ? 'Offensive' : 'Defensive') . ' play-caller: ' . Tracker::line($s['coach'][$off ? 'off' : 'def'], $off) . '.'; }
      $out[] = '- ' . ($s['mi'] !== null ? number_format($s['mi']) . ' miles from home. ' : '') . 'NIL: ' . ($s['nil'] !== null ? '$' . number_format($s['nil']) : 'TBD') . '.';
      $out[] = '';
    }
    $out[] = 'Things to watch:';
    $out[] = '- Portal additions and 2027 signees at his position in each room. We track these daily and will flag any change.';
    $out[] = '- Coaching moves at each school during the carousel.';
    $out[] = '';
    $out[] = 'Full Dossier: ' . rtrim((string) cfg('base_url'), '/') . '/d/' . $c['token'] . ' (same passcode).';
    return implode("\n", $out);
  }

  /** 1-2 lines for the agent or player, from one offer's alert messages. */
  public static function quick(string $player, string $school, array $msgs, ?int $before, ?int $after): string {
    $facts = array_values(array_filter(array_map(fn($m) => $m[1], $msgs), fn($t) => !str_starts_with($t, 'Playing Time Predictor')));
    $line = "$player update, $school: " . implode('; ', array_slice($facts, 0, 2)) . (count($facts) > 2 ? ' (and ' . (count($facts) - 2) . ' more)' : '') . '.';
    if ($before !== null && $after !== null) $line .= $before === $after ? " His Playing Time Predictor holds at $after%." : " His Playing Time Predictor moves from $before% to $after%.";
    return $line;
  }
}
