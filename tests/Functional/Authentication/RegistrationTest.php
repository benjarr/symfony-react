<?php

namespace App\Tests\Functional\Authentication;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class RegistrationTest extends WebTestCase
{
    private ?string $registeredEmail = null;

    public function testUserCanRegisterSuccessfully(): void
    {
        $client = static::createClient();

        $this->registeredEmail = sprintf(
            'registration-%s@example.com',
            bin2hex(random_bytes(6))
        );

        $client->request(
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
                'password' => 'SecurePassword123!',
            ], JSON_THROW_ON_ERROR),
        );

        self::assertResponseStatusCodeSame(201);

        $responseContent = $client->getResponse()->getContent();

        self::assertNotFalse($responseContent);

        $responseData = json_decode(
            $responseContent,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        self::assertArrayNotHasKey('password', $responseData);

        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(
            EntityManagerInterface::class
        );

        /** @var User|null $user */
        $user = $entityManager->getRepository(User::class)->findOneBy([
            'email' => $this->registeredEmail,
        ]);

        self::assertNotNull($user);
        self::assertSame('Jean', $user->getFirstName());
        self::assertSame('Dupont', $user->getLastName());

        self::assertNotSame('SecurePassword123!', $user->getPassword());

        /** @var UserPasswordHasherInterface $passwordHasher */
        $passwordHasher = static::getContainer()->get(
            UserPasswordHasherInterface::class
        );

        self::assertTrue(
            $passwordHasher->isPasswordValid(
                $user,
                'SecurePassword123!'
            )
        );
    }

    public function testUserCannotRegisterWithAnExistingEmail(): void
    {
        $client = static::createClient();

        $this->registeredEmail = sprintf(
            'duplicate-%s@example.com',
            bin2hex(random_bytes(6))
        );

        $payload = [
            'email' => $this->registeredEmail,
            'firstName' => 'Jean',
            'lastName' => 'Dupont',
            'password' => 'SecurePassword123!',
        ];

        $headers = [
            'CONTENT_TYPE' => 'application/ld+json',
            'HTTP_ACCEPT' => 'application/ld+json',
        ];

        // Première inscription
        $client->request(
            'POST',
            '/api/users',
            server: $headers,
            content: json_encode($payload, JSON_THROW_ON_ERROR),
        );

        self::assertResponseStatusCodeSame(201);

        // Deuxième inscription avec le même email
        $client->request(
            'POST',
            '/api/users',
            server: $headers,
            content: json_encode($payload, JSON_THROW_ON_ERROR),
        );

        self::assertResponseStatusCodeSame(422);
    }

    public function testUserCannotRegisterWithInvalidData(): void
    {
        $client = static::createClient();

        $payload = [
            'email' => 'invalid-email',
            'firstName' => 'J',
            'lastName' => 'D',
            'password' => '',
        ];

        $client->request(
            'POST',
            '/api/users',
            server: [
                'CONTENT_TYPE' => 'application/ld+json',
                'HTTP_ACCEPT' => 'application/ld+json',
            ],
            content: json_encode($payload, JSON_THROW_ON_ERROR),
        );

        self::assertResponseStatusCodeSame(422);

        $responseContent = $client->getResponse()->getContent();

        self::assertNotFalse($responseContent);

        $responseData = json_decode(
            $responseContent,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        self::assertArrayHasKey('violations', $responseData);
        self::assertNotEmpty($responseData['violations']);
    }

    public function testUserCannotRegisterWithAdminRole(): void
    {
        $client = static::createClient();

        $this->registeredEmail = sprintf(
            'security-%s@example.com',
            bin2hex(random_bytes(6))
        );

        $client->request(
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
                'password' => 'SecurePassword123!',
                'roles' => ['ROLE_ADMIN'],
            ], JSON_THROW_ON_ERROR),
        );

        $statusCode = $client->getResponse()->getStatusCode();

        self::assertContains(
            $statusCode,
            [201, 400, 403, 422]
        );

        if ($statusCode === 201) {
            /** @var EntityManagerInterface $entityManager */
            $entityManager = static::getContainer()->get(
                EntityManagerInterface::class
            );

            $user = $entityManager->getRepository(User::class)->findOneBy([
                'email' => $this->registeredEmail,
            ]);

            self::assertNotNull($user);

            self::assertNotContains(
                'ROLE_ADMIN',
                $user->getRoles(),
                'A public registration must never grant ROLE_ADMIN.'
            );
        }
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
