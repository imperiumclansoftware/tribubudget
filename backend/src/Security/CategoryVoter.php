<?php

namespace App\Security;

use App\Entity\Category;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Parents manage every category and budget of the family; a teenager their own only.
 *
 * @extends Voter<string, Category>
 */
final class CategoryVoter extends Voter
{
    public const MANAGE = 'CATEGORY_MANAGE';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::MANAGE === $attribute && $subject instanceof Category;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $me = $token->getUser();
        if (!$me instanceof User || $me->getFamily() !== $subject->getFamily()) {
            return false;
        }

        return $me->isParent() || ($me->isTeen() && $subject->getOwner() === $me);
    }
}
