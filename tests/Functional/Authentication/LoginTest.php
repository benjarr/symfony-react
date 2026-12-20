<?php

namespace App\Tests\Functional\Authentication;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

final class LoginTest extends WebTestCase
{
    private ?string $registeredEmail = null;
    private ?KernelBrowser $client = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = static::createClient();

        $this->registeredEmail = sprintf(
            'login-%s@example.com',
            bin2hex(random_bytes(6))
        );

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
                'password' => 'SecurePassword123!',
            ], JSON_THROW_ON_ERROR),
        );

        self::assertResponseStatusCodeSame(201);
    }

    public function testUserCanLoginWithValidCredentials(): void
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
                'password' => 'SecurePassword123!',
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
    }

    public function testUserCannotLoginWithInvalidPassword(): void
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
                'password' => 'WrongPassword123!',
            ], JSON_THROW_ON_ERROR),
        );

        self::assertResponseStatusCodeSame(401);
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
