<?php
declare(strict_types=1);

namespace App\Controller;

use App\Dto\PaymentWebhookRequest;
use App\Exception\OrderNotFoundException;
use App\Service\OrderService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('/api/webhook')]
class WebhookController extends AbstractController
{
    public function __construct(
        private readonly SerializerInterface $serializer,
        private readonly ValidatorInterface $validator,
        private readonly OrderService $orderService,
        private readonly string $webhookSecret,
    ) {
    }

    #[Route('/payment', name: 'webhook_payment', methods: ['POST'])]
    public function payment(Request $request): JsonResponse
    {
        $providedSecret = $request->headers->get('X-Webhook-Secret');

        if (!$providedSecret || !hash_equals($this->webhookSecret, $providedSecret)) {
            return $this->json(['error' => 'Invalid webhook signature'], Response::HTTP_UNAUTHORIZED);
        }

        try {
            $dto = $this->serializer->deserialize($request->getContent(), PaymentWebhookRequest::class, 'json');
        } catch (\Throwable) {
            return $this->json(['error' => 'Invalid request payload'], Response::HTTP_BAD_REQUEST);
        }

        $violations = $this->validator->validate($dto);
        if (count($violations) > 0) {
            $errors = [];
            foreach ($violations as $violation) {
                $errors[$violation->getPropertyPath()] = $violation->getMessage();
            }

            return $this->json(['errors' => $errors], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $order = $this->orderService->applyPaymentResult($dto->orderId, $dto->status);
        } catch (OrderNotFoundException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_NOT_FOUND);
        }

        return $this->json($order);
    }
}
