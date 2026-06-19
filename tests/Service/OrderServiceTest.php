<?php
declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\CreateOrderItemRequest;
use App\Dto\CreateOrderRequest;
use App\Entity\Product;
use App\Exception\InsufficientStockException;
use App\Exception\ProductNotFoundException;
use App\Repository\OrderRepository;
use App\Repository\ProductRepository;
use App\Service\OrderService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Envelope;
use PHPUnit\Framework\MockObject\Stub;

class OrderServiceTest extends TestCase
{
    private ProductRepository&Stub $productRepository;
    private OrderRepository&Stub $orderRepository;
    private EntityManagerInterface&Stub $entityManager;
    private MessageBusInterface&Stub $messageBus;
    private OrderService $orderService;

    protected function setUp(): void
    {
        $this->productRepository = $this->createStub(ProductRepository::class);
        $this->entityManager = $this->createStub(EntityManagerInterface::class);
        $this->messageBus = $this->createStub(MessageBusInterface::class);
        $this->orderRepository = $this->createStub(OrderRepository::class);

        // Симулюємо поведінку реальної БД: id присвоюється в момент persist().
        $this->entityManager->method('persist')->willReturnCallback(function ($entity) {
            if ($entity instanceof \App\Entity\Order && $entity->getId() === null) {
                $reflection = new \ReflectionProperty(\App\Entity\Order::class, 'id');
                $reflection->setValue($entity, random_int(1, 100000));
            }
        });

        $this->messageBus->method('dispatch')->willReturnCallback(
            fn ($message) => new Envelope($message)
        );


        $this->orderService = new OrderService(
            productRepository: $this->productRepository,
            entityManager: $this->entityManager,
            messageBus: $this->messageBus,
            orderRepository: $this->orderRepository,
        );
    }

    public function testCreateOrderThrowsWhenProductNotFound(): void
    {
        $this->productRepository->method('find')->willReturn(null);

        $dto = $this->buildRequest(productId: 999, quantity: 1);

        $this->expectException(ProductNotFoundException::class);

        $this->orderService->createOrder($dto);
    }

    public function testCreateOrderThrowsWhenStockInsufficient(): void
    {
        $product = $this->buildProduct(stock: 2, priceCents: 1000);
        $this->productRepository->method('find')->willReturn($product);

        $dto = $this->buildRequest(productId: 1, quantity: 5);

        $this->expectException(InsufficientStockException::class);

        $this->orderService->createOrder($dto);
    }

    public function testCreateOrderReducesStockAndSnapshotsPrice(): void
    {
        $product = $this->buildProduct(stock: 10, priceCents: 1500);
        $this->productRepository->method('find')->willReturn($product);

        $dto = $this->buildRequest(productId: 1, quantity: 3);

        $order = $this->orderService->createOrder($dto);

        self::assertSame(7, $product->getStock(), 'Stock should be reduced by ordered quantity');
        self::assertSame(4500, $order->getTotalCents(), 'Total should be price * quantity');
        self::assertCount(1, $order->getItems());
        self::assertSame(1500, $order->getItems()->first()->getUnitPriceCents());
    }

    public function testCreateOrderDispatchesPaymentMessage(): void
    {
        $product = $this->buildProduct(stock: 10, priceCents: 1000);
        $this->productRepository->method('find')->willReturn($product);

        $dispatchedMessages = [];
        $localMessageBus = $this->createStub(MessageBusInterface::class);
        $localMessageBus->method('dispatch')->willReturnCallback(function ($message) use (&$dispatchedMessages) {
            $dispatchedMessages[] = $message;

            return new Envelope($message);
        });

        $orderService = new OrderService(
            productRepository: $this->productRepository,
            entityManager: $this->entityManager,
            messageBus: $localMessageBus,
            orderRepository: $this->orderRepository,
        );

        $dto = $this->buildRequest(productId: 1, quantity: 1);
        $order = $orderService->createOrder($dto);

        self::assertCount(1, $dispatchedMessages);
        self::assertInstanceOf(\App\Message\ProcessPaymentMessage::class, $dispatchedMessages[0]);
        self::assertSame($order->getId(), $dispatchedMessages[0]->getOrderId());
    }

    private function buildProduct(int $stock, int $priceCents): Product
    {
        $product = new Product();
        $product->setName('Test Product');
        $product->setPriceCents($priceCents);
        $product->setStock($stock);
        $product->setCreatedAt(new \DateTimeImmutable());

        return $product;
    }

    private function buildRequest(int $productId, int $quantity): CreateOrderRequest
    {
        $item = new CreateOrderItemRequest();
        $item->productId = $productId;
        $item->quantity = $quantity;

        $dto = new CreateOrderRequest();
        $dto->customerEmail = 'test@example.com';
        $dto->items = [$item];

        return $dto;
    }
}
