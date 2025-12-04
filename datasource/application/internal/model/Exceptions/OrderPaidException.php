<?php
declare(strict_types=1);

namespace app\internal\model\Exceptions;

final class OrderPaidException extends \Exception
{
    public function __construct(int $orderID)
    {
        parent::__construct("order [{$orderID}] has already paid");
    }
}