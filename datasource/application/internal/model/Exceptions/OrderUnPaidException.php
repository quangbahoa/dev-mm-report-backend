<?php
declare(strict_types=1);

namespace app\internal\model\Exceptions;

class OrderUnPaidException extends \Exception
{
    private int $orderID;

    public function __construct(int $orderID)
    {
        parent::__construct("Order [{$orderID}] is unpaid");
        $this->orderID = $orderID;
    }

    public function orderID(): int
    {
        return $this->orderID;
    }
}