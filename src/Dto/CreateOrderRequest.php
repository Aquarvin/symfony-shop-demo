<?php
declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

class CreateOrderRequest
{
    #[Assert\NotBlank]
    #[Assert\Email]
    public string $customerEmail;

    /**
     * @var CreateOrderItemRequest[]
     */
    #[Assert\Count(min: 1, minMessage: 'Order must contain at least one item.')]
    #[Assert\Valid]
    public array $items = [];
}
