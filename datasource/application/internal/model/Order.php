<?php
declare(strict_types=1);

namespace app\internal\model;

use app\internal\model\Exceptions\OrderCanceledException;
use app\internal\model\Exceptions\OrderDeletedException;
use app\internal\model\Exceptions\OrderInvalidStateException;
use app\internal\model\Exceptions\OrderPaidException;
use app\internal\model\Exceptions\OrderTimeoutException;
use app\internal\model\traits\ModelName;
use app\internal\model\traits\NewModelQuery;
use app\internal\model\traits\scopes\OrderScope;
use think\Model;

/**
 * 订单 基础模型
 *
 * @property-read int $id
 * @property-read int $zong_id 总订单id
 * @property-read string $ordernumber 订单号
 * @property-read int $user_id 用户id
 * @property-read int $shop_id 商铺id
 * @property-read string $contacts 收货人
 * @property-read string $telephone 手机号
 * @property-read string $country 国家
 * @property-read string $province 省份
 * @property-read string $city 城市
 * @property-read string $area 区县
 * @property-read string $address 详细地址
 * @property-read float $total_price 总价
 * @property-read float $goods_price 商品总价
 * @property-read float $tax_price 税费
 * @property-read float $freight 运费
 * @property-read float $youhui_price 优惠金额
 * @property-read int $coupon_id 优惠券id
 * @property-read float $coupon_price 优惠券抵扣
 * @property-read string $coupon_str 使用优惠券详细
 * @property-read int $supplier_id 供货商id(0:平台商品)
 * @property-read float $purchase_freight 采购运费
 * @property-read int $invite_code 邀请码
 * @property-read int $addtime 添加时间
 * @property-read int $time_out 订单过期时间
 * @property-read int $state 支付状态 0：未支付 1：已支付
 * @property-read int $zf_type 支付类型 1:余额支付 3:COD
 * @property-read int $pay_time 付款时间
 * @property-read int $fh_status 发货状态 0：未发货，1：已发货
 * @property-read int $send_out 最晚发货时间
 * @property-read int $is_send_out 是否超时发货
 * @property-read int $fh_time 发货时间
 * @property-read int $zdsh_time 自动收货时间
 * @property-read int $supplier_send 平台发货时间(仅采购订单有发货时间)
 * @property-read int $order_status 订单状态 0:未确认收货，1：已确认收货  2：已关闭 3：已取消
 * @property-read int $coll_time 收货时间
 * @property-read int $can_time 收货时间
 * @property-read int $finish_time 订单完成结算时间
 * @property-read int $shouhou 是否存在售后中 0:否 1:是
 * @property-read int $ping 评价状态 0:待评价 1:已评价
 * @property-read int $is_show 是否显示 0:否 1:是
 * @property-read int $del_time 删除时间
 */
class Order extends Model
{
    use OrderScope, NewModelQuery, ModelName;

    const ORDER_NUMBER_PREFIX = 'D';

    // 进货平台 店铺 ID
    const SUPPLIER_SHOP_ID = 0;

    const STATE_UNPAID = 0;
    const STATE_PAID   = 1;

    const SHOU_HOU_FALSE = 0;
    const SHOU_HOU_TRUE  = 1;

    const FH_STATUS_UNSHIPPED = 0;
    const FH_STATUS_SHIPPED   = 1;

    const ORDER_STATUS_NOT_RECEIVED = 0;
    const ORDER_STATUS_RECEIVED     = 1;
    const ORDER_STATUS_CLOSED       = 2;
    const ORDER_STATUS_CANCELED     = 3;

    const ZF_TYPE_BALANCE = 1;
    const ZF_TYPE_COD     = 3;

    const PING_PENDING   = 0; // 未评价
    const PING_COMPLETED = 1; // 已评价

    const IS_SHOW_DELETE  = 0;
    const IS_SHOW_DISPLAY = 1;

// `is_fine` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '0:未超时发货;1:超时发货;',
// `fine` decimal(10,2) unsigned NOT NULL DEFAULT '0.00' COMMENT '超时发货罚款金额',
// `beizhu` varchar(150) NOT NULL DEFAULT '' COMMENT '备注',
// `is_settle` tinyint(4) NOT NULL DEFAULT '0' COMMENT '是否结算',
// `is_distribute` tinyint(4) NOT NULL DEFAULT '0' COMMENT '是否结算佣金',
// `is_commission` tinyint(4) NOT NULL DEFAULT '0' COMMENT '是否结算商家佣金',
// `invite_profit_amount` decimal(12,2) NOT NULL DEFAULT '0.00' COMMENT '分享佣金',
// `settle_amount` decimal(16,2) DEFAULT '0.00' COMMENT '结算金额',

    // 只读字段
    protected $readonly = ['id', 'zong_id', 'ordernumber', 'shop_id', 'user_id'];

    // 是否需要自动写入时间戳 如果设置为字符串 则表示时间字段的类型
    protected $autoWriteTimestamp = true;
    // 创建时间字段
    protected $createTime = 'addtime';
    // 更新时间字段
    protected $updateTime = false;

    // 字段类型或者格式转换
    protected $type = [
        'id'               => 'integer', // ID
        'zong_id'          => 'integer', // 总订单id
        'ordernumber'      => 'string',  // 订单号
        'user_id'          => 'integer', // 用户id
        'shop_id'          => 'integer', // 商铺id
        'contacts'         => 'string',  // 收货人
        'telephone'        => 'string',  // 手机号
        'country'          => 'string',  // 国家
        'province'         => 'string',  // 省份
        'city'             => 'string',  // 城市
        'area'             => 'string',  // 区县
        'address'          => 'string',  // 详细地址
        'total_price'      => 'float',   // 总价
        'goods_price'      => 'float',   // 商品总价
        'tax_price'        => 'float',   // 税费
        'freight'          => 'float',   // 运费
        'youhui_price'     => 'float',   // 优惠总金额
        'coupon_id'        => 'integer', // 优惠券id
        'coupon_price'     => 'float',   // 优惠券抵扣
        'coupon_str'       => 'string',  // 使用优惠券详细
        'supplier_id'      => 'integer', // 供货商id(0:平台商品)
        'purchase_freight' => 'float',   // 采购运费
        'invite_code'      => 'string',  // 邀请码
        'addtime'          => 'integer', // 添加时间
        'time_out'         => 'integer', // 过期时间
        'state'            => 'integer', // 支付状态 0：未支付 1：已支付
        'zf_type'          => 'integer', // 支付类型：1:余额支付
        'pay_time'         => 'integer', // 支付时间
        'fh_status'        => 'integer', // 0：未发货，1：已发货
        'send_out'         => 'integer', // 最晚发货时间
        'is_send_out'      => 'integer', // 是否超时发货
        'fh_time'          => 'integer', // 发货时间
        'zdsh_time'        => 'integer', // 自动收货时间
        'supplier_send'    => 'integer', // 平台发货时间(仅采购订单有发货时间)
        'order_status'     => 'integer', // 订单状态 0:未确认收货，1：已确认收货  2：已关闭 3：已取消
        'coll_time'        => 'integer', // 收货时间
        'can_time'         => 'integer', // 取消时间
        'finish_time'      => 'integer', // 订单完成结算时间
        'shouhou'          => 'integer', // 1:存在订单商品在售后中  0：正常
        'ping'             => 'integer', // 0:待评价 1:已评价
        'is_show'          => 'integer', // 1:显示 0:删除
        'del_time'         => 'integer', // 删除时间
    ];

    /**
     * 生成订单号
     *
     * @return void
     * @throws \Exception
     */
    public static function generateOrderNumber(): string
    {
        $tryTimes = 3;

        for ($i = 0; $i < $tryTimes; $i++) {
            $number = generateOrderNumber(static::ORDER_NUMBER_PREFIX);

            $exists = self::where('ordernumber', $number)->value(1);
            if (!$exists) {
                return $number;
            }
        }

        throw new \Exception('order number creation failed');
    }

    /**
     * 订单总价 设置器
     *
     * @param float $value
     * @return void
     */
    protected function setTotalPriceAttr(float $value): float
    {
        if ($value < 0) {
            throw new \InvalidArgumentException('total price must be greater than or equal to 0');
        }

        return $value;
    }

    /**
     * 商品总价 设置器
     *
     * @param float $value
     * @return float
     */
    protected function setGoodsPriceAttr(float $value): float
    {
        if ($value < 0) {
            throw new \InvalidArgumentException('goods price must be greater than or equal to 0');
        }

        return $value;
    }

    /**
     * 税费 设置器
     *
     * @param float $value
     * @return float
     */
    protected function setTaxPriceAttr(float $value): float
    {
        if ($value < 0) {
            throw new \InvalidArgumentException('tax price must be greater than or equal to 0');
        }

        return $value;
    }

    /**
     * 运费 设置器
     * @param float $value
     * @return float
     */
    protected function setFreightAttr(float $value): float
    {
        if ($value < 0) {
            throw new \InvalidArgumentException('freight must be greater than or equal to 0');
        }

        return $value;
    }

    /**
     * 优惠金额 设置器
     *
     * @param float $value
     * @return float
     */
    protected function setYouhuiPriceAttr(float $value): float
    {
        if ($value < 0) {
            throw new \InvalidArgumentException('youhui price must be greater than or equal to 0');
        }

        return $value;
    }

    /**
     * 采购运费 设置器
     *
     * @param float $value
     * @return float
     */
    protected function setPurchaseFreightAttr(float $value): float
    {
        if ($value < 0) {
            throw new \InvalidArgumentException('purchase freight must be greater than or equal to 0');
        }

        return $value;
    }

    /**
     * 是否采购订单
     *
     * @return bool
     */
    protected function isPurchaseOrder(): bool
    {
        return $this->getAttr('supplier_id') === self::SUPPLIER_SHOP_ID;
    }

    /**
     * 是否使用优惠券
     *
     * @return bool
     */
    public function isUsedCoupon(): bool
    {
        return (int)$this->getAttr('coupon_id') > 0;
    }

    /**
     * 支付
     *
     * @param int $payWay
     * @return void
     * @throws OrderCanceledException
     * @throws OrderDeletedException
     * @throws OrderInvalidStateException
     * @throws OrderPaidException
     * @throws OrderTimeoutException
     */
    public function pay(int $payWay): void
    {
        // 已经支付
        if ($this->isPaid()) {
            throw new OrderPaidException($this->getAttr('id'));
        }

        // 已经删除
        if ($this->isDeleted()) {
            throw new OrderDeletedException($this->getAttr('id'));
        }

        // 已经取消
        if ($this->isCanceled()) {
            throw new OrderCanceledException($this->getAttr('id'));
        }

        // 只有未支付的订单可以支付
        if (!$this->isUnPaid()) {
            throw new OrderInvalidStateException("order invalid: order [{$this->id}] must be unpaid");
        }

        // 超时
        if ($this->isTimeOut()) {
            throw new OrderTimeoutException($this->getAttr('id'));
        }

        $this->setAttr('state', self::STATE_PAID);
        $this->setAttr('zf_type', $payWay);
        $this->setAttr('pay_time', time());
    }

    /**
     * 判断是否未支付
     *
     * @return bool
     */
    public function isUnPaid(): bool
    {
        return $this->getAttr('state') === self::STATE_UNPAID;
    }

    /**
     * 是否已支付
     * @return bool
     */
    public function isPaid(): bool
    {
        return $this->getAttr('state') === self::STATE_PAID;
    }

    /**
     * 取消
     *
     * @return void
     * @throws OrderDeletedException
     * @throws OrderInvalidStateException
     */
    public function cancel()
    {
        // 已经取消
        if ($this->isCanceled()) {
            throw new OrderCanceledException($this->getAttr('id'));
        }

        if ($this->isDeleted()) {
            throw new OrderDeletedException($this->getAttr('id'));
        }

        // 只有未支付的订单可以取消
        if (!$this->isUnPaid()) {
            throw new OrderInvalidStateException("order invalid: order [{$this->id}] must be unpaid");
        }

        $this->setAttr('order_status', self::ORDER_STATUS_CANCELED);
        $this->setAttr('can_time', time());
    }

    /**
     * 删除
     * @throws OrderInvalidStateException
     * @throws OrderDeletedException
     */
    public function del(): void
    {
        if ($this->isDeleted()) {
            throw new OrderDeletedException($this->getAttr('id'));
        }

        if (!$this->isCanceled()) {
            throw new OrderInvalidStateException("order invalid: order [{$this->id}] must be canceled");
        }

        $this->setAttr('is_show', self::IS_SHOW_DELETE);
        $this->setAttr('del_time', time());
    }

    /**
     * 收货
     * @return void
     * @throws OrderDeletedException
     * @throws OrderInvalidStateException
     */
    public function receive(): void
    {
        if ($this->isDeleted()) {
            throw new OrderDeletedException($this->getAttr('id'));
        }

        if (!$this->isWaitReceived() || $this->isWaitSupplierShipping()) {
            throw new OrderInvalidStateException("order invalid: order [{$this->id}] must be wait received");
        }
        $this->setAttr('order_status', self::ORDER_STATUS_RECEIVED);
        $this->setAttr('coll_time', time());
    }

    /**
     * 是否已删除
     *
     * @return bool
     */
    protected function isDeleted(): bool
    {
        return $this->getAttr('is_show') === self::IS_SHOW_DELETE;
    }

    /**
     * 是否超时
     * @return bool
     */
    protected function isTimeOut(): bool
    {
        return $this->isUnPaid() && time() > $this->getAttr('time_out');
    }

    /**
     * 是否待付款
     * @return bool
     */
    public function isWaitPay(): bool
    {
        return (int)$this->getAttr('state') === self::STATE_UNPAID
            && (int)$this->getAttr('time_out') > time()
            && (int)$this->getAttr('fh_status') === self::FH_STATUS_UNSHIPPED
            && (int)$this->getAttr('order_status') === self::ORDER_STATUS_NOT_RECEIVED;
    }

    /**
     * 是否待商家发货
     * @return bool
     */
    public function isWaitShopShipping(): bool
    {
        return (int)$this->getAttr('state') === self::STATE_PAID
            && (int)$this->getAttr('fh_status') === self::FH_STATUS_UNSHIPPED
            && (int)$this->getAttr('order_status') === self::ORDER_STATUS_NOT_RECEIVED;
    }

    /**
     * 是否已发货
     * @return bool
     */
    public function isShopShipped(): bool {
        return (int)$this->getAttr('fh_status') === self::FH_STATUS_SHIPPED;
    }

    /**
     * 是否待供应商发货
     * @return bool
     */
    public function isWaitSupplierShipping(): bool
    {
        if ($this->getAttr('supplier_id') !== self::SUPPLIER_SHOP_ID) {
            return false;
        }
        if ($this->getAttr('supplier_send') > 0) {
            return false;
        }

        return true;
    }

    /**
     * 是否待收货
     * @return bool
     */
    public function isWaitReceived(): bool
    {
        return (int)$this->getAttr('state') === self::STATE_PAID
            && (int)$this->getAttr('fh_status') === self::FH_STATUS_SHIPPED
            && (int)$this->getAttr('order_status') === self::ORDER_STATUS_NOT_RECEIVED;
    }

    /**
     * 是否已完成
     * @return bool
     */
    public function isCompleted(): bool
    {
        return (int)$this->getAttr('state') === self::STATE_PAID
            && (int)$this->getAttr('fh_status') === self::FH_STATUS_SHIPPED
            && (int)$this->getAttr('order_status') === self::ORDER_STATUS_RECEIVED;
    }

    /**
     * 是否已取消
     * @return bool
     */
    public function isCanceled(): bool
    {
        return (int)$this->getAttr('order_status') === self::ORDER_STATUS_CANCELED;
    }

    /**
     * 是否售后
     * @return bool
     */
    public function isAfterSale(): bool
    {
        return (int)$this->getAttr('shouhou') === self::SHOU_HOU_TRUE;
    }
}
