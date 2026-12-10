<?php

declare(strict_types=1);

namespace Wiremit;

use PDO;
use PDOException;

/**
 * PostgreSQL connection, configured from environment variables.
 *
 * It connects lazily (on first use), so the API still starts when the
 * database is down and /health can report the problem instead of crashing.
 */
final class Database
{
    private ?PDO $pdo = null;

    public function __construct(
        private readonly string $dsn,
        private readonly string $user,
        private readonly string $password,
    ) {
    }

    public static function fromEnvironment(): self
    {
        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s;connect_timeout=3',
            getenv('DB_HOST') ?: 'localhost',
            getenv('DB_PORT') ?: '5432',
            getenv('DB_NAME') ?: 'wiremit',
        );

        // No default password: it must come from the environment.
        return new self($dsn, getenv('DB_USER') ?: 'wiremit', getenv('DB_PASSWORD') ?: '');
    }

    public function connection(): PDO
    {
        if ($this->pdo === null) {
            $this->pdo = new PDO($this->dsn, $this->user, $this->password, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                // Real prepared statements: the SQL and the user's values are sent
                // to PostgreSQL separately, so values can never run as SQL.
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
            $this->pdo->exec("SET TIME ZONE 'UTC'");
        }

        return $this->pdo;
    }

    public function isReachable(): bool
    {
        try {
            $this->connection()->query('SELECT 1');
            return true;
        } catch (PDOException) {
            $this->pdo = null; // try a fresh connection next time
            return false;
        }
    }
}
