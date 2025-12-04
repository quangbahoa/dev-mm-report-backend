<?php
declare(strict_types=1);

namespace app\Service\Money;

interface MoneyFactory
{
    /**
     * @param float $mainAmount
     * @return Money
     * @throws \RuntimeException
     */
    public function create(float $mainAmount): Money;

    public function symbol(): string;
}