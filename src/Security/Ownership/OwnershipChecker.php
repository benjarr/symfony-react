<?php

declare(strict_types=1);

namespace App\Security\Ownership;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;

final readonly class OwnershipChecker
{
    public function __construct(
        private Security $security,
    ) {
    }

    public function isOwner(OwnedResourceInterface $resource): bool
    {
        $currentUser = $this->security->getUser();
        $owner = $resource->getOwner();

        if (!$currentUser instanceof User || $owner === null) {
            return false;
        }

        return $currentUser->getUserIdentifier() === $owner->getUserIdentifier();
    }
}
