<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** A Symfony PdoSessionHandler táblája (a cookie-s webes session-ök). A Java Spring Session táblái nem kellenek. */
final class Version20261126000002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'sessions tábla (PdoSessionHandler)';
    }

    public function isTransactional(): bool
    {
        return false; // MariaDB DDL úgyis implicit commitol
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS sessions (
                sess_id VARBINARY(128) NOT NULL PRIMARY KEY,
                sess_data BLOB NOT NULL,
                sess_lifetime INTEGER UNSIGNED NOT NULL,
                sess_time INTEGER UNSIGNED NOT NULL,
                INDEX sessions_sess_lifetime_idx (sess_lifetime)
            ) COLLATE utf8mb4_bin, ENGINE = InnoDB
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS sessions');
    }
}
