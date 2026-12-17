<?php
/** Minimal read-only Google Sheets client using a service-account key (no Composer needed). */
final class Sheets {
  private static ?string $token = null;
  private static function token(): string {
    if (self::$token) return self::$token;
    $key = json_decode(file_get_contents(cfg('google_key_file')), true);
    $b64 = fn($s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    $now = time();
    $head = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
    $claim = $b64(json_encode(['iss' => $key['client_email'], 'scope' => 'https://www.googleapis.com/auth/spreadsheets.readonly',
      'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600]));
    openssl_sign("$head.$claim", $sig, $key['private_key'], 'sha256WithRSAEncryption');
    $res = self::http('https://oauth2.googleapis.com/token', ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => "$head.$claim." . $b64($sig)]);
    return self::$token = $res['access_token'];
  }
  public static function values(string $sheetId, string $range): array {
    $url = "https://sheets.googleapis.com/v4/spreadsheets/$sheetId/values/" . rawurlencode($range) . "?valueRenderOption=FORMATTED_VALUE";
    return self::http($url, null, self::token())['values'] ?? [];
  }
  /** Returns rows as associative arrays keyed by the header row (first occurrence of a header wins). */
  public static function table(string $sheetId, string $range): array {
    return self::assoc(self::values($sheetId, $range));
  }
  public static function assoc(array $vals): array {
    if (!$vals) return [];
    $head = array_shift($vals); $out = [];
    foreach ($vals as $r) {
      $row = [];
      foreach ($head as $i => $h) if ($h !== '' && !array_key_exists($h, $row)) $row[$h] = $r[$i] ?? '';
      $out[] = $row;
    }
    return $out;
  }
  private static function http(string $url, ?array $post, ?string $bearer = null): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120]);
    if ($post) curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)]);
    if ($bearer) curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bearer $bearer"]);
    $body = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($code !== 200) throw new RuntimeException("Google API $code: " . substr((string) $body, 0, 300));
    return json_decode($body, true);
  }
}
