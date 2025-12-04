<?php
declare(strict_types=1);

namespace app\internal\money;

/**
 * 金额格式化
 */
final class CurrencyAmountFormatter
{
    const DECIMAL_SEPARATOR   = '.';
    const THOUSANDS_SEPARATOR = ',';

    // 金额小数点分隔符
    private string $decimalSeparator;
    // 金额千位分隔符
    private string $thousandsSeparator;

    public function __construct($decimalSeparator = self::DECIMAL_SEPARATOR, $thousandsSeparator = self::THOUSANDS_SEPARATOR)
    {
        $this->decimalSeparator   = $decimalSeparator;
        $this->thousandsSeparator = $thousandsSeparator;
    }

    /**
     * 格式化金额
     *
     * @param float $amount
     * @param int $scale
     * @return string
     */
    public function format(float $amount, int $scale): string
    {
        if ($scale < 0) {
            throw new \InvalidArgumentException('scale must be greater than or equal to 0');
        }

        if (ceil($amount) === $amount) {
            return number_format($amount, 0, $this->decimalSeparator, $this->thousandsSeparator);
        }

        return number_format($amount, $scale, $this->decimalSeparator, $this->thousandsSeparator);
    }
}
