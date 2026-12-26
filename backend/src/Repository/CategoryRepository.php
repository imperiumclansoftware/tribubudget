<?php

namespace App\Repository;

use App\Entity\Category;
use App\Entity\Family;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Category> */
class CategoryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Category::class);
    }

    /** @return list<Category> of the household, or of $owner (a teenager): expenses first, then income, by name */
    public function ownedBy(Family $family, ?User $owner = null): array
    {
        return $this->findBy(['family' => $family, 'owner' => $owner], ['kind' => 'ASC', 'name' => 'ASC']);
    }

    /** One of the household categories the application relies on (Category::POCKET_MONEY…) */
    public function withCode(Family $family, string $code): ?Category
    {
        return $this->findOneBy(['family' => $family, 'owner' => null, 'code' => $code]);
    }

    /** Paid by the household or, with $owner, received by that teenager */
    public function pocketMoney(Family $family, ?User $owner = null): ?Category
    {
        return $this->findOneBy(['family' => $family, 'owner' => $owner, 'code' => Category::POCKET_MONEY]);
    }
}
