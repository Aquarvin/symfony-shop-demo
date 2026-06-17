<?php
declare(strict_types=1);

namespace App\Exception;

class ProductNotFoundException extends \DomainException
{
    public function __construct(int $productId)
    {
        parent::__construct(sprintf('Product #%d not found', $productId));
    }
}
