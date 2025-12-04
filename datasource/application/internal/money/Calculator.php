<?php
declare(strict_types=1);

namespace app\internal\money;

/**
 * 金额计算器
 */
final class Calculator
{
    const PERCENTAGE_SCALE = 2;

    private Currency $currency;

    // 百分比精度
    private int $percentageScale;

    public function __construct(Currency $currency, int $percentageScale = self::PERCENTAGE_SCALE)
    {
        $this->currency        = $currency;
        $this->percentageScale = $percentageScale;
    }

    /**
     * 计算金额之和
     *
     * @param float $amount1
     * @param float $amount2
     * @return float
     */
    public function add(float $amount1, float $amount2): float
    {
        return (float)bcadd(
            $this->convertPrecision($amount1),
            $this->convertPrecision($amount2),
            $this->scale()
        );
    }

    /**
     * 计算金额之差
     *
     * @param float $amount1
     * @param float $amount2
     * @return float
     */
    public function sub(float $amount1, float $amount2): float
    {
        return (float)bcsub(
            $this->convertPrecision($amount1),
            $this->convertPrecision($amount2),
            $this->scale()
        );
    }

    /**
     * 计算金额之和
     *
     * @param float ...$amounts
     * @return float
     */
    public function sum(float ...$amounts): float
    {
        return (float)array_reduce($amounts, function ($carry, $amount) {
            return bcadd(
                $carry,
                $this->convertPrecision($amount),
                $this->scale()
            );
        }, '0');
    }

    /**
     * 计算金额与倍数的乘积
     *
     * @param float $amount
     * @param int $factor
     * @return float
     */
    public function mulByFactor(float $amount, int $factor): float
    {
        return (float)bcmul(
            $this->convertPrecision($amount),
            (string)$factor,
            $this->scale()
        );
    }

    /**
     * 两个金额之间的百分比差异。
     *
     * @param float $numerator
     * @param float $denominator
     * @return float
     */
    public function percentageDifference(float $numerator, float $denominator): float
    {
        $numerator   = $this->convertPrecision($numerator);
        $denominator = $this->convertPrecision($denominator);

        if ($numerator === '0') {
            return 0.00;
        }

        $aa = bcsub($denominator, $numerator, $this->scale());

        $division = bcdiv($aa, $denominator, 2 + $this->percentageScale);

        try {
            return (float)bcmul($division, '100', $this->percentageScale);
        } catch (\Exception $e) {
            return 0.00;
        }
    }

    /**
     * 百分比分配器
     *
     * @param float $fundAmount
     * @param float $allocationCapAmount
     * @param int $allocationTimes
     * @return allocator
     */
    public function allocate(float $fundAmount, float $allocationCapAmount, int $allocationTimes): allocator
    {
        return new allocator($fundAmount, $allocationCapAmount, $allocationTimes, $this->currency);
    }


    /**
     * 转换金额精度
     *
     * @param float $amount
     * @return float
     */
    private function convertPrecision(float $amount): string
    {
        return (string)$this->currency->convertPrecision($amount);
    }

    /**
     * 金额精度
     *
     * @return int
     */
    private function scale(): int
    {
        return $this->currency->scale();
    }
}
