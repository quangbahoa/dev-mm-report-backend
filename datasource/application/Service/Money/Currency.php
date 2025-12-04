<?php
declare(strict_types=1);

namespace app\Service\Money;

interface Currency
{
    public function format(float $amount): string;

    public function symbol(): string;
}