<?php
declare(strict_types=1);

namespace app\internal\model\Exceptions;

final class OrderZongPaidException extends \Exception
{
    public function __construct(int $orderID)
    {
        parent::__construct("order zong [{$orderID}] has already been paid");
    }
}
