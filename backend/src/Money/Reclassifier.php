<?php

namespace App\Money;

use App\Entity\Account;
use App\Entity\Category;
use App\Repository\CategoryRepository;
use App\Repository\OperationRepository;
use App\Repository\RecurringOperationRepository;

/**
 * The household and each teenager have their own categories. When an account changes hands, its
 * operations take the categories of the same name of its new holder, or none.
 */
final class Reclassifier
{
    public function __construct(
        private readonly CategoryRepository $categories,
        private readonly OperationRepository $operations,
        private readonly RecurringOperationRepository $recurring,
    ) {
    }

    /** To call once the account has its new holder; not flushed yet */
    public function follow(Account $account): void
    {
        $byName = [];
        foreach ($this->categories->ownedBy($account->getFamily(), $account->getOwner()) as $category) {
            $byName[self::key($category)] = $category;
        }

        foreach ($this->operations->findBy(['account' => $account]) as $operation) {
            $category = $operation->getCategory();
            if (null === $category) {
                continue;
            }
            // The two sides of a transfer share its category, held by the operation taken out
            ($operation->getTransfer() ?? $operation)->classify($byName[self::key($category)] ?? null);
        }
        foreach ($this->recurring->findBy(['account' => $account]) as $recurring) {
            $category = $recurring->getCategory();
            $recurring->classify(null === $category ? null : $byName[self::key($category)] ?? null);
        }
    }

    private static function key(Category $category): string
    {
        return $category->getKind()->value.' '.mb_strtolower($category->getName());
    }
}
