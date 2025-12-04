<?php
declare(strict_types=1);

namespace app\internal\model;

use app\internal\model\Exceptions\OrderNumberGenerationException;
use app\internal\model\Exceptions\OrderZongCanceledException;
use app\internal\model\Exceptions\OrderZongInvalidStateException;
use app\internal\model\Exceptions\OrderZongPaidException;
use app\internal\model\Exceptions\OrderZongTimeoutException;
use app\internal\model\traits\NewModelQuery;
use app\internal\model\traits\OrderNumberGenerator;
use think\db\Query;
use think\Model;

/**
 * 总订单 基础模型
 *
 * @property-read int $id
 * @property-read string $order_number 订单号
 * @property-read int $user_id 用户id
 * @property-read float $total_price 订单总价
 * @property-read int $addtime 下单时间
 * @property-read int $time_out 过期时间
 * @property-read int $state 支付状态0：未支付  1：已支付  2：已取消
 * @property-read int $zf_type 支付类型：1:余额支付 3:货到付款
 * @property-read int $pay_time 支付时间
 *
 * @method Query|static whereByTimeOutUnpaid() 过期未支付订单 查询查询范围
 * @see static::scopeWhereByTimeOutUnpaid()
 *
 * @method static Query|static whereByOrderNumberLike(array $orderNumbers) 订单号模糊查询
 * @see static::scopeWhereByOrderNumberLike()
 */
class OrderZong extends Model
{
    use NewModelQuery, OrderNumberGenerator;

    const ORDER_NUMBER_PREFIX = 'Z';

    const STATE_UNPAID   = 0;
    const STATE_PAID     = 1;
    const STATE_CANCELED = 2;

    const ZF_TYPE_BALANCE = 1;
    const ZF_TYPE_COD     = 3;

    // 只读字段
    protected $readonly = ['id', 'order_number', 'user_id', 'total_price', 'addtime'];

    // 新增自动完成列表
    protected $insert = ['order_number', 'state' => self::STATE_UNPAID];

    // 是否需要自动写入时间戳 如果设置为字符串 则表示时间字段的类型
    protected $autoWriteTimestamp = true;

    // 创建时间字段
    protected $createTime = 'addtime';

    // 更新时间字段
    protected $updateTime = false;

    // 字段类型或者格式转换
    protected $type = [
        'id'           => 'integer', // ID
        'order_number' => 'string',  // 订单号
        'user_id'      => 'integer', // 用户id
        'total_price'  => 'float',   // 订单总价
        'addtime'      => 'integer', // 下单时间
        'state'        => 'integer', // 支付状态0：未支付  1：已支付  2：已取消
        'zf_type'      => 'integer', // 支付类型：1:余额支付 3:货到付款
        'pay_time'     => 'integer', // 支付时间
        'time_out'     => 'integer', // 过期时间
        // 'product_id'  => 'string',
    ];

    /**
     * 订单号 设置器
     *
     * @throws OrderNumberGenerationException
     */
    public function setOrderNumberAttr(?string $value): string
    {
        return empty($value) ? self::generateOrderNumber('order_number', self::ORDER_NUMBER_PREFIX) : $value;
    }

    /**
     * 订单总价 设置器
     *
     * @param float $value
     * @return float
     */
    protected function setTotalPriceAttr(?float $value): float
    {
        $value = (float)$value;
        if ($value < 0) {
            throw new \InvalidArgumentException('total price must be greater than 0');
        }

        return $value;
    }

    /**
     * 获取 实际支付金额
     *
     * @return float
     */
    public function getActualPrice(): float
    {
        if ($this->getAttr('state') !== self::STATE_PAID) {
            return 0.00;
        }

        if ($this->getAttr('zf_type') === self::ZF_TYPE_COD) {
            return 0.00;
        }

        return (float)$this->getAttr('total_price');
    }

    /**
     * 支付
     *
     * @param int $payWay
     * @return void
     * @throws OrderZongInvalidStateException
     * @throws OrderZongPaidException
     * @throws OrderZongTimeoutException
     */
    public function pay(int $payWay): void
    {
        // 已支付
        if ($this->isPaid()) {
            throw new OrderZongPaidException($this->getAttr('id'));
        }

        // 只有未支付的订单可以支付
        if (!$this->isUnPayed()) {
            throw new OrderZongInvalidStateException("state invalid: order zong [{$this->id}] must be unpaid");
        }

        // 超时
        if ($this->isTimeOut()) {
            throw new OrderZongTimeoutException($this->getAttr('id'));
        }

        $this->setAttr('state', self::STATE_PAID);
        $this->setAttr('zf_type', $payWay);
        $this->setAttr('pay_time', time());
    }

    /**
     * 取消
     * @return void
     * @throws OrderZongCanceledException
     * @throws OrderZongInvalidStateException
     */
    public function cancel(): void
    {
        // 已取消
        if ($this->isCanceled()) {
            throw new OrderZongCanceledException($this->getAttr('id'));
        }

        // 只有未支付的订单可以取消
        if (!$this->isUnPayed()) {
            throw new OrderZongInvalidStateException("state invalid: order zong [{$this->id}] must be unpaid");
        }

        $this->setAttr('state', self::STATE_CANCELED);
    }

    /**
     * 判断 是否未支付
     *
     * @return bool
     */
    public function isUnPayed(): bool
    {
        return $this->getAttr('state') === self::STATE_UNPAID;
    }

    /**
     * 判断是否已支付
     * @return bool
     */
    protected function isPaid(): bool
    {
        return $this->getAttr('state') === self::STATE_PAID;
    }

    /**
     * 判断是否已取消
     *
     * @return bool
     */
    public function isCanceled(): bool
    {
        return $this->getAttr('state') === self::STATE_CANCELED;
    }

    /**
     * 判断是否超时
     *
     * @return bool
     */
    protected function isTimeOut(): bool
    {
        return $this->isUnPayed() && time() > $this->getAttr('time_out');
    }

    /**
     * 过期未支付订单
     *
     * @param $query
     * @return void
     */
    public function scopeWhereByTimeOutUnpaid(Query $query)
    {
        $query
            ->where('state', self::STATE_UNPAID)
            ->where('time_out', '<=', time());
    }

    /**
     * 订单号like 查询范围
     *
     * @param Query $query
     * @param array $orderNumbers
     * @return void
     */
    public function scopeWhereByOrderNumberLike(Query $query, array $orderNumbers): void
    {
        $orderNumbers = array_filter($orderNumbers, function (string $orderNumber) {
            $orderNumber = trim($orderNumber);
            return !empty($orderNumber);
        });

        if (!empty($orderNumbers)) {
            $query->where(function (Query $query) use ($orderNumbers) {
                foreach ($orderNumbers as $orderNumber) {
                    $query->whereOr('order_number', 'like', '%' . $orderNumber . '%');
                }
            });
        }
    }
}
