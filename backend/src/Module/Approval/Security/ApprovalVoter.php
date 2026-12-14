<?php

declare(strict_types=1);

namespace App\Module\Approval\Security;

use App\Module\Approval\Entity\ApprovalRequest;
use App\Module\Auth\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Enforces 3-Stage Maker-Checker Segregation of Duties (SoD):
 * - Requester (Maker) cannot review or approve their own request.
 * - Reviewer (Checker) cannot give final approval on a request they reviewed.
 *
 * @extends Voter<string, ApprovalRequest>
 */
final class ApprovalVoter extends Voter
{
    public const string VIEW = 'approval:view';
    public const string EDIT_SUBMIT = 'approval:edit_submit';
    public const string REVIEW = 'approval:review';
    public const string APPROVE = 'approval:approve';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof ApprovalRequest && \in_array($attribute, [
            self::VIEW,
            self::EDIT_SUBMIT,
            self::REVIEW,
            self::APPROVE,
        ], true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        $isSuperAdmin = \in_array('ROLE_SUPER_ADMIN', $user->getRoles(), true);
        $perms = $user->getPermissionCodes();
        $isRequester = $subject->getRequester()->getId()->equals($user->getId());
        $isReviewer = null !== $subject->getReviewer() && $subject->getReviewer()->getId()->equals($user->getId());

        return match ($attribute) {
            self::VIEW => $isSuperAdmin || $isRequester || \in_array('approvals:read_all', $perms, true),
            self::EDIT_SUBMIT => $isRequester && \in_array($subject->getStatus(), [
                ApprovalRequest::STATUS_DRAFT,
                ApprovalRequest::STATUS_REVISION_REQUESTED,
            ], true),
            self::REVIEW => !$isRequester && ($isSuperAdmin || \in_array('approvals:review', $perms, true)),
            self::APPROVE => !$isRequester && !$isReviewer && ($isSuperAdmin || \in_array('approvals:approve', $perms, true)),
            default => false,
        };
    }
}
