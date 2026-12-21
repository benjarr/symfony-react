<?php

namespace App\Tests\Functional\Authentication;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AuthorizationTest extends WebTestCase
{
    private const PASSWORD = 'SecurePassword123!';

    private ?string $registeredEmail = null;

    private ?KernelBrowser $client = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = static::createClient();

        $this->registeredEmail = sprintf(
            'authorization-%s@example.com',
            bin2hex(random_bytes(6))
        );

        // Création d'un utilisateur via l'API d'inscription.
        $this->client->request(
            'POST',
            '/api/users',
            server: [
                'CONTENT_TYPE' => 'application/ld+json',
                'HTTP_ACCEPT' => 'application/ld+json',
            ],
            content: json_encode([
                'email' => $this->registeredEmail,
                'firstName' => 'Jean',
                'lastName' => 'Dupont',
                'password' => self::PASSWORD,
            ], JSON_THROW_ON_ERROR),
        );

        self::assertResponseStatusCodeSame(201);
    }

    public function testAccessIsDeniedWithoutJwt(): void
    {
        $this->client->request(
            'GET',
            '/api/customers',
            server: [
                'HTTP_ACCEPT' => 'application/ld+json',
            ],
        );

        self::assertResponseStatusCodeSame(401);
    }

    public function testAccessIsDeniedWithInvalidJwt(): void
    {
        $this->client->request(
            'GET',
            '/api/customers',
            server: [
                'HTTP_ACCEPT' => 'application/ld+json',
                'HTTP_AUTHORIZATION' => 'Bearer invalid.jwt.token',
            ],
        );

        self::assertResponseStatusCodeSame(401);
    }

    public function testAccessIsGrantedWithValidJwt(): void
    {
        $token = $this->authenticate();

        $this->client->request(
            'GET',
            '/api/customers',
            server: [
                'HTTP_ACCEPT' => 'application/ld+json',
                'HTTP_AUTHORIZATION' => sprintf('Bearer %s', $token),
            ],
        );

        self::assertResponseStatusCodeSame(200);
    }

    public function testInvoiceAccessIsDeniedWithoutJwt(): void
    {
        $this->client->request(
            'GET',
            '/api/invoices',
            server: [
                'HTTP_ACCEPT' => 'application/ld+json',
            ],
        );

        self::assertResponseStatusCodeSame(401);
    }

    /**
     * Authenticate the registered user and return its JWT.
     */
    private function authenticate(): string
    {
        $this->client->request(
            'POST',
            '/api/login_check',
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
            ],
            content: json_encode([
                'email' => $this->registeredEmail,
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
        self::assertNotEmpty($responseData['token']);

        return $responseData['token'];
    }

    public function testUserCannotGrantItselfAdminRole(): void
    {
        $token = $this->authenticate();

        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(
            EntityManagerInterface::class
        );

        $user = $entityManager->getRepository(User::class)->findOneBy([
            'email' => $this->registeredEmail,
        ]);

        self::assertNotNull($user);

        $userId = $user->getId();

        $this->client->request(
            'PATCH',
            sprintf('/api/users/%s', $userId),
            server: [
                'CONTENT_TYPE' => 'application/merge-patch+json',
                'HTTP_ACCEPT' => 'application/ld+json',
                'HTTP_AUTHORIZATION' => sprintf('Bearer %s', $token),
            ],
            content: json_encode([
                'roles' => ['ROLE_ADMIN'],
            ], JSON_THROW_ON_ERROR),
        );

        $statusCode = $this->client->getResponse()->getStatusCode();

        self::assertContains(
            $statusCode,
            [200, 204, 400, 403, 422],
            'Unexpected response when attempting to modify user roles.'
        );

        $entityManager->clear();

        $updatedUser = $entityManager->getRepository(User::class)->find($userId);

        self::assertNotNull($updatedUser);

        self::assertNotContains(
            'ROLE_ADMIN',
            $updatedUser->getRoles(),
            'An authenticated user must never be able to grant itself ROLE_ADMIN.'
        );
    }

    public function testUserPasswordCannotBeUpdatedThroughProfilePatch(): void
    {
        $token = $this->authenticate();

        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(
            EntityManagerInterface::class
        );

        $user = $entityManager->getRepository(User::class)->findOneBy([
            'email' => $this->registeredEmail,
        ]);

        self::assertNotNull($user);

        $userId = $user->getId();
        $originalPasswordHash = $user->getPassword();

        $newPassword = 'NewSecurePassword456!';

        $this->client->request(
            'PATCH',
            sprintf('/api/users/%s', $userId),
            server: [
                'CONTENT_TYPE' => 'application/merge-patch+json',
                'HTTP_ACCEPT' => 'application/ld+json',
                'HTTP_AUTHORIZATION' => sprintf('Bearer %s', $token),
            ],
            content: json_encode([
                'password' => $newPassword,
            ], JSON_THROW_ON_ERROR),
        );

        $entityManager->clear();

        $updatedUser = $entityManager->getRepository(User::class)->find($userId);

        self::assertNotNull($updatedUser);

        self::assertSame(
            $originalPasswordHash,
            $updatedUser->getPassword(),
            'The profile PATCH must not modify the password.'
        );

        /** @var UserPasswordHasherInterface $passwordHasher */
        $passwordHasher = static::getContainer()->get(
            UserPasswordHasherInterface::class
        );

        self::assertTrue(
            $passwordHasher->isPasswordValid($updatedUser, self::PASSWORD),
            'The original password must remain valid.'
        );

        self::assertFalse(
            $passwordHasher->isPasswordValid($updatedUser, $newPassword),
            'The new password must not become valid through profile PATCH.'
        );
    }

    protected function tearDown(): void
    {
        if ($this->registeredEmail !== null && static::$kernel !== null) {
            /** @var EntityManagerInterface $entityManager */
            $entityManager = static::getContainer()->get(
                EntityManagerInterface::class
            );

            $user = $entityManager->getRepository(User::class)->findOneBy([
                'email' => $this->registeredEmail,
            ]);

            if ($user !== null) {
                $entityManager->remove($user);
                $entityManager->flush();
            }
        }

        parent::tearDown();
    }
}
