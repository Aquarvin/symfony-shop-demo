<?php
declare(strict_types=1);

namespace App\Tests\Functional;

class OrderControllerTest extends ApiWebTestCase
{
    public function testCreateOrderRequiresAuthentication(): void
    {
        $this->jsonRequest('POST', '/api/orders', [
            'customerEmail' => 'test@example.com',
            'items' => [['productId' => 1, 'quantity' => 1]],
        ]);

        self::assertResponseStatusCodeSame(401);
    }

    public function testCreateOrderSucceedsAndReducesStock(): void
    {
        $token = $this->getAuthToken();

        $this->jsonRequest('POST', '/api/orders', [
            'customerEmail' => 'buyer@example.com',
            'items' => [['productId' => 1, 'quantity' => 2]],
        ], $token);

        self::assertResponseStatusCodeSame(201);

        $data = json_decode($this->client->getResponse()->getContent(), true);

        self::assertSame('submitted', $data['status']);
        self::assertSame(3998, $data['totalCents']);

        $this->client->request('GET', '/api/products/1');
        $product = json_decode($this->client->getResponse()->getContent(), true);

        self::assertSame(48, $product['stock']);
    }

    public function testCreateOrderFailsValidationWithInvalidEmail(): void
    {
        $token = $this->getAuthToken();

        $this->jsonRequest('POST', '/api/orders', [
            'customerEmail' => 'not-an-email',
            'items' => [['productId' => 1, 'quantity' => 1]],
        ], $token);

        self::assertResponseStatusCodeSame(422);
    }

    public function testCreateOrderFailsWhenInsufficientStock(): void
    {
        $token = $this->getAuthToken();

        $this->jsonRequest('POST', '/api/orders', [
            'customerEmail' => 'buyer@example.com',
            'items' => [['productId' => 1, 'quantity' => 9999]],
        ], $token);

        self::assertResponseStatusCodeSame(422);

        $data = json_decode($this->client->getResponse()->getContent(), true);
        self::assertStringContainsString('Not enough stock', $data['error']);
    }

    public function testCreateOrderFailsWhenProductDoesNotExist(): void
    {
        $token = $this->getAuthToken();

        $this->jsonRequest('POST', '/api/orders', [
            'customerEmail' => 'buyer@example.com',
            'items' => [['productId' => 99999, 'quantity' => 1]],
        ], $token);

        self::assertResponseStatusCodeSame(422);
    }
}
