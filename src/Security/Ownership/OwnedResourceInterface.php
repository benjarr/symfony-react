<?php

declare(strict_types=1);

namespace App\Security\Ownership;

use App\Entity\User;

interface OwnedResourceInterface
{
    public function getOwner(): ?User;
}
