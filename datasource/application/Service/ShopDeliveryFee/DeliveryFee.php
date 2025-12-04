<?php
declare(strict_types=1);

namespace app\Service\ShopDeliveryFee;

final class DeliveryFee
{
    private int $shopID;
    /**
     * @var DeliveryFeeItem[]
     */
    private array $items;

    private ?float $totalDeliveryFee;
    /**
     * @var array<int, DeliveryFeeItem>
     */
    private array $itemGoodsItemMap;

    /**
     * @param int $shopID
     * @param DeliveryFeeItem[] $items
     */
    public function __construct(int $shopID, array $items)
    {
        $this->shopID = $shopID;
        $this->items  = $items;
    }

    public function shopID(): int
    {
        return $this->shopID;
    }

    /**
     * 总运费
     * @return float
     */
    public function totalDeliveryFee(): float
    {
        if (!isset($this->totalDeliveryFee)) {
            $this->totalDeliveryFee = array_sum(array_map(fn($item) => $item->deliveryFee(), $this->items));
        }

        return $this->totalDeliveryFee;
    }

    /**
     * 运费明细
     * @return DeliveryFeeItem[]
     */
    public function items(): array
    {
        return $this->items;
    }

    /**
     * 商品运费
     * @param int $goodsID
     * @param string $goodsAttr
     * @return float
     */
    public function goodsDeliveryFee(int $goodsID, string $goodsAttr): float
    {
        if (!isset($this->itemGoodsItemMap)) {
            $this->itemGoodsItemMap = array_combine(
                array_map(fn($item) => json_encode([$item->goodsID(), $item->goodsAttr()]), $this->items),
                $this->items
            );
        }
        $key = json_encode([$goodsID, $goodsAttr]);


        if (!isset($this->itemGoodsItemMap[$key])) {
            return 0;
        }

        return $this->itemGoodsItemMap[$key]->deliveryFee();
    }
}