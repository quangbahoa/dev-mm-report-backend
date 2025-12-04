<?php
declare(strict_types=1);

namespace app\Service\Money\USD;

use app\Service\Money\Currency;

final class USD implements Currency
{
    const SYMBOL = '$';

    public function format(float $amount): string
    {
        return number_format($amount, 2);
    }

    public function symbol(): string
    {
        return self::SYMBOL;
    }
}