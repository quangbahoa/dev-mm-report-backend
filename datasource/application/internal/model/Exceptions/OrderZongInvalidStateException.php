<?php
declare(strict_types=1);

namespace app\internal\model\Exceptions;

final class OrderZongInvalidStateException extends \Exception
{
    public function __construct($message = "invalid state")
    {
        parent::__construct($message);
    }
}