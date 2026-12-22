<?php

declare(strict_types=1);

namespace App\Security\Ownership;

use App\Entity\Customer;
use App\Entity\Invoice;
use App\Entity\User;
use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Extension\QueryItemExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;

final readonly class OwnershipExtension implements
    QueryCollectionExtensionInterface,
    QueryItemExtensionInterface
{
    /**
     * Chemin entre la ressource et son propriétaire.
     *
     * Customer : Customer -> user
     * Invoice  : Invoice -> customer -> user
     */
    private const OWNERSHIP_PATHS = [
        Customer::class => ['user'],
        Invoice::class => ['customer', 'user'],
    ];

    public function __construct(
        private Security $security,
    ) {
    }

    public function applyToCollection(
        QueryBuilder $queryBuilder,
        QueryNameGeneratorInterface $queryNameGenerator,
        string $resourceClass,
        ?\ApiPlatform\Metadata\Operation $operation = null,
        array $context = [],
    ): void {
        $this->applyOwnershipFilter(
            $queryBuilder,
            $queryNameGenerator,
            $resourceClass,
        );
    }

    public function applyToItem(
        QueryBuilder $queryBuilder,
        QueryNameGeneratorInterface $queryNameGenerator,
        string $resourceClass,
        array $identifiers,
        ?\ApiPlatform\Metadata\Operation $operation = null,
        array $context = [],
    ): void {
        $this->applyOwnershipFilter(
            $queryBuilder,
            $queryNameGenerator,
            $resourceClass,
        );
    }

    private function applyOwnershipFilter(
        QueryBuilder $queryBuilder,
        QueryNameGeneratorInterface $queryNameGenerator,
        string $resourceClass,
    ): void {
        $ownershipPath = self::OWNERSHIP_PATHS[$resourceClass] ?? null;

        // Les ressources non concernées ne sont pas filtrées.
        if ($ownershipPath === null) {
            return;
        }

        $currentUser = $this->security->getUser();

        // Aucun utilisateur authentifié : aucune ressource accessible.
        if (!$currentUser instanceof User) {
            $queryBuilder->andWhere('1 = 0');

            return;
        }

        $rootAlias = $queryBuilder->getRootAliases()[0];
        $currentAlias = $rootAlias;

        foreach ($ownershipPath as $association) {
            $joinAlias = $queryNameGenerator->generateJoinAlias($association);

            $queryBuilder->innerJoin(
                sprintf('%s.%s', $currentAlias, $association),
                $joinAlias,
            );

            $currentAlias = $joinAlias;
        }

        $queryBuilder
            ->andWhere(sprintf('%s = :current_user', $currentAlias))
            ->setParameter('current_user', $currentUser);
    }
}
