<?php
declare(strict_types=1);

namespace app\Service\Money\USD;

use app\Service\Money\Money;
use app\Service\Money\MoneyFactory;

final class Factory implements MoneyFactory
{
    private USD          $currency;
    private ExchangeRate $exchangeRate;

    private function __construct(ExchangeRate $exchangeRate)
    {
        $this->exchangeRate = $exchangeRate;
        $this->currency     = new USD();
    }

    /**
     * @return self
     * @throws \RuntimeException
     */
    public static function instance(): self
    {
        static $instance = null;

        if ($instance == null) {
            $instance = new self(ExchangeRate::instance());
        }

        return $instance;
    }

    /**
     * @param float $mainAmount
     * @return Money
     * @throws \RuntimeException
     */
    public function create(float $mainAmount): Money
    {
        try {
            return new Money($this->exchangeRate->convert($mainAmount), $this->currency, $mainAmount);
        } catch (\InvalidArgumentException $e) {
            throw new \RuntimeException($e->getMessage(), $e->getCode(), $e);
        }
    }

    public function createFromUSD(float $amount): Money
    {
        try {
            return new Money($amount, $this->currency, $this->exchangeRate->convertToMain($amount));
        } catch (\InvalidArgumentException $e) {
            throw new \RuntimeException($e->getMessage(), $e->getCode(), $e);
        }
    }

    public function symbol(): string
    {
        return $this->currency->symbol();
    }
}