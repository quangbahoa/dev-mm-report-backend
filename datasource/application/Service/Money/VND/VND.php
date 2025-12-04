<?php
declare(strict_types=1);

namespace app\Service\Money\VND;

use app\Service\Money\Currency;

final class VND implements Currency
{
    const SYMBOL = '₫';

    public function instance(): self
    {
        static $instance = null;
        if ($instance == null) {
            $instance = new self();
        }
        return $instance;
    }

    public function format(float $amount): string
    {
        return number_format($amount, 0, ',', '.');
    }

    public function symbol(): string
    {
        return self::SYMBOL;
    }
}