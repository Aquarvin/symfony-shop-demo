<?php
declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\ProcessPaymentMessage;
use App\Repository\OrderRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
class ProcessPaymentMessageHandler
{
    public function __construct(
        private readonly OrderRepository $orderRepository,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(ProcessPaymentMessage $message): void
    {
        $order = $this->orderRepository->find($message->getOrderId());

        if (!$order) {
            $this->logger->warning('Order not found for payment processing', ['orderId' => $message->getOrderId()]);

            return;
        }

        $this->logger->info('Payment processing started for order', [
            'orderId' => $order->getId(),
            'totalCents' => $order->getTotalCents(),
        ]);

        // Тут у реальній системі був би виклик до платіжного провайдера.
        // У демо платіжка підтверджує оплату асинхронно через окремий webhook.
    }
}
