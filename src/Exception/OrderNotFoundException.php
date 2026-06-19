<?php
declare(strict_types=1);

namespace App\Exception;

class OrderNotFoundException extends \DomainException
{
    public function __construct(int $orderId)
    {
        parent::__construct(sprintf('Order #%d not found', $orderId));
    }
}
