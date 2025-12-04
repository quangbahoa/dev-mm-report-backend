<?php
declare(strict_types=1);

namespace app\Service\ShopDeliveryFee\DeliveryFee;

class IncrDeliveryFee
{
    private float $unitPrice;
    private float $incrPrice;

    public function __construct(float $unitPrice, float $incrPrice)
    {
        $this->unitPrice  = $unitPrice;
        $this->incrPrice  = $incrPrice;
    }

    /**
     * 计算运费
     * @param int $num
     * @return float
     */
    public function deliveryFee(int $num): float
    {
        if ($num <= 0) {
            return 0;
        }

        if ($num === 1) {
            return $this->unitPrice;
        }

        return (float)bcadd((string)$this->unitPrice, bcmul((string)($num - 1), (string)$this->incrPrice, 2), 2);
        // return $this->unitPrice + ($num - 1) * $this->incrPrice;
    }}