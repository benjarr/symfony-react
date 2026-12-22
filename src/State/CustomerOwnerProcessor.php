<?php

declare(strict_types=1);

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Customer;
use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * @implements ProcessorInterface<Customer, Customer>
 */
final readonly class CustomerOwnerProcessor implements ProcessorInterface
{
    public function __construct(
        private Security $security,

        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private ProcessorInterface $persistProcessor,
    ) {
    }

    public function process(
        mixed $data,
        Operation $operation,
        array $uriVariables = [],
        array $context = [],
    ): mixed {
        if (!$data instanceof Customer) {
            return $this->persistProcessor->process(
                $data,
                $operation,
                $uriVariables,
                $context,
            );
        }

        $currentUser = $this->security->getUser();

        if (!$currentUser instanceof User) {
            throw new AccessDeniedHttpException(
                'Un utilisateur authentifié est nécessaire pour gérer un client.'
            );
        }

        // Le propriétaire est toujours celui de la session authentifiée.
        $data->setUser($currentUser);

        return $this->persistProcessor->process(
            $data,
            $operation,
            $uriVariables,
            $context,
        );
    }
}
