<?php
declare(strict_types=1);

namespace app\promotion\model\activity\goodsWheel;

use think\Model;

/**
 * @property int $id
 * @property string $name
 * @property int $coupon_id
 * @property Goods[] $goods_list
 * @property VirtualCoupon[] $virtual_coupons
 */
final class GoodsWheel extends Model
{
    const VIRTUAL_COUPON_NUM = 5;

    // 设置当前模型对应的完整数据表名称
    protected $table = 'sp_promotion_activity_goods_wheels';

    // 是否需要自动写入时间戳 如果设置为字符串 则表示时间字段的类型
    protected $autoWriteTimestamp = 'datetime';

    // 定义时间戳字段名
    protected $createTime = 'created_at';
    protected $updateTime = 'updated_at';

    // 字段类型或者格式转换
    protected $type = [
        'id'              => 'integer',
        'name'            => 'string',
        'coupon_id'       => 'integer',
        'goods_list'      => 'serialize',
        'virtual_coupons' => 'serialize',
    ];

    public static function nameExists(string $name):bool
    {
        return self::where('name', $name)->count() > 0;
    }
}