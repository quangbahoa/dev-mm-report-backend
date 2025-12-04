<?php
declare(strict_types=1);

namespace app\shop\model;

use app\internal\model\GoodsSpecAttr;

final class OrderPurchaseDetails
{
    private int            $goodsID;
    private ?GoodsSpecAttr $goodsSpecAttr;
    private float          $goodsUnitPrice;
    private int            $goodsNum;
    private float          $totalTaxPrice;
    private float          $totalPurchaseFreight;

    public function __construct(
        int            $goodsID,
        ?GoodsSpecAttr $goodsSpecAttr,
        float          $goodsUnitPrice,
        int            $goodsNum,
        float          $totalTaxPrice,
        float          $totalPurchaseFreight
    )
    {
        $this->goodsID              = $goodsID;
        $this->goodsSpecAttr        = $goodsSpecAttr;
        $this->goodsUnitPrice       = $goodsUnitPrice;
        $this->goodsNum             = $goodsNum;
        $this->totalTaxPrice        = $totalTaxPrice;
        $this->totalPurchaseFreight = $totalPurchaseFreight;
    }

    public function goodsID(): int
    {
        return $this->goodsID;
    }

    public function goodsSpecAttr(): ?GoodsSpecAttr
    {
        return $this->goodsSpecAttr;
    }

    public function goodsUnitPrice(): float
    {
        return $this->goodsUnitPrice;
    }

    public function goodsNum(): int
    {
        return $this->goodsNum;
    }

    public function totalTaxPrice(): float
    {
        return $this->totalTaxPrice;
    }

    public function totalPurchaseFreight(): float
    {
        return $this->totalPurchaseFreight;
    }
}