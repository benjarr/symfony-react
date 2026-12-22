<?php

namespace App\Tests\Functional\Ownership;

use App\Entity\Customer;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class CustomerOwnershipTest extends WebTestCase
{
    private const PASSWORD = 'SecurePassword123!';

    private KernelBrowser $client;

    private string $aliceEmail;
    private string $bobEmail;

    private int $aliceCustomerId;
    private int $bobCustomerId;

    private array $createdCustomerEmails = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = static::createClient();

        $this->aliceEmail = sprintf(
            'alice-%s@example.com',
            bin2hex(random_bytes(6))
        );

        $this->bobEmail = sprintf(
            'bob-%s@example.com',
            bin2hex(random_bytes(6))
        );

        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(
            EntityManagerInterface::class
        );

        /** @var UserPasswordHasherInterface $passwordHasher */
        $passwordHasher = static::getContainer()->get(
            UserPasswordHasherInterface::class
        );

        // Création d'Alice.
        $alice = new User();
        $alice->setEmail($this->aliceEmail);
        $alice->setFirstName('Alice');
        $alice->setLastName('Test');
        $alice->setPassword(
            $passwordHasher->hashPassword($alice, self::PASSWORD)
        );

        // Création de Bob.
        $bob = new User();
        $bob->setEmail($this->bobEmail);
        $bob->setFirstName('Bob');
        $bob->setLastName('Test');
        $bob->setPassword(
            $passwordHasher->hashPassword($bob, self::PASSWORD)
        );

        // Création du client d'Alice.
        $aliceCustomer = new Customer();
        $aliceCustomer
            ->setFirstName('ClientAlice')
            ->setLastName('Test')
            ->setEmail('client.alice@example.com')
            ->setUser($alice);

        // Création du client de Bob.
        $bobCustomer = new Customer();
        $bobCustomer
            ->setFirstName('ClientBob')
            ->setLastName('Test')
            ->setEmail('client.bob@example.com')
            ->setUser($bob);

        $entityManager->persist($alice);
        $entityManager->persist($bob);
        $entityManager->persist($aliceCustomer);
        $entityManager->persist($bobCustomer);

        $entityManager->flush();

        $this->aliceCustomerId = $aliceCustomer->getId();
        $this->bobCustomerId = $bobCustomer->getId();
    }

    public function testUserCannotSeeAnotherUsersCustomersInCollection(): void
    {
        // Alice s'authentifie.
        $this->client->request(
            'POST',
            '/api/login_check',
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
            ],
            content: json_encode([
                'email' => $this->aliceEmail,
                'password' => self::PASSWORD,
            ], JSON_THROW_ON_ERROR),
        );

        self::assertResponseIsSuccessful();

        $responseData = json_decode(
            $this->client->getResponse()->getContent(),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $token = $responseData['token'];

        // Alice consulte la collection des clients.
        $this->client->request(
            'GET',
            '/api/customers',
            server: [
                'HTTP_ACCEPT' => 'application/ld+json',
                'HTTP_AUTHORIZATION' => sprintf('Bearer %s', $token),
            ],
        );

        self::assertResponseIsSuccessful();

        $responseData = json_decode(
            $this->client->getResponse()->getContent(),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $customerIds = array_column($responseData['member'] ?? [], 'id');

        self::assertNotContains(
            $this->bobCustomerId,
            $customerIds,
            'La collection des clients d’Alice ne doit pas contenir les clients de Bob.'
        );
    }

    public function testUserCannotAccessAnotherUsersCustomer(): void
    {
        // Alice s'authentifie.
        $this->client->request(
            'POST',
            '/api/login_check',
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
            ],
            content: json_encode([
                'email' => $this->aliceEmail,
                'password' => self::PASSWORD,
            ], JSON_THROW_ON_ERROR),
        );

        self::assertResponseIsSuccessful();

        $responseData = json_decode(
            $this->client->getResponse()->getContent(),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        self::assertArrayHasKey('token', $responseData);

        $token = $responseData['token'];

        // Alice essaie de consulter le client de Bob.
        $this->client->request(
            'GET',
            sprintf('/api/customers/%d', $this->bobCustomerId),
            server: [
                'HTTP_ACCEPT' => 'application/ld+json',
                'HTTP_AUTHORIZATION' => sprintf('Bearer %s', $token),
            ],
        );

        $statusCode = $this->client->getResponse()->getStatusCode();

        self::assertContains(
            $statusCode,
            [403, 404],
            sprintf(
                'Alice ne doit pas accéder au client de Bob. HTTP reçu : %d. Réponse : %s',
                $statusCode,
                $this->client->getResponse()->getContent()
            )
        );
    }

    public function testUserCannotModifyAnotherUsersCustomer(): void
    {
        $this->client->request(
            'POST',
            '/api/login_check',
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
            ],
            content: json_encode([
                'email' => $this->aliceEmail,
                'password' => self::PASSWORD,
            ], JSON_THROW_ON_ERROR),
        );

        self::assertResponseIsSuccessful();

        $responseData = json_decode(
            $this->client->getResponse()->getContent(),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $token = $responseData['token'];

        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(
            EntityManagerInterface::class
        );

        $bobCustomer = $entityManager
            ->getRepository(Customer::class)
            ->find($this->bobCustomerId);

        self::assertNotNull($bobCustomer);

        $bobUserId = $bobCustomer->getUser()->getId();

        $this->client->request(
            'PUT',
            sprintf('/api/customers/%d', $this->bobCustomerId),
            server: [
                'CONTENT_TYPE' => 'application/ld+json',
                'HTTP_ACCEPT' => 'application/ld+json',
                'HTTP_AUTHORIZATION' => sprintf('Bearer %s', $token),
            ],
            content: json_encode([
                'firstName' => 'ModifiedByAlice',
                'lastName' => 'Test',
                'email' => 'client.bob@example.com',
                'company' => null,
                'user' => sprintf('/api/users/%d', $bobUserId),
            ], JSON_THROW_ON_ERROR),
        );

        $statusCode = $this->client->getResponse()->getStatusCode();

        self::assertContains(
            $statusCode,
            [403, 404],
            sprintf(
                'Alice ne doit pas modifier le client de Bob. HTTP reçu : %d. Réponse : %s',
                $statusCode,
                $this->client->getResponse()->getContent()
            )
        );
    }

    public function testUserCannotDeleteAnotherUsersCustomer(): void
    {
        // Alice s'authentifie.
        $this->client->request(
            'POST',
            '/api/login_check',
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
            ],
            content: json_encode([
                'email' => $this->aliceEmail,
                'password' => self::PASSWORD,
            ], JSON_THROW_ON_ERROR),
        );

        self::assertResponseIsSuccessful();

        $responseData = json_decode(
            $this->client->getResponse()->getContent(),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $token = $responseData['token'];

        // Alice essaie de supprimer le client de Bob.
        $this->client->request(
            'DELETE',
            sprintf('/api/customers/%d', $this->bobCustomerId),
            server: [
                'HTTP_ACCEPT' => 'application/ld+json',
                'HTTP_AUTHORIZATION' => sprintf('Bearer %s', $token),
            ],
        );

        $statusCode = $this->client->getResponse()->getStatusCode();

        self::assertContains(
            $statusCode,
            [403, 404],
            sprintf(
                'Alice ne doit pas supprimer le client de Bob. HTTP reçu : %d. Réponse : %s',
                $statusCode,
                $this->client->getResponse()->getContent()
            )
        );

        // Vérification directe en base de données.
        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(
            EntityManagerInterface::class
        );

        $entityManager->clear();

        $bobCustomer = $entityManager
            ->getRepository(Customer::class)
            ->find($this->bobCustomerId);

        self::assertNotNull(
            $bobCustomer,
            'Le client de Bob doit toujours exister après la tentative de suppression.'
        );
    }

    public function testCreatedCustomerIsAutomaticallyOwnedByAuthenticatedUser(): void
    {
        $token = $this->authenticateAsAlice();

        $email = sprintf('new-customer-%s@example.com', bin2hex(random_bytes(5)));
        $this->createdCustomerEmails[] = $email;

        $this->client->request(
            'POST',
            '/api/customers',
            server: [
                'CONTENT_TYPE' => 'application/ld+json',
                'HTTP_ACCEPT' => 'application/ld+json',
                'HTTP_AUTHORIZATION' => sprintf('Bearer %s', $token),
            ],
            content: json_encode([
                'firstName' => 'NewCustomer',
                'lastName' => 'Test',
                'email' => $email,
                'company' => null,
            ], JSON_THROW_ON_ERROR),
        );

        self::assertResponseStatusCodeSame(201);

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        $customer = $entityManager->getRepository(Customer::class)
            ->findOneBy(['email' => $email]);

        self::assertNotNull($customer);
        self::assertSame($this->aliceEmail, $customer->getUser()?->getEmail());
    }

    public function testCreatedCustomerCannotBeAssignedToAnotherUser(): void
    {
        $token = $this->authenticateAsAlice();

        $email = sprintf('forged-customer-%s@example.com', bin2hex(random_bytes(5)));
        $this->createdCustomerEmails[] = $email;

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);

        $bob = $entityManager->getRepository(User::class)
            ->findOneBy(['email' => $this->bobEmail]);

        self::assertNotNull($bob);

        $this->client->request(
            'POST',
            '/api/customers',
            server: [
                'CONTENT_TYPE' => 'application/ld+json',
                'HTTP_ACCEPT' => 'application/ld+json',
                'HTTP_AUTHORIZATION' => sprintf('Bearer %s', $token),
            ],
            content: json_encode([
                'firstName' => 'ForgedCustomer',
                'lastName' => 'Test',
                'email' => $email,
                'company' => null,
                'user' => sprintf('/api/users/%d', $bob->getId()),
            ], JSON_THROW_ON_ERROR),
        );

        self::assertResponseStatusCodeSame(201);

        $entityManager->clear();

        $customer = $entityManager->getRepository(Customer::class)
            ->findOneBy(['email' => $email]);

        self::assertNotNull($customer);
        self::assertSame(
            $this->aliceEmail,
            $customer->getUser()?->getEmail(),
            'Alice ne doit pas pouvoir attribuer son nouveau client à Bob.'
        );
    }

    public function testUserCannotTransferOwnCustomerToAnotherUser(): void
    {
        $token = $this->authenticateAsAlice();

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);

        $bob = $entityManager->getRepository(User::class)
            ->findOneBy(['email' => $this->bobEmail]);

        self::assertNotNull($bob);

        $this->client->request(
            'PUT',
            sprintf('/api/customers/%d', $this->aliceCustomerId),
            server: [
                'CONTENT_TYPE' => 'application/ld+json',
                'HTTP_ACCEPT' => 'application/ld+json',
                'HTTP_AUTHORIZATION' => sprintf('Bearer %s', $token),
            ],
            content: json_encode([
                'firstName' => 'ModifiedAlice',
                'lastName' => 'Test',
                'email' => 'client.alice@example.com',
                'company' => null,
                'user' => sprintf('/api/users/%d', $bob->getId()),
            ], JSON_THROW_ON_ERROR),
        );

        self::assertResponseIsSuccessful();

        $entityManager->clear();

        $customer = $entityManager->getRepository(Customer::class)
            ->find($this->aliceCustomerId);

        self::assertNotNull($customer);
        self::assertSame(
            $this->aliceEmail,
            $customer->getUser()?->getEmail(),
            'Alice ne doit pas pouvoir transférer son client à Bob.'
        );
    }

    protected function tearDown(): void
    {
        if (static::$kernel !== null) {
            /** @var EntityManagerInterface $entityManager */
            $entityManager = static::getContainer()->get(
                EntityManagerInterface::class
            );

            $aliceCustomer = $entityManager
                ->getRepository(Customer::class)
                ->findOneBy(['email' => 'client.alice@example.com']);

            $bobCustomer = $entityManager
                ->getRepository(Customer::class)
                ->findOneBy(['email' => 'client.bob@example.com']);

            if ($aliceCustomer !== null) {
                $entityManager->remove($aliceCustomer);
            }

            if ($bobCustomer !== null) {
                $entityManager->remove($bobCustomer);
            }

            // Suppression des clients créés pendant les tests.
            foreach ($this->createdCustomerEmails as $email) {
                $customer = $entityManager
                    ->getRepository(Customer::class)
                    ->findOneBy(['email' => $email]);

                if ($customer !== null) {
                    $entityManager->remove($customer);
                }
            }

            $entityManager->flush();

            $alice = $entityManager->getRepository(User::class)
                ->findOneBy(['email' => $this->aliceEmail]);

            $bob = $entityManager->getRepository(User::class)
                ->findOneBy(['email' => $this->bobEmail]);

            if ($alice !== null) {
                $entityManager->remove($alice);
            }

            if ($bob !== null) {
                $entityManager->remove($bob);
            }

            $entityManager->flush();
        }

        parent::tearDown();
    }

    private function authenticateAsAlice(): string
    {
        $this->client->request(
            'POST',
            '/api/login_check',
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
            ],
            content: json_encode([
                'email' => $this->aliceEmail,
                'password' => self::PASSWORD,
            ], JSON_THROW_ON_ERROR),
        );

        self::assertResponseIsSuccessful();

        $responseData = json_decode(
            $this->client->getResponse()->getContent(),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        self::assertArrayHasKey('token', $responseData);

        return $responseData['token'];
    }
}
