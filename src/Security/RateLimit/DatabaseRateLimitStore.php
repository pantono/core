<?php

namespace Pantono\Core\Security\RateLimit;

use Pantono\Database\Connection\ConnectionCollection;

final class DatabaseRateLimitStore implements RateLimitStoreInterface
{
    public function __construct(private readonly ConnectionCollection $connections)
    {
    }

    private function connection(): \PDO
    {
        $pdo = $this->connections->getDefaultConnection()->getDoctrineConnection()->getNativeConnection();
        if (!$pdo instanceof \PDO) {
            throw new \RuntimeException('Rate limits require a PDO connection');
        }
        return $pdo;
    }

    private function table(\PDO $pdo): string
    {
        $name = (isset($_ENV['TABLE_PREFIX']) ? $_ENV['TABLE_PREFIX'] . '_' : '') . 'rate_limit_hit';
        if (!preg_match('/^[a-zA-Z0-9_]+$/D', $name)) {
            throw new \RuntimeException('Invalid table prefix');
        }
        $quote = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql' ? '`' : '"';
        return $quote . $name . $quote;
    }

    public function hit(string $key, int $windowSeconds, \DateTimeImmutable $now): RateLimitHit
    {
        if ($windowSeconds < 1) {
            throw new \InvalidArgumentException('Window must be positive');
        }
        $start = (int) floor($now->getTimestamp() / $windowSeconds) * $windowSeconds;
        $end = $start + $windowSeconds;
        $pdo = $this->connection();
        $table = $this->table($pdo);
        $driver = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
        if ($driver === 'mysql') {
            $sql = "INSERT INTO $table (bucket_key, window_start, hits, expires_at) VALUES (:key, :start, LAST_INSERT_ID(1), :end) ON DUPLICATE KEY UPDATE hits = LAST_INSERT_ID(hits + 1)";
        } elseif ($driver === 'pgsql' || $driver === 'sqlite') {
            $sql = "INSERT INTO $table (bucket_key, window_start, hits, expires_at) VALUES (:key, :start, 1, :end) ON CONFLICT (bucket_key, window_start) DO UPDATE SET hits = $table.hits + 1 RETURNING hits";
        } else {
            throw new \RuntimeException('Unsupported database driver for rate limits: ' . $driver);
        }
        $statement = $pdo->prepare($sql);
        $statement->execute(['key' => $key, 'start' => $start, 'end' => $end]);
        $count = $driver === 'mysql' ? (int) $pdo->lastInsertId() : (int) $statement->fetchColumn();
        return new RateLimitHit($count, $now->setTimestamp($end));
    }

    public function prune(\DateTimeImmutable $before): int
    {
        $pdo = $this->connection();
        $statement = $pdo->prepare('DELETE FROM ' . $this->table($pdo) . ' WHERE expires_at < :before');
        $statement->execute(['before' => $before->getTimestamp()]);
        return $statement->rowCount();
    }

    public function reset(string $key): void
    {
        $pdo = $this->connection();
        $statement = $pdo->prepare('DELETE FROM ' . $this->table($pdo) . ' WHERE bucket_key = :key');
        $statement->execute(['key' => $key]);
    }
}