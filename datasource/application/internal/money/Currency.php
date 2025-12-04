<?php
declare(strict_types=1);

namespace app\internal\money;

final class Currency
{
    const DEFAULT_MAX_AMOUNT = 9999999999999.99;
    const DEFAULT_SCALE      = 2;

    // 货币代码
    private string $iosCode;
    // 货币符号
    private string $symbol;
    // 金额格式化
    private CurrencyAmountFormatter $formatter;
    // 金额精度
    private int $scale;
    // 最大金额
    private float $maxAmount;

    public function __construct(
        string                  $iosCode,
        string                  $symbol,
        CurrencyAmountFormatter $formatter,
        int                     $scale = self::DEFAULT_SCALE,
        float                   $maxAmount = self::DEFAULT_MAX_AMOUNT

    )
    {
        if ($scale < 0) {
            throw new \InvalidArgumentException('scale must be greater than or equal to 0');
        }

        if ($maxAmount < 0) {
            throw new \InvalidArgumentException('max amount must be greater than or equal to 0');
        }

        $this->iosCode   = $iosCode;
        $this->symbol    = $symbol;
        $this->formatter = $formatter;
        $this->scale     = $scale;
        $this->maxAmount = $this->convertPrecision($maxAmount);
    }

    /**
     * 货币代码
     *
     * @return string
     */
    public function iosCode(): string
    {
        return $this->iosCode;
    }

    /**
     * 货币符号
     *
     * @return string
     */
    public function symbol(): string
    {
        return $this->symbol;
    }

    /**
     * 金额精度
     *
     * @return int
     */
    public function scale(): int
    {
        return $this->scale;
    }

    /**
     * 转换金额精度
     *
     * @param float $amount
     * @return float
     */
    public function convertPrecision(float $amount): float
    {
        return (float)bcadd((string)$amount, '0', $this->scale);
    }

    /**
     * 单位金额
     *
     * @return float
     */
    public function unitAmount(): float
    {
        return (float)bcpow('10', "-{$this->scale}", $this->scale);
    }

    /**
     * 最大金额
     *
     * @return float
     */
    public function maxAmount(): float
    {
        return $this->maxAmount;
    }

    /**
     * 判断金额是否超过最大金额
     *
     * @param float $amount
     * @return bool
     */
    public function isAmountExceeded(float $amount): bool
    {
        return $amount > $this->maxAmount;
    }

    /**
     * 格式化金额
     *
     * @param float $amount
     * @param int|null $scale
     * @return string
     */
    public function formatAmount(float $amount, ?int $scale = null): string
    {
        return $this->formatter->format($amount, $scale !== null ? $scale : $this->scale);
    }
}