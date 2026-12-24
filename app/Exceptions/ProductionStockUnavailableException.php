<?php

namespace App\Exceptions;

class ProductionStockUnavailableException extends UserFacingException
{
    public function __construct(
        public readonly string $productName,
        public readonly string $ingredientName,
        public readonly float $requiredQuantity,
        public readonly string $baseUnit,
    ) {
        parent::__construct("Production cannot be recorded because {$ingredientName} does not have enough stock.");
    }
}
