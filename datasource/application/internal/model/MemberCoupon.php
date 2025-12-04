<?php

namespace app\internal\model;

use app\internal\model\traits\ModelName;
use app\internal\model\traits\NewModelQuery;
use think\db\Query;
use think\Model;

/**
 * 会员优惠券 基础类
 *
 * @property int $id
 * @property int $coupon_id 优惠券id
 * @property int $shop_id 商家id
 * @property int $user_id 用户id
 * @property int $addtime 领取时间
 * @property int $is_sy 0：未使用 1：已使用
 * @property int $usetime 使用时间
 *
 * Class MemberCoupon
 */
class MemberCoupon extends Model
{
    use ModelName, NewModelQuery;

    const IS_USED_TRUE  = 1;
    const IS_USED_FALSE = 0;

    // 只读字段
    protected $readonly = ['id', 'coupon_id', 'shop_id', 'user_id'];

    // 是否需要自动写入时间戳 如果设置为字符串 则表示时间字段的类型
    protected $autoWriteTimestamp = true;

    // 创建时间字段
    protected $createTime = 'addtime';

    // 更新时间字段
    protected $updateTime = false;

    // 字段类型或者格式转换
    protected $type = [
        'id'        => 'integer',
        'coupon_id' => 'integer', // 优惠券id
        'shop_id'   => 'integer', // 商家id
        'user_id'   => 'integer', // 用户id
        'addtime'   => 'integer', // 领取时间 时间戳
        'is_sy'     => 'integer', // 0：未使用 1：已使用
        'usetime'   => 'integer', // 使用时间 时间戳
    ];

    /**
     * 定义全局查询范围
     * @param Query $query
     * @return void
     */
    protected static function base(Query $query): void
    {
        $alias = self::modelName();
        $query->alias($alias)->where(fn(Query $query) => $query->whereExists(
            (new Coupon())->fetchSql()->whereExp('id', "= `{$alias}`.`coupon_id`")->column('1')
        ));
    }

    /**
     * 判断 是否 使用
     * @return bool
     */
    public function isUsed(): bool
    {
        return $this->getAttr('is_sy') === self::IS_USED_TRUE;
    }
}
