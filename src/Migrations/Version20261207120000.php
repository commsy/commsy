<?php

declare(strict_types=1);

namespace App\Migrations;

use App\Database\RootProfileRepair;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Makes sure root has its profile in the server context. Without it, root
 * signs in to an error on every page; databases that grew over the years may
 * have lost it.
 */
final class Version20261207120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ensure the root profile in the server context';
    }

    public function up(Schema $schema): void
    {
        $this->write((new RootProfileRepair($this->connection))->repair());
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException();
    }
}
