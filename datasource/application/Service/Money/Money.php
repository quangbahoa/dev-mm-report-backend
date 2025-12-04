<?php
declare(strict_types=1);

namespace app\Service\Money;

final class Money
{
    private float    $amount;
    private currency $currency;
    private float    $mainAmount;

    /**
     * @throws \InvalidArgumentException
     */
    public function __construct(float $amount, currency $currency, float $mainAmount)
    {
        if ($amount < 0) {
            throw new \InvalidArgumentException('Invalid amount');
        }

        if ($mainAmount < 0) {
            throw new \InvalidArgumentException('Invalid main amount');
        }

        $this->amount     = $amount;
        $this->currency   = $currency;
        $this->mainAmount = $mainAmount;
    }

    /**
     * 金额
     * @return float
     */
    public function amount(): float
    {
        return $this->amount;
    }

    /**
     * @return currency
     */
    public function currency(): currency
    {
        return $this->currency;
    }

    /**
     * @return float
     */
    public function mainAmount(): float
    {
        return $this->mainAmount;
    }

    /**
     * 格式化 输出
     * @return string
     */
    public function format(): string
    {
        return $this->currency->format($this->amount);
    }
}