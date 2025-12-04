<?php
declare(strict_types=1);

namespace app\internal\model\Exceptions;

class WithdrawMemberExceedsMonthlyLimitException extends \Exception
{
    private int $number;

    public function __construct(int $number)
    {
        parent::__construct("Member exceeds monthly withdraw limit of {$number}");
        $this->number = $number;
    }

    public function number(): int
    {
        return $this->number;
    }
}