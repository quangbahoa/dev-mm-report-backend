<?php
declare(strict_types=1);

namespace app\internal\model\Exceptions;

final class InsufficientStockException extends \Exception
{
    public function __construct(int $currentStock)
    {
        parent::__construct("insufficient stock. current stock: {$currentStock}");
    }
}