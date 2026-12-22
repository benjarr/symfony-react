<?php

namespace App\Tests\Functional\Ownership;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

final class UserOwnershipTest extends WebTestCase
{
    private const PASSWORD = 'SecurePassword123!';

    private ?KernelBrowser $client = null;

    private string $aliceEmail;
    private string $bobEmail;

    private ?int $aliceId = null;
    private ?int $bobId = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = static::createClient();

        $suffix = bin2hex(random_bytes(6));

        $this->aliceEmail = sprintf('alice-%s@example.com', $suffix);
        $this->bobEmail = sprintf('bob-%s@example.com', $suffix);

        $this->registerUser($this->aliceEmail, 'Alice');
        $this->registerUser($this->bobEmail, 'Bob');

        $entityManager = static::getContainer()
            ->get(EntityManagerInterface::class);

        $alice = $entityManager->getRepository(User::class)
            ->findOneBy(['email' => $this->aliceEmail]);

        $bob = $entityManager->getRepository(User::class)
            ->findOneBy(['email' => $this->bobEmail]);

        self::assertNotNull($alice);
        self::assertNotNull($bob);

        $this->aliceId = $alice->getId();
        $this->bobId = $bob->getId();
    }

    public function testUserCanAccessOwnProfile(): void
    {
        $token = $this->authenticate($this->aliceEmail);

        $this->client->request(
            'GET',
            sprintf('/api/users/%d', $this->aliceId),
            server: [
                'HTTP_ACCEPT' => 'application/ld+json',
                'HTTP_AUTHORIZATION' => sprintf('Bearer %s', $token),
            ],
        );

        self::assertResponseIsSuccessful();
    }

    public function testUserCannotAccessAnotherUsersProfile(): void
    {
        $token = $this->authenticate($this->aliceEmail);

        $this->client->request(
            'GET',
            sprintf('/api/users/%d', $this->bobId),
            server: [
                'HTTP_ACCEPT' => 'application/ld+json',
                'HTTP_AUTHORIZATION' => sprintf('Bearer %s', $token),
            ],
        );

        self::assertResponseStatusCodeSame(403);
    }

    public function testUserCanUpdateOwnProfile(): void
    {
        $token = $this->authenticate($this->aliceEmail);

        $this->client->request(
            'PATCH',
            sprintf('/api/users/%d', $this->aliceId),
            server: [
                'CONTENT_TYPE' => 'application/merge-patch+json',
                'HTTP_ACCEPT' => 'application/ld+json',
                'HTTP_AUTHORIZATION' => sprintf('Bearer %s', $token),
            ],
            content: json_encode([
                'firstName' => 'AliceModified',
            ], JSON_THROW_ON_ERROR),
        );

        self::assertResponseIsSuccessful();
    }

    public function testUserCannotUpdateAnotherUsersProfile(): void
    {
        $token = $this->authenticate($this->aliceEmail);

        $this->client->request(
            'PATCH',
            sprintf('/api/users/%d', $this->bobId),
            server: [
                'CONTENT_TYPE' => 'application/merge-patch+json',
                'HTTP_ACCEPT' => 'application/ld+json',
                'HTTP_AUTHORIZATION' => sprintf('Bearer %s', $token),
            ],
            content: json_encode([
                'firstName' => 'HackedName',
            ], JSON_THROW_ON_ERROR),
        );

        self::assertResponseStatusCodeSame(403);

        $entityManager = static::getContainer()
            ->get(EntityManagerInterface::class);

        $entityManager->clear();

        $bob = $entityManager->getRepository(User::class)
            ->find($this->bobId);

        self::assertNotNull($bob);
        self::assertSame('Bob', $bob->getFirstName());
    }

    public function testUserCannotDeleteAnotherUsersAccount(): void
    {
        $token = $this->authenticate($this->aliceEmail);

        $this->client->request(
            'DELETE',
            sprintf('/api/users/%d', $this->bobId),
            server: [
                'HTTP_ACCEPT' => 'application/ld+json',
                'HTTP_AUTHORIZATION' => sprintf('Bearer %s', $token),
            ],
        );

        self::assertResponseStatusCodeSame(403);

        $entityManager = static::getContainer()
            ->get(EntityManagerInterface::class);

        $entityManager->clear();

        self::assertNotNull(
            $entityManager->getRepository(User::class)->find($this->bobId),
            'Bob account must not be deleted by Alice.'
        );
    }

    public function testUserCollectionIsNotExposed(): void
    {
        $token = $this->authenticate($this->aliceEmail);

        $this->client->request(
            'GET',
            '/api/users',
            server: [
                'HTTP_ACCEPT' => 'application/ld+json',
                'HTTP_AUTHORIZATION' => sprintf('Bearer %s', $token),
            ],
        );

        self::assertResponseStatusCodeSame(405);
    }

    public function testAnonymousCannotAccessApiEntrypoint(): void
    {
        $this->client->request(
            'GET',
            '/api',
            server: ['HTTP_ACCEPT' => 'application/ld+json'],
        );

        self::assertResponseStatusCodeSame(401);
    }

    public function testAnonymousCannotAccessApiDocumentation(): void
    {
        $this->client->request(
            'GET',
            '/api/docs',
            server: ['HTTP_ACCEPT' => 'application/ld+json'],
        );

        self::assertResponseStatusCodeSame(401);
    }

    public function testAnonymousCannotAccessCustomers(): void
    {
        $this->client->request(
            'GET',
            '/api/customers',
            server: ['HTTP_ACCEPT' => 'application/ld+json'],
        );

        self::assertResponseStatusCodeSame(401);
    }

    public function testAnonymousCannotAccessInvoices(): void
    {
        $this->client->request(
            'GET',
            '/api/invoices',
            server: ['HTTP_ACCEPT' => 'application/ld+json'],
        );

        self::assertResponseStatusCodeSame(401);
    }

    public function testAnonymousCannotAccessUserProfile(): void
    {
        $this->client->request(
            'GET',
            sprintf('/api/users/%d', $this->aliceId),
            server: ['HTTP_ACCEPT' => 'application/ld+json'],
        );

        self::assertResponseStatusCodeSame(401);
    }

    public function testAnonymousCannotAccessGenidEndpoint(): void
    {
        $this->client->request('GET', '/api/.well-known/genid/test');

        self::assertResponseStatusCodeSame(401);
    }

    public function testAnonymousCannotAccessValidationErrorsEndpoint(): void
    {
        $this->client->request('GET', '/api/validation_errors/1');

        self::assertResponseStatusCodeSame(401);
    }

    public function testAnonymousCannotAccessJsonLdContextEndpoint(): void
    {
        $this->client->request(
            'GET',
            '/api/contexts/Customer',
            server: ['HTTP_ACCEPT' => 'application/ld+json'],
        );

        self::assertResponseStatusCodeSame(401);
    }

    public function testAnonymousCannotAccessApiErrorsEndpoint(): void
    {
        $this->client->request('GET', '/api/errors/404');

        self::assertResponseStatusCodeSame(401);
    }

    private function registerUser(string $email, string $firstName): void
    {
        $this->client->request(
            'POST',
            '/api/users',
            server: [
                'CONTENT_TYPE' => 'application/ld+json',
                'HTTP_ACCEPT' => 'application/ld+json',
            ],
            content: json_encode([
                'email' => $email,
                'firstName' => $firstName,
                'lastName' => 'Test',
                'password' => self::PASSWORD,
            ], JSON_THROW_ON_ERROR),
        );

        self::assertResponseStatusCodeSame(201);
    }

    private function authenticate(string $email): string
    {
        $this->client->request(
            'POST',
            '/api/login_check',
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
            ],
            content: json_encode([
                'email' => $email,
                'password' => self::PASSWORD,
            ], JSON_THROW_ON_ERROR),
        );

        self::assertResponseIsSuccessful();

        $responseContent = $this->client->getResponse()->getContent();

        self::assertNotFalse($responseContent);

        $responseData = json_decode(
            $responseContent,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        self::assertArrayHasKey('token', $responseData);

        return $responseData['token'];
    }

    protected function tearDown(): void
    {
        if (static::$kernel !== null) {
            $entityManager = static::getContainer()
                ->get(EntityManagerInterface::class);

            foreach ([$this->aliceEmail, $this->bobEmail] as $email) {
                $user = $entityManager->getRepository(User::class)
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
