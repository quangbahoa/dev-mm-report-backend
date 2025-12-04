<?php

namespace app\internal\model;

use app\internal\model\Exceptions\CouponNumNotEnoughException;
use app\internal\model\traits\ModelName;
use app\internal\model\traits\NewModelQuery;
use app\internal\model\traits\scopes\CouponScope;
use think\Model;

/**
 * 优惠券 基础类
 *
 * @property-read int $id
 * @property-read int $shop_id 店铺id
 * @property-read int $man_price 满金额
 * @property-read int $dec_price 减金额
 * @property-read int $start_time 开始时间 时间戳
 * @property-read int $end_time 过期时间 时间戳
 * @property-read int $addtime 添加时间 时间戳
 * @property-read int $onsale 上下架
 * @property-read int $checked 审核状态
 * @property-read int $is_recycle 回收站
 * @property-read int $sort 排序
 * @property-read int $total 总数量
 * @property-read int $num 剩余数量
 *
 * @package app\api\model
 */
class Coupon extends Model
{
    use CouponScope, NewModelQuery, ModelName;

    const COUPON_TYPE_NAME = '满减券';

    const ONSALE_TRUE  = 1;
    const ONSALE_FALSE = 0;

    const CHECKED_TRUE  = 1;
    const CHECKED_FALSE = 0;

    const IS_RECYCLE_TRUE  = 1;
    const IS_RECYCLE_FALSE = 0;

    // 只读字段
    protected $readonly = ['id', 'shop_id'];

    // 是否需要自动写入时间戳 如果设置为字符串 则表示时间字段的类型
    protected $autoWriteTimestamp = true;

    // 创建时间字段
    protected $createTime = 'addtime';

    // 更新时间字段
    protected $updateTime = false;

    // 字段类型或者格式转换
    protected $type = [
        'id'         => 'integer',
        'shop_id'    => 'integer', // 店铺id
        'man_price'  => 'integer', // 满金额
        'dec_price'  => 'integer', // 减金额
        'start_time' => 'integer', // 开始时间 时间戳
        'end_time'   => 'integer', // 结束时间 时间戳
        'addtime'    => 'integer', // 添加时间 时间戳
        'onsale'     => 'integer', // 上下架
        'checked'    => 'integer', // 审核状态
        'is_recycle' => 'integer', // 回收站
        'sort'       => 'integer', // 排序
        'total'      => 'integer', // 总数量
        'num'        => 'integer', // 剩余数量
    ];

    /**
     * 减少优惠券数量
     * @param int $id
     * @param int $num
     * @return void
     * @throws CouponNumNotEnoughException
     * @throws \think\Exception
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     * @throws \think\exception\PDOException
     */
    public static function decrCouponNum(int $id, int $num = 1): void
    {
        if ($num < 1) {
            throw new \InvalidArgumentException('num must be greater than 1');
        }

        $db = (new self)->db();
        $db->startTrans();
        try {
            $coupon = (new self)->lock(true)->find($id);
            if (!$coupon) {
                throw new \Exception('coupon not exists');
            }

            if ($coupon->getAttr('num') < $num) {
                throw new CouponNumNotEnoughException();
            }

            $coupon->setDec('num', $num);

            $db->commit();
        } catch (\Exception $e) {
            $db->rollback();
            throw $e;
        }
    }

    /**
     * 判断 优惠券是否可用
     *
     * @param float $orderAmount 订单金额
     * @param \DateTimeImmutable|null $currentDate 当前日期时间
     * @return bool
     */
    public function isAvailable(float $orderAmount, ?\DateTimeImmutable $currentDate = null): bool
    {
        return $this->isValid($currentDate) && $this->isEligibleForAmount($orderAmount);
    }

    /**
     * 判断 优惠券是否有效
     *
     * @param \DateTimeImmutable|null $currentDate 当前日期时间
     * @return bool
     */
    public function isValid(?\DateTimeImmutable $currentDate = null): bool
    {
        return $this->isOnSale() && $this->isWithinValidityPeriod($currentDate);
    }

    /**
     * 判断 优惠券是否有上架
     * @return bool
     */
    public function isOnSale(): bool
    {
        // 检查是否通过审核
        if ($this->getAttr('checked') !== self::CHECKED_TRUE) {
            return false;
        }

        // 检查是否上架
        if ($this->getAttr('onsale') !== self::ONSALE_TRUE) {
            return false;
        }

        // 检查是否在回收站
        if ($this->getAttr('is_recycle') !== self::IS_RECYCLE_FALSE) {
            return false;
        }

        return true;
    }

    /**
     * 判断 优惠券是否在有效期内
     *
     * @param \DateTimeImmutable|null $currentDate
     * @return bool
     */
    public function isWithinValidityPeriod(?\DateTimeImmutable $currentDate = null): bool
    {
        $currentDate = $currentDate ?? new \DateTimeImmutable();
        return !$this->isNotStarted($currentDate) && !$this->isExpired($currentDate);
    }

    /**
     * 判断 优惠券是否满足金额使用条件
     *
     * @param float $orderAmount 订单金额
     * @return bool
     */
    public function isEligibleForAmount(float $orderAmount): bool
    {
        return $orderAmount >= $this->getAttr('man_price');
    }

    /**
     * 获取 开始时间
     *
     * @return \DateTimeImmutable|null
     */
    public function getStartAt(): ?\DateTimeImmutable
    {
        $startTime = $this->getAttr('start_time');
        if ($startTime === 0) {
            return null;
        }

        return (new \DateTimeImmutable())->setTimestamp($startTime);
    }

    /**
     * 判断 优惠券是否未开始
     *
     * @param \DateTimeImmutable|null $currentDate
     * @return bool
     */
    protected function isNotStarted(?\DateTimeImmutable $currentDate = null): bool
    {
        $currentDate = ($currentDate ?? new \DateTimeImmutable())->setTime(0,0);
        $startTime   = $this->getAttr('start_time');

        return $startTime !== 0 && $currentDate->getTimestamp() < $startTime;
    }

    /**
     * 获取 过期时间
     * @return \DateTimeImmutable|null
     */
    public function getExpireAt(): ?\DateTimeImmutable
    {
        $endTime = $this->getAttr('end_time');
        if ($endTime === 0) {
            return null;
        }
        return (new \DateTimeImmutable())->setTimestamp($endTime);
    }

    /**
     * 判断 优惠券是否过期
     *
     * @param \DateTimeImmutable|null $currentDate
     * @return bool
     */
    protected function isExpired(?\DateTimeImmutable $currentDate = null): bool
    {
        $currentDate = ($currentDate ?? new \DateTimeImmutable())->setTime(0,0);
        $expireTime  = $this->getAttr('end_time');

        return $expireTime !== 0 && $currentDate->getTimestamp() > $expireTime;
    }
}
