<?php
declare(strict_types=1);

final class PgSessionHandler implements SessionHandlerInterface
{
    public function __construct(
        private PDO $pdo,
        private int $ttlSeconds = 1800
    ) {
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string
    {
        $stmt = $this->pdo->prepare(
            'SELECT data FROM php_sessions WHERE id = :id AND expires_at > NOW()'
        );
        $stmt->execute([':id' => $id]);
        $val = $stmt->fetchColumn();
        return $val === false ? '' : (string) $val;
    }

    public function write(string $id, string $data): bool
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO php_sessions (id, data, expires_at, updated_at)
             VALUES (:id, :data, NOW() + make_interval(secs => :ttl), NOW())
             ON CONFLICT (id) DO UPDATE
             SET data = EXCLUDED.data,
                 expires_at = EXCLUDED.expires_at,
                 updated_at = NOW()"
        );
        $stmt->bindValue(':id', $id, PDO::PARAM_STR);
        $stmt->bindValue(':data', $data, PDO::PARAM_STR);
        $stmt->bindValue(':ttl', $this->ttlSeconds, PDO::PARAM_INT);
        return $stmt->execute();
    }

    public function destroy(string $id): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM php_sessions WHERE id = :id');
        return $stmt->execute([':id' => $id]);
    }

    public function gc(int $max_lifetime): int|false
    {
        $stmt = $this->pdo->query('DELETE FROM php_sessions WHERE expires_at <= NOW()');
        return $stmt === false ? false : $stmt->rowCount();
    }
}
