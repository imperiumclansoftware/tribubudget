<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Each teenager gets their own categories: the usual ones (TeenMoney::open()) for those already
 * there, whose operations take the categories of the same name, or none.
 */
final class Version20261226130336 extends AbstractMigration
{
    /** name, kind, color, code */
    private const CATEGORIES = [
        ['Sorties', 'expense', '#8f6bb3', null],
        ['Repas et snacks', 'expense', '#e07a5f', null],
        ['Vêtements', 'expense', '#c46ea0', null],
        ['Jeux et loisirs', 'expense', '#3d5a80', null],
        ['Transports', 'expense', '#5b8e7d', null],
        ['Abonnements', 'expense', '#4d7ea8', null],
        ['Cadeaux', 'expense', '#edae49', null],
        ['Divers', 'expense', '#8d8d8d', null],
        ['Argent de poche', 'income', '#f4a261', 'pocket_money'],
        ['Petits boulots', 'income', '#2a9d8f', null],
        ['Cadeaux reçus', 'income', '#59a96a', null],
    ];

    public function getDescription(): string
    {
        return 'Ados : catégories, budgets et opérations récurrentes à eux';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE category ADD owner_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE category ADD CONSTRAINT FK_64C19C17E3C61F9 FOREIGN KEY (owner_id) REFERENCES "user" (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_64C19C17E3C61F9 ON category (owner_id)');
        $this->addSql('ALTER TABLE recurring_operation ADD created_by_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE recurring_operation ADD CONSTRAINT FK_73A53A52B03A8386 FOREIGN KEY (created_by_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_73A53A52B03A8386 ON recurring_operation (created_by_id)');

        foreach (self::CATEGORIES as [$name, $kind, $color, $code]) {
            $this->addSql(
                'INSERT INTO category (family_id, owner_id, name, kind, color, code) SELECT family_id, id, ?, ?, ?, ? FROM "user" WHERE role = \'teen\'',
                [$name, $kind, $color, $code],
            );
        }
        // An account given to a teenager kept the categories of the household until now
        foreach (['operation' => 'account_id', 'recurring_operation' => 'account_id', 'transfer' => 'from_id'] as $table => $account) {
            $this->addSql(<<<SQL
                UPDATE $table SET category_id = (
                    SELECT MIN(own.id) FROM category own, category old, account a
                    WHERE a.id = $table.$account AND old.id = $table.category_id
                      AND own.owner_id = a.owner_id AND own.kind = old.kind AND LOWER(own.name) = LOWER(old.name)
                )
                WHERE category_id IS NOT NULL AND $account IN (SELECT id FROM account WHERE owner_id IS NOT NULL)
                SQL);
        }
    }

    public function down(Schema $schema): void
    {
        // Without an owner, they would join the household's
        $this->addSql('DELETE FROM category WHERE owner_id IS NOT NULL');
        $this->addSql('ALTER TABLE category DROP CONSTRAINT FK_64C19C17E3C61F9');
        $this->addSql('DROP INDEX IDX_64C19C17E3C61F9');
        $this->addSql('ALTER TABLE category DROP owner_id');
        $this->addSql('ALTER TABLE recurring_operation DROP CONSTRAINT FK_73A53A52B03A8386');
        $this->addSql('DROP INDEX IDX_73A53A52B03A8386');
        $this->addSql('ALTER TABLE recurring_operation DROP created_by_id');
    }
}
