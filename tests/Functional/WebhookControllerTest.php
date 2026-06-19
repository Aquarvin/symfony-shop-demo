<?php
declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Order;
use App\Enum\OrderStatus;

class WebhookControllerTest extends ApiWebTestCase
{
    private const TEST_WEBHOOK_SECRET = 'test-webhook-secret';

    public function testWebhookRejectsMissingSecret(): void
    {
        $orderId = $this->createSubmittedOrder();

        $this->jsonRequest('POST', '/api/webhook/payment', [
            'orderId' => $orderId,
            'status' => 'paid',
        ]);

        self::assertResponseStatusCodeSame(401);
    }

    public function testWebhookRejectsWrongSecret(): void
    {
        $orderId = $this->createSubmittedOrder();

        $this->client->request(
            'POST',
            '/api/webhook/payment',
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_WEBHOOK_SECRET' => 'wrong-secret',
            ],
            content: json_encode(['orderId' => $orderId, 'status' => 'paid'])
        );

        self::assertResponseStatusCodeSame(401);
    }

    public function testWebhookMarksOrderAsPaid(): void
    {
        $orderId = $this->createSubmittedOrder();

        $this->callWebhook($orderId, 'paid');

        self::assertResponseIsSuccessful();

        $data = json_decode($this->client->getResponse()->getContent(), true);
        self::assertSame('paid', $data['status']);
    }

    public function testWebhookMarksOrderAsCancelledOnFailedPayment(): void
    {
        $orderId = $this->createSubmittedOrder();

        $this->callWebhook($orderId, 'failed');

        $data = json_decode($this->client->getResponse()->getContent(), true);
        self::assertSame('cancelled', $data['status']);
    }

    public function testWebhookIsIdempotent(): void
    {
        $orderId = $this->createSubmittedOrder();

        $this->callWebhook($orderId, 'paid');
        $this->callWebhook($orderId, 'paid');

        self::assertResponseIsSuccessful();

        $order = $this->entityManager->getRepository(Order::class)->find($orderId);

        self::assertSame(OrderStatus::Paid, $order->getStatus());
    }

    public function testWebhookReturns404ForUnknownOrder(): void
    {
        $this->callWebhook(999999, 'paid');

        self::assertResponseStatusCodeSame(404);
    }

    private function callWebhook(int $orderId, string $status): void
    {
        $this->client->request(
            'POST',
            '/api/webhook/payment',
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_WEBHOOK_SECRET' => self::TEST_WEBHOOK_SECRET,
            ],
            content: json_encode(['orderId' => $orderId, 'status' => $status])
        );
    }

    private function createSubmittedOrder(): int
    {
        $token = $this->getAuthToken();

        $this->jsonRequest('POST', '/api/orders', [
            'customerEmail' => 'buyer@example.com',
            'items' => [['productId' => 1, 'quantity' => 1]],
        ], $token);

        $data = json_decode($this->client->getResponse()->getContent(), true);

        return $data['id'];
    }
}
