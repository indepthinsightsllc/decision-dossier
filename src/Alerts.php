<?php
/** After each sync: compare every active offer's room with its last snapshot and alert the Depth Lead on material changes. */
final class Alerts {
  public static function run(): int {
    $made = 0;
    foreach (Db::all("SELECT id FROM clients") as $row) {
      $c = Dossier::client((int) $row['id']); if (!$c || !$c['sheet']) continue;
      $offers = Db::all("SELECT * FROM offers WHERE client_id=?", [$c['id']]);
      if (array_filter($offers, fn($o) => $o['signed'])) $offers = array_filter($offers, fn($o) => $o['signed']); // after signing, watch only that school
      foreach ($offers as $o) {
        $r = Predictor::room(['sheet' => $c['sheet'], 'group' => $c['pos_group'], 'rating' => $c['rating_override'] !== null ? (float) $c['rating_override'] : null, 'role' => $c['role_override']], $o['school']);
        $hc = Dossier::coach($o['school'], ['HC'])['n'] ?? ''; $co = Dossier::coach($o['school'], in_array($c['pos_group'], Dossier::DEF) ? ['DC'] : ['OC'])['n'] ?? '';
        $tp = Tracker::profile($o['school']); $side = in_array($c['pos_group'], Dossier::DEF) ? 'def' : 'off';
        if ($tp && $tp['hc']) $hc = $tp['hc']['name'];
        $snap = ['headline' => $r['headline'], 'hc' => $hc, 'coord' => $co,
                 'caller' => $tp ? ['side' => $side === 'def' ? 'Defensive' : 'Offensive', 'name' => $tp[$side]['name'] ?: 'TBD', 'style' => $tp[$side]['style']] : null,
                 'room' => array_column(array_map(fn($p) => ['k' => $p['name'], 'status' => $p['status'], 'rating' => round($p['rating'], 2)], $r['current']), null, 'k')];
        $prev = Db::val("SELECT result FROM snapshots WHERE offer_id=? ORDER BY id DESC LIMIT 1", [$o['id']]);
        if ($prev) {
          $before = json_decode($prev, true);
          if (!$snap['caller']) $snap['caller'] = $before['caller'] ?? null;
          $msgs = self::diff($before, $snap);
          foreach ($msgs as [$kind, $msg]) {
            Db::insert('alerts', ['client_id' => $c['id'], 'offer_id' => $o['id'], 'kind' => $kind, 'message' => "{$c['sheet']['Name']} · {$o['school']}: $msg", 'created_at' => now()]);
            $made++;
          }
          if ($msgs) {
            $old = json_decode($prev, true);
            $note = Updates::quick($c['sheet']['Name'], (string) (Db::val("SELECT name FROM schools WHERE ab=?", [$o['school']]) ?? $o['school']), $msgs, (int) $old['headline'], (int) $snap['headline']);
            Db::insert('alerts', ['client_id' => $c['id'], 'offer_id' => $o['id'], 'kind' => 'update_note', 'message' => $note, 'created_at' => now(), 'seen' => 1]);
            self::email($c, $o, $msgs, $note);
          }
          if (!$msgs && ($snap['caller'] === null || isset($before['caller']))) continue; // save once more when play-caller tracking starts
        }
        Db::insert('snapshots', ['offer_id' => $o['id'], 'taken_at' => now(), 'result' => json_encode($snap)]);
      }
    }
    return $made;
  }
  public static function diff(array $a, array $b): array {
    $m = [];
    foreach ($b['room'] as $name => $p) {
      $old = $a['room'][$name] ?? null;
      if (!$old) { $m[] = ['new_player', "$name added to the room ({$p['status']}, rating " . number_format($p['rating'], 2) . ")"]; continue; }
      if ($old['status'] !== $p['status']) $m[] = ['status', "$name: {$old['status']} → {$p['status']}"];
      if (abs($old['rating'] - $p['rating']) >= 0.5) $m[] = ['rating', "$name rating " . number_format($old['rating'], 2) . " → " . number_format($p['rating'], 2)];
    }
    foreach ($a['room'] as $name => $_) if (!isset($b['room'][$name])) $m[] = ['left', "$name no longer listed at this school"];
    if (!Dossier::same($a['hc'] ?? '', $b['hc'])) $m[] = ['coach', "Head coach: " . (($a['hc'] ?? '') ?: 'TBD') . " → " . ($b['hc'] ?: 'TBD')];
    // Play-callers come from the coach tracker. The first snapshot with one is a starting point, not a change.
    if (!empty($b['caller'])) {
      $x = $a['caller'] ?? null; $y = $b['caller'];
      if ($x && !Dossier::same($x['name'], $y['name'])) $m[] = ['coach', "{$y['side']} play-caller: {$x['name']} → {$y['name']}" . ($y['style'] ? " ({$y['style']})" : '')];
    } elseif (($a['coord'] ?? '') !== $b['coord']) $m[] = ['coach', "Coordinator: {$a['coord']} → {$b['coord']}"];
    if (abs($a['headline'] - $b['headline']) >= 10) $m[] = ['predictor', "Playing Time Predictor {$a['headline']}% → {$b['headline']}%"];
    elseif ($m && $a['headline'] != $b['headline']) $m[] = ['predictor', "Playing Time Predictor now {$b['headline']}% (was {$a['headline']}%)"];
    return $m;
  }
  private static function email(array $c, array $o, array $msgs, string $note = ''): void {
    $to = Db::val("SELECT email FROM users WHERE id=?", [$c['depth_lead_id']]); if (!$to) return;
    $body = "Room change for {$c['sheet']['Name']} at {$o['school']}:\n\n" . implode("\n", array_map(fn($x) => '- ' . $x[1], $msgs)) . "\n\nReady to send to the agent/player:\n$note\n\nAdmin: " . cfg('base_url') . "/admin/client/{$c['id']}\n";
    @mail($to, "Dossier alert: {$c['sheet']['Name']} · {$o['school']}", $body, 'From: ' . cfg('mail_from'));
  }
}
