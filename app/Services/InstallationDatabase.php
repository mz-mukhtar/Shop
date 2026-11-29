<?php

namespace App\Services;

use PDO;

final class InstallationDatabase
{
    public readonly PDO $connection;

    public function __construct(array $settings)
    {
        $this->connection = new PDO(
            sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $settings['database.connections.mysql.host'], $settings['database.connections.mysql.port'], $settings['database.connections.mysql.database']),
            $settings['database.connections.mysql.username'], $settings['database.connections.mysql.password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5],
        );
    }

    public function version(): string
    {
        [$version, $engine, $mode, $charset] = $this->connection->query('SELECT VERSION(), @@default_storage_engine, @@sql_mode, @@character_set_database')->fetch(PDO::FETCH_NUM);
        if (! preg_match('/^(?:5\.5\.5-)?11\.4\.[\w.+:~-]+.*MariaDB/i', $version) || strtolower($engine) !== 'innodb' || ! str_contains($mode, 'STRICT_') || strtolower($charset) !== 'utf8mb4') {
            throw new InstallationProblem('This release is qualified for MariaDB 11.4, InnoDB, strict SQL mode and utf8mb4. Ask the provider to check the selected database.');
        }

        return $version;
    }

    public function ensureEmpty(): void
    {
        foreach (['TABLES' => 'TABLE_SCHEMA', 'ROUTINES' => 'ROUTINE_SCHEMA', 'EVENTS' => 'EVENT_SCHEMA'] as $view => $column) {
            if ($this->connection->query("SELECT 1 FROM information_schema.$view WHERE $column = DATABASE() LIMIT 1")->fetchColumn()) {
                throw new InstallationProblem('This database already contains objects. Choose a new empty database. Existing installations use the backup and upgrade procedure.');
            }
        }
    }

    public function claim(string $id, string $revision, bool $fresh): void
    {
        $locked = $this->connection->query("SELECT GET_LOCK(CONCAT('shop-setup-', LEFT(SHA2(DATABASE(),256),48)),0)")->fetchColumn();
        if ((int) $locked !== 1) {
            throw new InstallationProblem('Another installer is using this database. Wait before continuing.');
        }
        if (! $this->connection->query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='shop_installation'")->fetchColumn()) {
            if (! $fresh) {
                throw new InstallationProblem('The recorded installation claim is missing. Preserve the database and restore the matching private installation snapshot.');
            }
            $this->ensureEmpty();
            $this->connection->exec('CREATE TABLE shop_installation (id CHAR(64) PRIMARY KEY, revision CHAR(40) NOT NULL, admin_id BIGINT UNSIGNED NULL) ENGINE=InnoDB');
            $this->connection->prepare('INSERT INTO shop_installation (id, revision) VALUES (?, ?)')->execute([$id, $revision]);
        }
        $claim = $this->connection->query('SELECT id, revision FROM shop_installation')->fetchAll(PDO::FETCH_ASSOC);
        if (count($claim) !== 1 || $claim[0]['id'] !== $id || $claim[0]['revision'] !== $revision) {
            throw new InstallationProblem('Database ownership cannot be confirmed. Preserve the database and request an operator review.');
        }
    }
}
