<?php

declare(strict_types=1);

class Database
{
    private static ?PDO $instance = null;

    private function __construct()
    {
    }

    public static function getConnection(): PDO
    {
        if (self::$instance !== null) {
            return self::$instance;
        }

        $config = self::loadConfig();
        $dsn = sprintf(
            '%s:host=%s;port=%s;dbname=%s%s',
            $config['driver'] ?? 'pgsql',
            $config['host'] ?? '127.0.0.1',
            $config['port'] ?? '5432',
            $config['dbname'] ?? 'memolog',
            !empty($config['sslmode']) ? ';sslmode=' . $config['sslmode'] : ''
        );

        try {
            self::$instance = new PDO($dsn, $config['user'] ?? 'postgres', $config['password'] ?? '', [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            return self::$instance;
        } catch (PDOException $e) {
            error_log('Database connection error: ' . $e->getMessage());
            throw new RuntimeException('Unable to connect to the PostgreSQL database. Check config/database.php.');
        }
    }

    /**
     * Hosted environments (Railway, Render, ...) provide DATABASE_URL or PG* variables and take priority;
     * otherwise config/database.php (local Laragon setup) is used.
     */
    private static function loadConfig(): array
    {
        $env = static function (string $key): ?string {
            $v = getenv($key);
            return ($v !== false && $v !== '') ? $v : null;
        };

        $url = $env('DATABASE_URL');
        if ($url !== null) {
            $parts = parse_url($url);
            if ($parts !== false && isset($parts['host'])) {
                return [
                    'driver' => 'pgsql',
                    'host' => $parts['host'],
                    'port' => (string) ($parts['port'] ?? 5432),
                    'dbname' => isset($parts['path']) ? ltrim(rawurldecode($parts['path']), '/') : 'postgres',
                    'user' => isset($parts['user']) ? rawurldecode($parts['user']) : 'postgres',
                    'password' => isset($parts['pass']) ? rawurldecode($parts['pass']) : '',
                    'sslmode' => $env('PGSSLMODE'),
                ];
            }
        }

        if ($env('PGHOST') !== null) {
            return [
                'driver' => 'pgsql',
                'host' => $env('PGHOST'),
                'port' => $env('PGPORT') ?? '5432',
                'dbname' => $env('PGDATABASE') ?? 'postgres',
                'user' => $env('PGUSER') ?? 'postgres',
                'password' => $env('PGPASSWORD') ?? '',
                'sslmode' => $env('PGSSLMODE'),
            ];
        }

        $configFile = dirname(__DIR__, 2) . '/config/database.php';
        if (!file_exists($configFile)) {
            throw new RuntimeException('Database configuration not found (set DATABASE_URL or create config/database.php).');
        }
        return (array) require $configFile;
    }
}
