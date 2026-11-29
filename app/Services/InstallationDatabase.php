<?php

namespace App\Services;

use App\Support\MariaDbSession;
use PDO;
use PDOException;

final class InstallationDatabase
{
    public readonly PDO $connection;

    public function __construct(array $settings)
    {
        try {
            $this->connection = new PDO(
                sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $settings['database.connections.mysql.host'], $settings['database.connections.mysql.port'], $settings['database.connections.mysql.database']),
                $settings['database.connections.mysql.username'], $settings['database.connections.mysql.password'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5],
            );
        } catch (PDOException $exception) {
            if (($exception->errorInfo[1] ?? null) === 1044) {
                throw new InstallationProblem('Missing database privileges. Assign this user to the selected database in cPanel.');
            }
            throw $exception;
        }

        try {
            $this->connection->exec("SET SESSION sql_mode = '".implode(',', MariaDbSession::MODES)."'");
            $mode = $this->connection->query('SELECT @@SESSION.sql_mode')->fetchColumn();
        } catch (PDOException) {
            throw new InstallationProblem('SQL mode configuration failed. Ask the provider to permit strict mode on this connection.');
        }
        if (array_diff(MariaDbSession::MODES, explode(',', $mode))) {
            throw new InstallationProblem('SQL mode verification failed. The connection did not retain the required strict modes.');
        }
    }

    public static function supportsVersion(string $version): bool
    {
        return preg_match('/^(?:5\.5\.5-)?(?:10\.11|11\.4)\.\d+-MariaDB(?:[-+.~]|$)/i', $version) === 1;
    }

    public function qualify(bool $fresh): string
    {
        [$version, $engine, $charset, $database] = $this->connection->query('SELECT VERSION(), @@default_storage_engine, @@character_set_database, DATABASE()')->fetch(PDO::FETCH_NUM);
        if (! self::supportsVersion($version)) {
            throw new InstallationProblem('Unsupported database version. Select MariaDB 10.11 or 11.4 for this release.');
        }
        if (strtolower($engine) !== 'innodb') {
            throw new InstallationProblem('Unsupported storage engine. The selected connection must use InnoDB.');
        }
        $this->checkPrivileges();
        if ($fresh) {
            $this->ensureEmpty();
        }
        if (strtolower($charset) !== 'utf8mb4') {
            if (! $fresh) {
                throw new InstallationProblem('The database character set changed during setup. Preserve the database and review its configuration before resuming.');
            }
            $identifier = str_replace('`', '``', $database);
            throw new InstallationProblem("The verified empty database uses $charset. In phpMyAdmin select this database, run ALTER DATABASE `$identifier` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; then test the connection again.");
        }

        return $version;
    }

    private function checkPrivileges(): void
    {
        // Database-wide visibility is necessary before an empty metadata result can authorize fresh setup.
        $account = $this->connection->query('SELECT CURRENT_USER()')->fetchColumn();
        $separator = strrpos($account, '@');
        $grantee = $this->connection->quote(substr($account, 0, $separator)).'@'.$this->connection->quote(substr($account, $separator + 1));
        $query = $this->connection->prepare('SELECT PRIVILEGE_TYPE FROM information_schema.SCHEMA_PRIVILEGES
            WHERE GRANTEE = ? AND BINARY DATABASE() LIKE BINARY TABLE_SCHEMA
            UNION SELECT PRIVILEGE_TYPE FROM information_schema.USER_PRIVILEGES WHERE GRANTEE = ?');
        $query->execute([$grantee, $grantee]);
        $required = ['SELECT', 'INSERT', 'UPDATE', 'DELETE', 'CREATE', 'ALTER', 'INDEX', 'EVENT', 'EXECUTE'];
        $missing = array_diff($required, $query->fetchAll(PDO::FETCH_COLUMN));
        if ($missing) {
            throw new InstallationProblem('Missing database privileges: '.implode(', ', $missing).'. Assign the dedicated user these privileges on the selected shop database in cPanel.');
        }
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
