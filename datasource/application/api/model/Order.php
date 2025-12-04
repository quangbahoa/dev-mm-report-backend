<?php

namespace app\api\model;

use app\common\Lookup;
use app\internal\model\traits\fetcher\IDFetcher;
use app\internal\model\traits\ModelName;
use app\internal\model\traits\NewModelQuery;
use think\Db;
use think\db\Query;
use think\model\relation\BelongsTo;
use think\model\relation\HasOne;

/**
 * @property-read OrderZong|null $order_zong 关联订单总
 * @property-read OrderGoods $order_goods 关联订单商品
 * @property-read MemberCoupon|null $member_coupon 关联用户优惠券
 * @property-read Shops|null $shop 关联店铺
 * @property-read OrderWuliu|null $order_wuliu 关联订单物流
 * @property-read Comment|null $comment 关联评论
 * @property-read ThApply|null $th_apply 关联退货申请
 *
 * @method Query|static whereByHasOrderZong() 存在关联订单总 查询范围
 * @see static::scopeWhereByHasOrderZong()
 *
 * @method Query|static whereByHasOrderGoods() 存在关联订单商品 查询范围
 * @see static::scopeWhereByHasOrderGoods()
 *
 * @method Query|static whereByKeywordsMatch(array $keywords) 关键字 查询查询范围
 * @see static::scopeWhereByKeywordsMatch()
 *
 * @method Query|static whereByHasShop() 关键字 查询查询范围
 * @see static::scopeWhereByHasShop()
 *
 * @method Query|static whereByWaitPay() 待支付 查询查询范围
 * @see static::scopeWhereByWaitPay()
 *
 * @method Query|static whereByAfterSales() 售后 查询查询范围
 * @see static::scopeWhereByAfterSales()
 *
 * @method Query|static whereByWaitShipping() 待发货 查询查询范围
 * @see static::scopeWhereByWaitShipping()
 *
 * @method Query|static whereByWaitReceived() 待收货 查询查询范围
 * @see static::scopeWhereByWaitReceived()
 *
 * @method Query|static whereByCanceled() 已取消 查询范围
 * @see static::scopeWhereByCanceled()
 *
 * @method Query|static whereByCompleted() 已完成 查询查询范围
 * @see static::scopeWhereByCompleted()
 */
class Order extends \app\internal\model\Order
{
    use IDFetcher;

    const RELATION_ORDER_GOODS   = 'order_goods';
    const RELATION_ORDER_ZONG    = 'order_zong';
    const RELATION_MEMBER_COUPON = 'member_coupon';
    const RELATION_SHOP          = 'shop';
    const RELATION_ORDER_WULIU   = 'order_wuliu';
    const RELATION_COMMENT       = 'comment';
    const RELATION_TH_APPLY      = 'thApply';

    const COUPON_STR_FORMAT = "满%d减%d";

    // 新增自动完成列表
    protected $insert = [
        'ordernumber',
        'state' => self::STATE_UNPAID,
        // 'purchase_freight' => 0,
        // 'coupon_id'        => 0,
        // 'coupon_price'     => 0,
        // 'coupon_str'       => '',
        // 'invite_code'      => '',
    ];

    // 隐藏属性
    protected $hidden = [self::RELATION_ORDER_GOODS];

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

        $query->where('is_show', self::IS_SHOW_DISPLAY);
    }

    /**
     * 关联订单商品
     *
     * @return HasOne
     */
    public function orderGoods(): HasOne
    {
        return $this->hasOne(OrderGoods::class, 'order_id', 'id');
    }

    /**
     * 关联店铺
     * @return HasOne
     */
    public function shop(): HasOne
    {
        return $this->hasOne(Shops::class, 'id', 'shop_id');
    }

    /**
     * 关联订单总
     * @return BelongsTo
     */
    public function orderZong(): BelongsTo
    {
        return $this->belongsTo(OrderZong::class, 'zong_id', 'id');
    }

    /**
     * 关联 用户优惠券
     *
     * @return HasOne
     */
    public function memberCoupon(): HasOne
    {
        return $this->hasOne(MemberCoupon::class, 'id', 'coupon_id');
    }

    /**
     * 关联订单物流
     * @return HasOne
     */
    public function orderWuliu(): HasOne
    {
        return $this->hasOne(OrderWuliu::class, 'order_id', 'id');
    }

    /**
     * 关联评论
     * @return HasOne
     */
    public function comment(): HasOne
    {
        return $this->hasOne(Comment::class, 'order_id', 'id');
    }

    /**
     * 关联退货申请
     *
     * @return HasOne
     */
    public function thApply(): HasOne
    {
        return $this->hasOne(ThApply::class, 'order_id', 'id');
    }

    /**
     * 根据订单号获取订单
     * @param $order_num
     * @return self|null
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public static function fetchByOrderNumber(string $orderNumber): ?self
    {
        return (new Order)->where('ordernumber', $orderNumber)->find();
    }

    /**
     * 获取 订单商品
     *
     * @return OrderGoods|null
     */
    public function getOrderGoods(): ?OrderGoods
    {
        return $this->getAttr(self::RELATION_ORDER_GOODS);
    }

    /**
     * 存在关联订单商品 查询范围
     * @param Query $query
     * @return void
     */
    public function scopeWhereByHasOrderGoods(Query $query): void
    {
        $alias = self::modelName();
        $query->alias($alias)->whereExists((new OrderGoods())->fetchSql()->whereExp('order_id', "= `{$alias}`.`id`")->column('1'));
    }

    /**
     * 存在关联订单总 查询范围
     * @param Query $query
     * @return void
     */
    public function scopeWhereByHasOrderZong(Query $query): void
    {
        $alias = self::modelName();
        $query->alias($alias)->whereExists((new OrderZong())->fetchSql()->whereExp('id', "= `{$alias}`.`zong_id`")->column('1'));
    }

    /**
     * 根据 zongID 获取订单列表
     *
     * @param int $zongID
     * @return array
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public static function fetchListByZongID(int $zongID): array
    {
        return (new Order)->where('zong_id', $zongID)
            ->select();
    }

    /**
     * 根据 zongIDs 获取订单列表
     * @param int ...$zongIDs
     * @return array
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public static function FetchListByZongIDs(int ...$zongIDs): array
    {
        return (new Order)->whereIn('zong_id', $zongIDs)
            ->select();
    }

    /**
     * 关键字 查询查询范围
     *
     * @param Query $query
     * @param array $keywords
     * @return void
     */
    public function scopeWhereByKeywordsMatch(Query $query, array $keywords): void
    {
        if (count($keywords) === 0) {
            return;
        }

        $alias = self::modelName();
        $query->alias($alias)->where(function (Query $query) use ($alias, $keywords) {
            // 订单号全匹配
            $query->where('ordernumber', $keywords[0]);

            // 总订单号全匹配
            $query->whereOr(function (Query $query) use ($alias, $keywords) {
                $query->whereExists(
                    (new OrderZong())
                        ->fetchSql()
                        ->where('order_number', $keywords[0])
                        ->whereExp('id', "= `{$alias}`.`zong_id`")
                        ->column('1')
                );
            });

            // 商品名称
            $query->whereOr(function (Query $query) use ($alias, $keywords) {
                $query->whereExists(
                    (new OrderGoods())
                        ->fetchSql()
                        ->byGoodsNameMatch($keywords)
                        ->whereExp('order_id', "= `{$alias}`.`id`")
                        ->column('1')
                );
            });

            // 店铺名称模糊查询
            $query->whereOr(function (Query $query) use ($alias, $keywords) {
                $orderGoodsAlias = OrderGoods::modelName();
                $query->whereExists(
                    (new OrderGoods())
                        ->alias($orderGoodsAlias)
                        ->fetchSql()
                        ->where(function (Query $query) use ($orderGoodsAlias, $keywords) {
                            $query->whereExists(
                                (new Shops())
                                    ->fetchSql()
                                    ->whereByShopNameMatch($keywords)
                                    ->whereExp('id', "= `{$orderGoodsAlias}`.`shop_id`")
                                    ->column('1')
                            );
                        })
                        ->whereExp('order_id', "= `{$alias}`.`id`")
                        ->column('1')
                );
            });
        });
    }

    /**
     * 存在关联店铺 查询范围
     * @param Query $query
     * @return void
     */
    public function scopeWhereByHasShop(Query $query): void
    {
        $alias = self::modelName();
        $query->alias($alias)->whereExists((new Shops())->fetchSql()->whereExp('id', "= `{$alias}`.`shop_id`")->column('1'));
    }

    /**
     * 待付款 查询范围
     *
     * @param Query $query
     * @return void
     */
    public function scopeWhereByWaitPay(Query $query): void
    {
        $query->where(function (Query $query) {
            $query->where('state', self::STATE_UNPAID);
            $query->where('time_out', '>', time());
            $query->where('fh_status', self::FH_STATUS_UNSHIPPED);
            $query->where('order_status', self::ORDER_STATUS_NOT_RECEIVED);
        });
    }

    /**
     * 售后 查询范围
     * @param Query $query
     * @return void
     */
    public function scopeWhereByAfterSales(Query $query): void
    {
        $query->where('shouhou', self::SHOU_HOU_TRUE);
    }

    /**
     * 待发货 查询范围
     * @param Query $query
     * @return void
     */
    public function scopeWhereByWaitShipping(Query $query): void
    {
        $query->where(function (Query $query) {
            $query->where('state', self::STATE_PAID);
            $query->where('fh_status', self::FH_STATUS_UNSHIPPED);
            $query->where('order_status', self::ORDER_STATUS_NOT_RECEIVED);
        });
    }

    /**
     * 待收货 查询范围
     * @param Query $query
     * @return void
     */
    public function scopeWhereByWaitReceived(Query $query): void
    {
        $query->where(function (Query $query) {
            $query->where('state', self::STATE_PAID);
            $query->where('fh_status', self::FH_STATUS_SHIPPED);
            $query->where('order_status', self::ORDER_STATUS_NOT_RECEIVED);
        });
    }

    /**
     * 已取消 查询范围
     * @param Query $query
     * @return void
     */
    public function scopeWhereByCanceled(Query $query): void
    {
        $query->where('order_status', self::ORDER_STATUS_CANCELED);
    }

    /**
     * 已完成 查询范围
     * @param Query $query
     * @return void
     */
    public function scopeWhereByCompleted(Query $query): void
    {
        $query->where(function (Query $query) {
            $query->where('state', self::STATE_PAID);
            $query->where('fh_status', self::FH_STATUS_SHIPPED);
            $query->where('order_status', self::ORDER_STATUS_RECEIVED);
        });
    }

    /**
     * 订单号 设置器
     *
     * @return string
     * @throws \Exception
     */
    protected function setOrdernumberAttr(): string
    {
        return self::generateOrderNumber();
    }

    /**
     * 设置订单总价
     *
     * @param float $totalPrice
     * @return void
     */
    public function setTotalPrice(float $totalPrice): void
    {
        $this->setAttr('total_price', $totalPrice);
    }

    /**
     * 设置 支付超时时间
     *
     * @param int $time
     * @return void
     */
    public function setPayTimeout(int $time): void
    {
        $this->setAttr('time_out', $time);
    }

    public function setZongID(int $zongID): void
    {
        $this->setAttr('zong_id', $zongID);
    }

    /**
     * 设置收货地址
     *
     * @param string $contacts
     * @param string $telephone
     * @param string $country
     * @param string $province
     * @param string $city
     * @param string $area
     * @param string $address
     * @return void
     */
    public function setShippingAddress(string $contacts, string $telephone, string $country, string $province, string $city, string $area, string $detailedAddress)
    {
        $this->setAttr('contacts', $contacts);
        $this->setAttr('telephone', $telephone);
        $this->setAttr('country', $country);
        $this->setAttr('province', $province);
        $this->setAttr('city', $city);
        $this->setAttr('area', $area);
        $this->setAttr('address', $detailedAddress);
    }

    /**
     * 设置商品总价
     *
     * @param float $totalPrice
     * @return void
     */
    public function setGoodsTotalPrice(float $totalPrice): void
    {
        $this->setAttr('goods_price', $totalPrice);
    }

    /**
     * 设置税费
     *
     * @param float $fee
     * @return void
     */
    public function setTaxFee(float $fee): void
    {
        $this->setAttr('tax_price', $fee);
    }

    /**
     * 设置运费
     *
     * @param float $shippingFee
     * @return void
     */
    public function setShippingFee(float $shippingFee): void
    {
        $this->setAttr('freight', $shippingFee);
    }

    /**
     * 设置 优惠金额
     *
     * @param float $amount
     * @return void
     */
    public function setDiscountAmount(float $amount): void
    {
        $this->setAttr('youhui_price', $amount);
    }

    /**
     * 设置 订单商品
     *
     * @param OrderGoods $orderGoods
     * @return void
     */
    public function setOrderGoods(OrderGoods $orderGoods)
    {
        $this->setAttr(self::RELATION_ORDER_GOODS, $orderGoods);
    }

    /**
     * 设置 采购运费
     *
     * @param float $purchaseShippingFee
     * @return void
     */
    public function setPurchaseShippingFee(float $purchaseShippingFee)
    {
        $this->setAttr('purchase_freight', $purchaseShippingFee);
    }

    /**
     * 设置 优惠券
     * @param int $id
     * @param float $discountAmount
     * @param float $desc
     * @return void
     */
    public function setCoupon(int $couponID, float $discountAmount, float $minSpend): void
    {
        $this->setAttr('coupon_id', $couponID);
        $this->setAttr('coupon_price', $discountAmount);
        $this->setAttr('coupon_str', sprintf(self::COUPON_STR_FORMAT, $minSpend, $discountAmount));
    }

    /**
     * 设置 供应商ID
     *
     * @param int $supplierID
     * @return void
     */
    public function setGoodsSupplierID(int $supplierID)
    {
        $this->setAttr('supplier_id', $supplierID);
    }

    /**
     * 设置邀请码
     * @param string $inviteCode
     * @return void
     */
    public function setInviteCode(string $inviteCode)
    {
        $this->setAttr('invite_code', $inviteCode);
    }

    /**
     * 设置支付状态
     * @param int $payWay
     * @return void
     * @throws \Exception
     */
    public function paid(int $payWay)
    {
        if (!$this->isUnPaid()) {
            throw new \Exception('order has paid');
        }
        $this->setAttr('state', self::STATE_PAID);
        $this->setAttr('zf_type', $payWay);
        $this->setAttr('pay_time', time());
    }

    /**
     * 设置发货超时时间
     *
     * @param int $timeoutSeconds
     * @return void
     */
    public function setSendTimeout(int $timeoutSeconds)
    {
        $this->setAttr('send_out', $timeoutSeconds);
    }

    /**
     * 设置订单完成时间
     * @param int $finishTime
     * @return void
     */
    public function setFinishTime(int $finishTime): void
    {
        $this->setAttr('finish_time', $finishTime);
    }

    // 旧
    public function getOrderList($userid_arr, $status, $offset, $pageSize)
    {
        $where = array('a.is_show' => Lookup::isShow, 'a.user_id' => array('in', $userid_arr));
        $sort  = array('a.addtime' => 'desc', 'a.id' => 'desc');
        switch ($status) {
            //全部
            case Lookup::allStatus:

                break;
            //待付款
            case Lookup::waitPayStatus:
                $where['a.state']        = Lookup::zeroStatus;
                $where['a.fh_status']    = Lookup::zeroStatus;
                $where['a.order_status'] = Lookup::zeroStatus;
                break;
            //已付款
            case Lookup::payStatus:
                $where['a.state']        = Lookup::oneStatus;
                $where['a.order_status'] = Lookup::zeroStatus;
                break;
            //已完成
            case Lookup::finishStatus:
                $where['a.state']        = Lookup::oneStatus;
                $where['a.fh_status']    = Lookup::oneStatus;
                $where['a.order_status'] = Lookup::oneStatus;
                break;
        }
        return Db::name('order')->alias('a')
            ->field('a.id,a.user_id,c.user_name,c.phone,a.ordernumber,a.total_price,a.state,a.fh_status,a.order_status,a.shop_id,a.zdsh_time,a.time_out,a.addtime,pay_time,coll_time')
            ->join('sp_shops b', 'a.shop_id = b.id', 'INNER')
            ->join('sp_member c', 'a.user_id = c.id', 'INNER')
            ->where($where)
            ->order($sort)
            ->limit($offset, $pageSize)
            ->select();

    }

    //获得分销商邀请的人消费总金额
    public function getDistributionOrderTotalAmount($userid_arr)
    {
        $where = array(
            'a.is_show'      => Lookup::isShow,
            'a.state'        => Lookup::oneStatus,
            'a.fh_status'    => Lookup::oneStatus,
            'a.order_status' => Lookup::oneStatus,
            'a.user_id'      => array('in', $userid_arr)
        );

        return Order::alias('a')
            ->join('sp_shops b', 'a.shop_id = b.id', 'INNER')
            ->join('sp_member c', 'a.user_id = c.id', 'INNER')
            ->where($where)
            ->sum('total_price');
    }

    //是否购买指定的商品
    public function getOrderByGoodsId($goods_id, $userId)
    {
        $where = array(
            'a.is_show'      => Lookup::isShow,
            'a.state'        => Lookup::oneStatus,
            'a.fh_status'    => Lookup::oneStatus,
            'a.order_status' => Lookup::oneStatus,
            'a.user_id'      => $userId,
            'b.goods_id'     => $goods_id
        );
        return Order::alias('a')
            ->join('sp_order_goods b', 'a.id = b.order_id', 'INNER')
            ->where($where)
            ->find();
    }
}
