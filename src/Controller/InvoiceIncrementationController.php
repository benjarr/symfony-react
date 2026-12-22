<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Invoice;
use App\Security\Ownership\OwnershipVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class InvoiceIncrementationController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Security $security,
    ) {
    }

    public function __invoke(Invoice $data): Invoice
    {
        // Verification de la propriété avant toute modification
        if (!$this->security->isGranted(OwnershipVoter::ACCESS, $data)) {
            throw new AccessDeniedHttpException('Vous ne pouvez pas modifier une facture qui ne vous appartient pas.');
        }

        $data->setChrono(($data->getChrono() ?? 0) + 1);

        $this->entityManager->flush();

        return $data;
    }
}
