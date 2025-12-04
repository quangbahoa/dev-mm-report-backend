<?php
declare(strict_types=1);

namespace app\Service\Money\USD;

final class ExchangeRate
{
    const BASE_MAIN_AMOUNT = 1000;
    private float $usd;

    /**
     * @param float $usd
     * @throws \InvalidArgumentException
     */
    private function __construct(float $usd)
    {
        if ($usd <= 0) {
            throw new \InvalidArgumentException('Invalid usd amount');
        }

        $this->usd = $usd;
    }

    /**
     * @return self
     * @throws \InvalidArgumentException
     * @throws \RuntimeException
     */
    public static function instance(): self
    {
        $usd = (float)get_config_value('vnd_1000_to_usd');

        if ($usd <= 0) {
            throw new \RuntimeException('Unable to obtain a valid exchange rate');
        }

        return new self($usd);
    }

    /**
     * @param float $mainAmount
     * @return float
     */
    public function convert(float $mainAmount): float
    {
        if ($mainAmount === 0.0) {
            return 0.0;
        }

        return max(round(($mainAmount * $this->usd) / self::BASE_MAIN_AMOUNT, 2), 0.01);
    }

    public function convertToMain(float $usdAmount): float
    {
        if ($usdAmount === 0.0) {
            return 0.0;
        }

        return max(round(($usdAmount * self::BASE_MAIN_AMOUNT) / $this->usd, 2), 1);
    }
}