<?php
declare(strict_types=1);

namespace app\internal\model\Exceptions;

final class OrderDeletedException extends \Exception
{
    public function __construct(int $orderID)
    {
        parent::__construct("order [{$orderID}] has been deleted");
    }
}