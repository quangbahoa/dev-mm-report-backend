<?php
declare(strict_types=1);

namespace app\internal\model\Exceptions;

final class OrderShopShippedException extends \Exception
{
    private int $orderID;

    public function __construct(int $orderID)
    {
        parent::__construct("Order [{$orderID}] has been shipped");
        $this->orderID = $orderID;
    }

    public function orderID(): int
    {
        return $this->orderID;
    }
}