<?php
declare(strict_types=1);

namespace App\Exception;

class InsufficientStockException extends \DomainException
{
    public function __construct(string $productName, int $available, int $requested)
    {
        parent::__construct(sprintf(
            'Not enough stock for "%s": requested %d, available %d',
            $productName,
            $requested,
            $available
        ));
    }
}
