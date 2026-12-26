<?php

namespace App\Security;

use App\Entity\RecurringOperation;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * As for the operations (OperationVoter): parents change every recurring operation of the family,
 * a teenager only those they created themselves on their own accounts.
 *
 * @extends Voter<string, RecurringOperation>
 */
final class RecurringOperationVoter extends Voter
{
    public const EDIT = 'RECURRING_OPERATION_EDIT';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::EDIT === $attribute && $subject instanceof RecurringOperation;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $me = $token->getUser();
        if (!$me instanceof User || $me->getFamily() !== $subject->getFamily()) {
            return false;
        }

        return $me->isParent()
            || ($me->isTeen() && $subject->getAccount()->getOwner() === $me && $subject->getCreatedBy() === $me);
    }
}
