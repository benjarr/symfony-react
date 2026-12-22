<?php

declare(strict_types=1);

namespace App\Security\Ownership;

use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class OwnershipVoter extends Voter
{
    public const ACCESS = 'OWNED_RESOURCE_ACCESS';

    public function __construct(
        private readonly OwnershipChecker $ownershipChecker,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::ACCESS === $attribute
            && $subject instanceof OwnedResourceInterface;
    }

    protected function voteOnAttribute(
        string $attribute,
        mixed $subject,
        TokenInterface $token,
    ): bool {
        if (!$subject instanceof OwnedResourceInterface) {
            return false;
        }

        return $this->ownershipChecker->isOwner($subject);
    }
}
