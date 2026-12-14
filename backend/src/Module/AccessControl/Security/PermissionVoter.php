<?php

declare(strict_types=1);

namespace App\Module\AccessControl\Security;

use App\Module\Auth\Entity\User;
use App\Module\Session\Entity\UserSession;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * @extends Voter<string, mixed>
 */
final class PermissionVoter extends Voter
{
    public const string SESSION_REVOKE = 'session:revoke';

    protected function supports(string $attribute, mixed $subject): bool
    {
        if (self::SESSION_REVOKE === $attribute && $subject instanceof UserSession) {
            return true;
        }

        return null === $subject && str_contains($attribute, ':');
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        if (\in_array('ROLE_SUPER_ADMIN', $user->getRoles(), true)) {
            return true;
        }

        if (self::SESSION_REVOKE === $attribute && $subject instanceof UserSession) {
            if ($subject->getUser()->getId()->equals($user->getId())) {
                return true;
            }

            return \in_array('sessions:revoke_any', $user->getPermissionCodes(), true);
        }

        return \in_array($attribute, $user->getPermissionCodes(), true);
    }
}
