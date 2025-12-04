<?php
declare(strict_types=1);

namespace app\Service\Money\VND;

use app\Service\Money\Money;

class Factory implements \app\Service\Money\MoneyFactory
{
    private VND $currency;

    public function __construct()
    {
        $this->currency = new VND();
    }

    /**
     * @param float $mainAmount
     * @return Money
     * @throws \RuntimeException
     */
    public function create(float $mainAmount): Money
    {
        try {
            return new Money($mainAmount, $this->currency, $mainAmount);
        } catch (\InvalidArgumentException $e) {
            throw new \RuntimeException($e->getMessage(), $e->getCode(), $e);
        }
    }

    public function symbol(): string
    {
        return $this->currency->symbol();
    }

    /**
     * @return self
     * @throws \RuntimeException
     */
    public static function instance(): self
    {
        static $instance = null;

        if ($instance == null) {
            $instance = new self();
        }

        return $instance;
    }
}