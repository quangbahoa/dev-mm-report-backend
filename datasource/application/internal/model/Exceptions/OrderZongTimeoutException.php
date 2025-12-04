<?php
declare(strict_types=1);

namespace app\internal\model\Exceptions;

final class OrderZongTimeoutException extends \Exception
{
    public function __construct(int $orderID)
    {
        parent::__construct("order zong [{$orderID}] has timed out");
    }
}
