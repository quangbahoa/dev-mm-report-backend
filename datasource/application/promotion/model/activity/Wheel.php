<?php
declare(strict_types=1);

namespace app\promotion\model\activity;

use think\Model;

/**
 * @property int $id
 * @property string $name
 * @property int[] $coupon_ids
 * @property string $description
 * @property string $created_at
 * @property string $updated_at
 */
final class Wheel extends Model
{
    // 设置当前模型对应的完整数据表名称
    protected $table = 'sp_promotion_activity_wheels';

    // 是否需要自动写入时间戳 如果设置为字符串 则表示时间字段的类型
    protected $autoWriteTimestamp = 'datetime';
    // 定义时间戳字段名
    protected $createTime = 'created_at';
    protected $updateTime = 'updated_at';

    // 字段类型或者格式转换
    protected $type = [
        'id'          => 'integer',
        'name'        => 'string',
        'coupon_ids'  => 'array',
        'description' => 'string',
    ];

    public static function nameExists(string $name): bool
    {
        return self::where('name', $name)->count() > 0;
    }
}