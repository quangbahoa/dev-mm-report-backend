<?php
declare(strict_types=1);

namespace app\Service\Money;

interface ExchangeRate
{
    public function convert(float $amount): float;
}