<?php
// Sa Vercel, nawawala ang files kapag nag-restart ang server, kaya sa database naka-save ang login.
class DbSessionHandler implements SessionHandlerInterface {
  private const TTL = 43200; // 12 oras

  public function __construct(private PDO $db) {}
  public function open(string $path, string $name): bool { return true; }
  public function close(): bool { return true; }

  public function read(string $id): string|false {
    $now = time();
    $s = $this->db->prepare("SELECT data FROM sessions WHERE id=? AND expires>?");
    $s->execute([$id, $now]);
    return $s->fetch()['data'] ?? '';
  }
  public function write(string $id, string $data): bool {
    $exp = time() + self::TTL;
    $s = $this->db->prepare("INSERT INTO sessions (id, data, expires) VALUES (?,?,?) ON CONFLICT (id) DO UPDATE SET data=EXCLUDED.data, expires=EXCLUDED.expires");
    return $s->execute([$id, $data, $exp]);
  }
  public function destroy(string $id): bool {
    $s = $this->db->prepare("DELETE FROM sessions WHERE id=?");
    return $s->execute([$id]);
  }
  public function gc(int $max): int|false {
    return $this->db->query("DELETE FROM sessions WHERE expires < " . time())->rowCount();
  }
}
