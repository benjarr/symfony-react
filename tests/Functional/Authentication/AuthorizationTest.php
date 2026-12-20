<?php

namespace App\Tests\Functional\Authentication;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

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
