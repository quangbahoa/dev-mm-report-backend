<?php
declare(strict_types=1);

namespace app\Service\ShopDeliveryFee\DeliveryFee;

/**
 * 免运费
 */
class FreeDelivery
{
    private float $thresholdPrice;

    public function __construct(float $thresholdPrice)
    {
        $this->thresholdPrice = $thresholdPrice;
    }

    public function isFree(float $price): bool
    {
        return $price >= $this->thresholdPrice;
    }
}