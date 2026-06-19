<?php
declare(strict_types=1);

namespace App\Service;

use App\Dto\CreateOrderRequest;
use App\Entity\Order;
use App\Entity\OrderItem;
use App\Enum\OrderStatus;
use App\Exception\InsufficientStockException;
use App\Exception\ProductNotFoundException;
use App\Message\ProcessPaymentMessage;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

class OrderService
{
    public function __construct(
        private readonly ProductRepository $productRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly MessageBusInterface $messageBus,
    ) {
    }

    public function createOrder(CreateOrderRequest $dto): Order
    {
        $order = new Order();
        $order->setCustomerEmail($dto->customerEmail);
        $order->setStatus(OrderStatus::Submitted);

        $totalCents = 0;

        foreach ($dto->items as $itemDto) {
            $product = $this->productRepository->find($itemDto->productId);

            if (!$product) {
                throw new ProductNotFoundException($itemDto->productId);
            }

            if ($product->getStock() < $itemDto->quantity) {
                throw new InsufficientStockException($product->getName(), $product->getStock(), $itemDto->quantity);
            }

            $orderItem = new OrderItem();
            $orderItem->setProduct($product);
            $orderItem->setQuantity($itemDto->quantity);
            $orderItem->setUnitPriceCents($product->getPriceCents());

            $order->addItem($orderItem);
            $totalCents += $orderItem->getSubtotalCents();

            $product->setStock($product->getStock() - $itemDto->quantity);
        }

        $order->setTotalCents($totalCents);

        $this->entityManager->persist($order);
        $this->entityManager->flush();

        $this->messageBus->dispatch(new ProcessPaymentMessage($order->getId()));

        return $order;
    }
}
