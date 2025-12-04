<?php
declare(strict_types=1);

namespace app\shop\model\Exceptions;

class OrderNotPurchaseOrderException extends \Exception
{
    private int $orderID;

    public function __construct(int $orderID)
    {
        parent::__construct("Order [{$orderID}] is not a purchase order");
        $this->orderID = $orderID;
    }

    public function orderID(): int
    {
        return $this->orderID;
    }
}
