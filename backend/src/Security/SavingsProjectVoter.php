<?php

namespace App\Security;

use App\Entity\SavingsProject;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Parents manage every project of the family; a teenager those of their own accounts only.
 *
 * @extends Voter<string, SavingsProject>
 */
final class SavingsProjectVoter extends Voter
{
    public const MANAGE = 'PROJECT_MANAGE';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::MANAGE === $attribute && $subject instanceof SavingsProject;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $me = $token->getUser();
        if (!$me instanceof User || $me->getFamily() !== $subject->getFamily()) {
            return false;
        }

        return $me->isParent() || ($me->isTeen() && $subject->getAccount()->getOwner() === $me);
    }
}
