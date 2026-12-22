<?php

namespace App\Tests\Functional\Ownership;

use App\Entity\Customer;
use App\Entity\Invoice;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class InvoiceOwnershipTest extends WebTestCase
{
    private const PASSWORD = 'SecurePassword123!';

    private KernelBrowser $client;

    private string $aliceEmail;
    private string $bobEmail;

    private int $aliceCustomerId;
    private int $bobCustomerId;

    private int $aliceInvoiceId;
    private int $bobInvoiceId;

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

        $entityManager = static::getContainer()->get(
            EntityManagerInterface::class
        );

        $passwordHasher = static::getContainer()->get(
            UserPasswordHasherInterface::class
        );

        // Alice.
        $alice = new User();
        $alice->setEmail($this->aliceEmail);
        $alice->setFirstName('Alice');
        $alice->setLastName('Test');
        $alice->setPassword(
            $passwordHasher->hashPassword($alice, self::PASSWORD)
        );

        // Bob.
        $bob = new User();
        $bob->setEmail($this->bobEmail);
        $bob->setFirstName('Bob');
        $bob->setLastName('Test');
        $bob->setPassword(
            $passwordHasher->hashPassword($bob, self::PASSWORD)
        );

        // Client d'Alice.
        $aliceCustomer = new Customer();
        $aliceCustomer
            ->setFirstName('ClientAlice')
            ->setLastName('Test')
            ->setEmail('invoice.alice@example.com')
            ->setUser($alice);

        // Client de Bob.
        $bobCustomer = new Customer();
        $bobCustomer
            ->setFirstName('ClientBob')
            ->setLastName('Test')
            ->setEmail('invoice.bob@example.com')
            ->setUser($bob);

        // Facture d'Alice.
        $aliceInvoice = new Invoice();
        $aliceInvoice
            ->setAmount(1000)
            ->setSentAt(new \DateTime('2026-01-01'))
            ->setStatus('SENT')
            ->setChrono(1)
            ->setCustomer($aliceCustomer);

        // Facture de Bob.
        $bobInvoice = new Invoice();
        $bobInvoice
            ->setAmount(2000)
            ->setSentAt(new \DateTime('2026-01-02'))
            ->setStatus('SENT')
            ->setChrono(2)
            ->setCustomer($bobCustomer);

        foreach ([
            $alice,
            $bob,
            $aliceCustomer,
            $bobCustomer,
            $aliceInvoice,
            $bobInvoice,
        ] as $entity) {
            $entityManager->persist($entity);
        }

        $entityManager->flush();

        $this->aliceCustomerId = $aliceCustomer->getId();
        $this->bobCustomerId = $bobCustomer->getId();

        $this->aliceInvoiceId = $aliceInvoice->getId();
        $this->bobInvoiceId = $bobInvoice->getId();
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

    public function testUserCannotAccessAnotherUsersInvoice(): void
    {
        $token = $this->authenticateAsAlice();

        $this->client->request(
            'GET',
            sprintf('/api/invoices/%d', $this->bobInvoiceId),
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
                'Alice ne doit pas consulter la facture de Bob. HTTP reçu : %d. Réponse : %s',
                $statusCode,
                $this->client->getResponse()->getContent()
            )
        );
    }

    public function testUserCannotSeeAnotherUsersInvoicesInCollection(): void
    {
        $token = $this->authenticateAsAlice();

        $this->client->request(
            'GET',
            '/api/invoices',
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

        $invoiceIds = array_column(
            $responseData['member'] ?? [],
            'id'
        );

        self::assertNotContains(
            $this->bobInvoiceId,
            $invoiceIds,
            'La collection des factures d’Alice ne doit pas contenir les factures de Bob.'
        );
    }

    public function testUserCannotModifyAnotherUsersInvoice(): void
    {
        $token = $this->authenticateAsAlice();

        $this->client->request(
            'PUT',
            sprintf('/api/invoices/%d', $this->bobInvoiceId),
            server: [
                'CONTENT_TYPE' => 'application/ld+json',
                'HTTP_ACCEPT' => 'application/ld+json',
                'HTTP_AUTHORIZATION' => sprintf('Bearer %s', $token),
            ],
            content: json_encode([
                'amount' => 9999,
                'sentAt' => '2026-01-02T00:00:00+00:00',
                'status' => 'PAID',
                'chrono' => 99,
                'customer' => sprintf('/api/customers/%d', $this->bobCustomerId),
            ], JSON_THROW_ON_ERROR),
        );

        $statusCode = $this->client->getResponse()->getStatusCode();

        self::assertContains(
            $statusCode,
            [403, 404],
            sprintf(
                'Alice ne doit pas modifier la facture de Bob. HTTP reçu : %d. Réponse : %s',
                $statusCode,
                $this->client->getResponse()->getContent()
            )
        );
    }

    public function testUserCannotDeleteAnotherUsersInvoice(): void
    {
        $token = $this->authenticateAsAlice();

        $this->client->request(
            'DELETE',
            sprintf('/api/invoices/%d', $this->bobInvoiceId),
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
                'Alice ne doit pas supprimer la facture de Bob. HTTP reçu : %d. Réponse : %s',
                $statusCode,
                $this->client->getResponse()->getContent()
            )
        );

        $entityManager = static::getContainer()->get(
            EntityManagerInterface::class
        );

        $entityManager->clear();

        $invoice = $entityManager
            ->getRepository(Invoice::class)
            ->find($this->bobInvoiceId);

        self::assertNotNull(
            $invoice,
            'La facture de Bob doit toujours exister.'
        );
    }

    public function testUserCannotCreateInvoiceForAnotherUsersCustomer(): void
    {
        $token = $this->authenticateAsAlice();

        $entityManager = static::getContainer()->get(
            EntityManagerInterface::class
        );

        $bobCustomer = $entityManager
            ->getRepository(Customer::class)
            ->find($this->bobCustomerId);

        self::assertNotNull($bobCustomer);

        $invoicesBefore = $entityManager
            ->getRepository(Invoice::class)
            ->count(['customer' => $bobCustomer]);

        $this->client->request(
            'POST',
            '/api/invoices',
            server: [
                'CONTENT_TYPE' => 'application/ld+json',
                'HTTP_ACCEPT' => 'application/ld+json',
                'HTTP_AUTHORIZATION' => sprintf('Bearer %s', $token),
            ],
            content: json_encode([
                'amount' => 5000,
                'sentAt' => '2026-12-21T00:00:00+00:00',
                'status' => 'SENT',
                'chrono' => 3,
                'customer' => sprintf('/api/customers/%d', $this->bobCustomerId),
            ], JSON_THROW_ON_ERROR),
        );

        $statusCode = $this->client->getResponse()->getStatusCode();

        self::assertContains(
            $statusCode,
            [400, 403, 404],
            sprintf(
                'Alice ne doit pas créer une facture pour le client de Bob. HTTP reçu : %d. Réponse : %s',
                $statusCode,
                $this->client->getResponse()->getContent()
            )
        );

        $invoicesAfter = $entityManager
            ->getRepository(Invoice::class)
            ->count(['customer' => $bobCustomer]);

        self::assertSame(
            $invoicesBefore,
            $invoicesAfter,
            'Aucune facture ne doit être créée pour le client de Bob.'
        );
    }

    public function testUserCannotIncrementAnotherUsersInvoice(): void
    {
        $token = $this->authenticateAsAlice();

        $this->client->request(
            'POST',
            sprintf('/api/invoices/%d/increment', $this->bobInvoiceId),
            server: [
                'HTTP_AUTHORIZATION' => sprintf('Bearer %s', $token),
                'HTTP_ACCEPT' => 'application/ld+json',
            ],
        );

        $connection = static::getContainer()
            ->get(EntityManagerInterface::class)
            ->getConnection();

        $chrono = $connection->fetchOne(
            'SELECT chrono FROM invoice WHERE id = ?',
            [$this->bobInvoiceId]
        );

        self::assertSame(
            2,
            (int) $chrono,
            'Alice ne doit pas pouvoir incrémenter la facture de Bob.'
        );
    }

    public function testUserCannotSeeAnotherUsersCustomerInvoices(): void
    {
        $token = $this->authenticateAsAlice();

        $this->client->request(
            'GET',
            sprintf('/api/customers/%d/invoices', $this->bobCustomerId),
            server: [
                'HTTP_AUTHORIZATION' => sprintf('Bearer %s', $token),
                'HTTP_ACCEPT' => 'application/ld+json',
            ],
        );

        $response = $this->client->getResponse();
        $content = $response->getContent();

        self::assertStringNotContainsString(
            sprintf('"id":%d', $this->bobInvoiceId),
            $content,
            'Alice ne doit pas voir les factures du client de Bob.'
        );
    }

    protected function tearDown(): void
    {
        if (static::$kernel !== null) {
            $entityManager = static::getContainer()->get(
                EntityManagerInterface::class
            );

            foreach ([$this->aliceInvoiceId, $this->bobInvoiceId] as $id) {
                $invoice = $entityManager
                    ->getRepository(Invoice::class)
                    ->find($id);

                if ($invoice !== null) {
                    $entityManager->remove($invoice);
                }
            }

            $entityManager->flush();

            foreach ([$this->aliceCustomerId, $this->bobCustomerId] as $id) {
                $customer = $entityManager
                    ->getRepository(Customer::class)
                    ->find($id);

                if ($customer !== null) {
                    $entityManager->remove($customer);
                }
            }

            $entityManager->flush();

            foreach ([$this->aliceEmail, $this->bobEmail] as $email) {
                $user = $entityManager
                    ->getRepository(User::class)
                    ->findOneBy(['email' => $email]);

                if ($user !== null) {
                    $entityManager->remove($user);
                }
            }

            $entityManager->flush();
        }

        parent::tearDown();
    }
}