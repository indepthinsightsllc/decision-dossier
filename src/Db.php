<?php
final class Db {
  private static ?PDO $pdo = null;
  public static function pdo(): PDO {
    if (!self::$pdo) {
      $c = cfg('db');
      self::$pdo = new PDO($c['dsn'], $c['user'] ?? null, $c['pass'] ?? null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
      ]);
    }
    return self::$pdo;
  }
  public static function sqlite(): bool { return self::pdo()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'; }
  public static function q(string $sql, array $args = []): PDOStatement { $s = self::pdo()->prepare($sql); $s->execute($args); return $s; }
  public static function all(string $sql, array $a = []): array { return self::q($sql, $a)->fetchAll(); }
  public static function one(string $sql, array $a = []): ?array { $r = self::q($sql, $a)->fetch(); return $r ?: null; }
  public static function val(string $sql, array $a = []) { $r = self::q($sql, $a)->fetchColumn(); return $r === false ? null : $r; }
  public static function insert(string $table, array $row): int {
    $cols = array_keys($row);
    self::q("INSERT INTO $table (" . implode(',', $cols) . ") VALUES (" . implode(',', array_fill(0, count($cols), '?')) . ")", array_values($row));
    return (int) self::pdo()->lastInsertId();
  }
  public static function upsert(string $table, array $row, string $key): void {
    $cols = array_keys($row);
    if (self::sqlite()) {
      $upd = implode(',', array_map(fn($c) => "$c=excluded.$c", array_diff($cols, [$key])));
      $sql = "INSERT INTO $table (" . implode(',', $cols) . ") VALUES (" . implode(',', array_fill(0, count($cols), '?')) . ") ON CONFLICT($key) DO UPDATE SET $upd";
    } else {
      $upd = implode(',', array_map(fn($c) => "$c=VALUES($c)", array_diff($cols, [$key])));
      $sql = "INSERT INTO $table (" . implode(',', $cols) . ") VALUES (" . implode(',', array_fill(0, count($cols), '?')) . ") ON DUPLICATE KEY UPDATE $upd";
    }
    self::q($sql, array_values($row));
  }
  public static function migrate(): void {
    $sql = file_get_contents(__DIR__ . '/../schema.sql');
    $pk = self::sqlite() ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY';
    $sql = str_replace('{{PK}}', $pk, $sql);
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) self::pdo()->exec($stmt);
  }
}
