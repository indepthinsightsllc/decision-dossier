<?php
/** Admin login for the Depth Lead team, and passcode gates for Dossier links. */
final class Auth {
  public static function start(): void { if (session_status() !== PHP_SESSION_ACTIVE) { session_set_cookie_params(['httponly' => true, 'secure' => !empty($_SERVER['HTTPS']), 'samesite' => 'Lax']); session_start(); } }
  public static function user(): ?array { self::start(); return isset($_SESSION['uid']) ? Db::one("SELECT id,name,email FROM users WHERE id=?", [$_SESSION['uid']]) : null; }
  public static function require(): array { $u = self::user(); if (!$u) { header('Location: /admin/login'); exit; } return $u; }
  public static function login(string $email, string $pass): bool {
    self::start(); $u = Db::one("SELECT * FROM users WHERE email=?", [strtolower(trim($email))]);
    if ($u && password_verify($pass, $u['pass_hash'])) { session_regenerate_id(true); $_SESSION['uid'] = $u['id']; return true; }
    usleep(300000); return false;
  }
  public static function logout(): void { self::start(); $_SESSION = []; session_destroy(); }
  public static function csrf(): string { self::start(); return $_SESSION['csrf'] ??= token(); }
  public static function checkCsrf(): void { self::start(); if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) { http_response_code(400); exit('Form expired. Go back and try again.'); } }
  /** Passcode gate: remembered per link for 30 days in the session cookie. */
  public static function gate(string $kind, array $row): bool {
    self::start(); $key = "gate_{$kind}_{$row['id']}";
    if (!empty($_SESSION[$key])) return true;
    if (isset($_POST['passcode'])) {
      $tries = $_SESSION['tries'] = ($_SESSION['tries'] ?? 0) + 1;
      if ($tries > 20) { usleep(2000000); }
      if (password_verify(trim($_POST['passcode']), $row['passcode_hash'])) { $_SESSION[$key] = 1; $_SESSION['tries'] = 0; return true; }
      usleep(500000);
    }
    return false;
  }
  public static function passcode(): string { // 6 digits, easy to read over the phone
    return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
  }
}
