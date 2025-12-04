<?php
declare(strict_types=1);

namespace app\shop\model;

use app\internal\model\Exceptions\OrderInvalidStateException;
use app\internal\model\Exceptions\OrderShopShippedException;
use app\internal\model\Exceptions\OrderUnPaidException;
use app\internal\model\OrderGoods;
use app\internal\model\traits\fetcher\IDFetcher;
use app\shop\model\Exceptions\OrderNotPurchaseOrderException;
use think\db\Query;
use think\model\relation\HasOne;

/**
 * @property-read OrderGoods $order_goods
 */
class Order extends \app\internal\model\Order
{
    use IDFetcher;

    const RELATION_ORDER_GOODS = 'order_goods';

    /**
     * 定义全局的查询范围
     *
     * @param Query $query
     * @return void
     */
    protected static function base(Query $query): void
    {
        $alias = self::modelName();
        $query->alias($alias)->whereExists(
            (new OrderGoods())->fetchSql()->whereExp('order_id', "= `{$alias}`.`id`")->column('1')
        );
    }

    /**
     * 关联订单商品
     *
     * @return HasOne
     */
    public function orderGoods(): HasOne
    {
        return $this->hasOne(OrderGoods::class);
    }

    /**
     * 验证订单状态是否为采购订单待发货
     * @return void
     * @throws OrderInvalidStateException
     * @throws OrderNotPurchaseOrderException
     * @throws OrderShopShippedException
     * @throws OrderUnPaidException
     */
    public function validateOrderStatusForPurchase(): void
    {
        if ($this->isPurchaseOrder() && $this->isWaitShopShipping()) {
            return;
        }

        // 确保订单是采购单
        if (!$this->isPurchaseOrder()) {
            throw new OrderNotPurchaseOrderException($this->getAttr('id'));
        }

        // 确保订单未支付
        if (!$this->isUnPaid()) {
            throw new OrderUnPaidException($this->getAttr('id'));
        }

        if ($this->isShopShipped()) {
            throw new OrderShopShippedException($this->getAttr('id'));
        }

        throw new OrderInvalidStateException();
    }

    /**
     * 获取采购订单详情
     * @return OrderPurchaseDetails
     * @throws \Exception
     */
    public function purchaseDetails(): OrderPurchaseDetails
    {
        if (!$this->isPurchaseOrder()) {
            throw new OrderNotPurchaseOrderException($this->getAttr('id'));
        }

        /** @var OrderGoods $orderGoods */
        $orderGoods = $this->getAttr(self::RELATION_ORDER_GOODS);

        return new OrderPurchaseDetails(
            $orderGoods->id,
            $orderGoods->getGoodsSpecAttr(),
            $orderGoods->price,
            $orderGoods->goods_num,
            $this->getAttr('tax_price'),
            $this->getAttr('purchase_freight')
        );
    }
}
