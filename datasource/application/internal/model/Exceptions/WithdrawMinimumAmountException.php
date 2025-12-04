<?php
declare(strict_types=1);

namespace app\internal\model\Exceptions;

class WithdrawMinimumAmountException extends \Exception
{
    private float $minAmount;

    public function __construct(float $minAmount)
    {
        parent::__construct("Withdrawal amount must be at least {$minAmount}");
        $this->minAmount = $minAmount;
    }

    public function minAmount(): float
    {
        return $this->minAmount;
    }
}