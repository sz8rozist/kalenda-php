<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * A Laravel / .NET / Java korabeli sema atvett allapota (a Java backend Liquibase 001-014 changeset-jeinek eredmenye).
 * Mar letezo (eles) adatbazison nem fut le – ugyanaz a logika, mint a Liquibase "001-baseline" precondition-je.
 */
final class Version20261126000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Baseline: a meglévő Kalenda-séma (54 tábla)';
    }

    public function isTransactional(): bool
    {
        return false; // MariaDB DDL úgyis implicit commitol
    }

    public function up(Schema $schema): void
    {
        $this->skipIf(
            $this->connection->createSchemaManager()->tablesExist(['businesses']),
            'A séma már létezik (éles adatbázis) – a baseline csak lefutottnak jelölődik.'
        );

        $sql = file_get_contents(__DIR__ . '/schema/baseline.sql');
        foreach (preg_split('/;\s*\n/', $sql) as $statement) {
            $statement = trim(preg_replace('/^--.*$/m', '', $statement));
            if ($statement !== '') {
                $this->addSql($statement);
            }
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('A baseline nem vonható vissza.');
    }
}
