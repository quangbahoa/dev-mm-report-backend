<?php
declare(strict_types=1);

namespace app\internal;

use app\internal\money\Calculator;
use app\internal\money\Currency;
use app\internal\money\CurrencyAmountFormatter;

define('MONEY_CURRENCY_IOS_CODE', 'VND');
define('MONEY_CURRENCY_SYMBOL', '₫');
define('MONEY_MAX_AMOUNT', 9999999999999.00);
define('MONEY_SCALE', 0);
define('MONEY_DECIMAL_SEPARATOR', ',');
define('MONEY_THOUSANDS_SEPARATOR', '.');
define('MONEY_CURRENCY_SYMBOL_KEY', 'currency_symbol');
define('MONEY_NAME_FORMAT_SUFFIX', '_format');

/**
 * 货币
 *
 * @return Currency
 */
function moneyCurrency(): Currency
{
    static $currency = null;
    if ($currency === null) {
        $currency = new Currency(
            MONEY_CURRENCY_IOS_CODE,
            MONEY_CURRENCY_SYMBOL,
            new CurrencyAmountFormatter(MONEY_DECIMAL_SEPARATOR, MONEY_THOUSANDS_SEPARATOR),
            MONEY_SCALE,
            MONEY_MAX_AMOUNT
        );
    }

    return $currency;
}

/**
 * 判断金额是否超过最大金额
 *
 * @param float $amount
 * @return bool
 */
function moneyIsAmountExceedsMax(float $amount): bool
{
    return moneyCurrency()->isAmountExceeded($amount);
}

/**
 * 金额计算器
 *
 * @return Calculator
 */
function moneyCalculator(): Calculator
{
    static $calculator = null;
    if ($calculator === null) {
        $calculator = new Calculator(moneyCurrency());
    }
    return $calculator;
}

/**
 * 转换金额精度
 *
 * @param float $amount
 * @return float
 */
function moneyConvertPrecision(float $amount): float
{
    return moneyCurrency()->convertPrecision($amount);
}

/**
 * 金额格式化
 *
 * @param float $amount
 * @param int|null $scale
 * @return string
 */
function moneyFormatAmount($amount, ?int $scale = null): string
{
    return moneyCurrency()->formatAmount((float)$amount, $scale);
}

/**
 * 格式化金额集合
 *
 * @param array<string, float> $amounts 金额集合, key 为 名称, value 为 金额
 * @return void
 */
function moneyFormatAmounts(array $amounts): array
{
    if (array_key_exists(MONEY_CURRENCY_SYMBOL_KEY, $amounts)) {
        throw new \RuntimeException(sprintf('The key [%s] must not exist in the amount collection.', MONEY_CURRENCY_SYMBOL_KEY));
    }

    $nameFormatter = static function (string $name) {
        return $name . MONEY_NAME_FORMAT_SUFFIX;
    };

    $currency = moneyCurrency();

    $result = [
        MONEY_CURRENCY_SYMBOL_KEY => $currency->symbol(),
    ];

    foreach ($amounts as $name => $amount) {
        $result[$name]                 = $currency->convertPrecision((float)$amount);
        $result[$nameFormatter($name)] = $currency->formatAmount((float)$amount);
    }

    return $result;
}
