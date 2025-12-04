<?php
declare(strict_types=1);

namespace app\shop\model;

use think\Model;

/**
 * @property int $id
 * @property int $shop_id
 * @property int $opened
 * @property float $threshold_price
 */
class ShopFreeDelivery extends Model
{
    // 设置当前模型对应的完整数据表名称
    protected $table = 'sp_shop_free_delivery';

    // 是否需要自动写入时间戳 如果设置为字符串 则表示时间字段的类型
    protected $autoWriteTimestamp = 'datetime';
    // 定义时间戳字段名
    protected $createTime = 'created_at';
    protected $updateTime = 'updated_at';

    // 字段类型或者格式转换
    protected $type = [
        'id'              => 'integer',
        'shop_id'         => 'integer',
        'opened'          => 'integer',
        'threshold_price' => 'float',
    ];
}