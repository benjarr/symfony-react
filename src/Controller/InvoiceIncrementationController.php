<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Invoice;
use Doctrine\ORM\EntityManagerInterface;

final class InvoiceIncrementationController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(Invoice $data): Invoice
    {
        $data->setChrono(($data->getChrono() ?? 0) + 1);

        $this->entityManager->flush();

        return $data;
    }
}