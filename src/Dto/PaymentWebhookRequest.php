<?php
declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

class PaymentWebhookRequest
{
    #[Assert\NotBlank]
    #[Assert\Positive]
    public int $orderId;

    #[Assert\NotBlank]
    #[Assert\Choice(choices: ['paid', 'failed'])]
    public string $status;
}
