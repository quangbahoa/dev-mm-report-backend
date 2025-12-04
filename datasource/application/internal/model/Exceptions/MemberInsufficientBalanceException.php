<?php
declare(strict_types=1);

namespace app\internal\model\Exceptions;

final class MemberInsufficientBalanceException extends \Exception
{
    public function __construct(int $memberID)
    {
        parent::__construct("Member [{$memberID}] insufficient balance");
    }
}
