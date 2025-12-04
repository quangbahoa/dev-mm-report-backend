<?php
declare(strict_types=1);

namespace app\Service\ShopDeliveryFee;

final class DeliveryFeeItem
{
    private int    $goodsID;
    private string $goodsAttr;
    private float  $deliveryFee;

    public function __construct(int $goodsID, string $goodsAttr, float $deliveryFee)
    {
        $this->goodsID     = $goodsID;
        $this->goodsAttr   = $goodsAttr;
        $this->deliveryFee = $deliveryFee;
    }

    public function goodsID(): int
    {
        return $this->goodsID;
    }

    public function goodsAttr(): string
    {
        return $this->goodsAttr;
    }

    public function deliveryFee(): float
    {
        return $this->deliveryFee;
    }
}