<?php
declare(strict_types=1);

namespace app\Service\ShopDeliveryFee;

final class DeliveryFeeGoodsItem
{
    private int    $goodsID;
    private string $goodsAttr;
    private int    $categoryID;
    private int    $num;
    private float  $totalPrice;
    /**
     * @var bool 是否采购订单
     */
    private bool $isPurchaseGoods;
    /**
     * @var float 采购运费
     */
    private float  $purchaseFreight;


    public function __construct(int $goodsID, string $goodsAttr, int $categoryID, int $num, float $totalPrice, bool $isPurchaseGoods, float $purchaseFreight)
    {
        $this->goodsID    = $goodsID;
        $this->goodsAttr  = $goodsAttr;
        $this->categoryID = $categoryID;
        $this->num        = $num;
        $this->totalPrice = $totalPrice;
        $this->isPurchaseGoods = $isPurchaseGoods;
        $this->purchaseFreight = $purchaseFreight;
    }

    public function goodsID(): int
    {
        return $this->goodsID;
    }

    public function goodsAttr(): string
    {
        return $this->goodsAttr;
    }

    public function categoryID(): int
    {
        return $this->categoryID;
    }

    public function num(): int
    {
        return $this->num;
    }

    public function totalPrice(): float
    {
        return $this->totalPrice;
    }

    public function isPurchaseGoods(): bool
    {
        return $this->isPurchaseGoods;
    }

    public function purchaseFreight(): float
    {
        return $this->purchaseFreight;
    }
}