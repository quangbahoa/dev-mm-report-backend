<?php
declare(strict_types=1);

namespace app\Service\Exceptions;

final class MemberInsufficientBalanceException extends \Exception
{
    private int   $memberID;
    private float $balance;

    public function __construct(int $memberID, float $balance)
    {
        parent::__construct("Member [{$memberID}] insufficient balance");

        $this->memberID = $memberID;
        $this->balance = $balance;
    }

    public function memberID(): int
    {
        return $this->memberID;
    }

    public function balance(): float
    {
        return $this->balance;
    }
}