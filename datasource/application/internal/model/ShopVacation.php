<?php
declare(strict_types=1);

namespace app\internal\model;

use think\db\Query;
use think\Model;

/**
 * 店铺假期日期 基础类
 *
 * @property int $id
 * @property int $shop_id 店铺ID
 * @property int $start 店铺休假开始时间
 * @property int $end 店铺休假结束时间
 * @property int $is_end 是否主动结束 1:是 0:否
 *
 * @method Query|static byInVacation(\DateTimeImmutable $currentDate = null) 开启状态 查询范围
 * @use static::scopeByInVacation()
 */
class ShopVacation extends Model
{
    const IS_END_FALSE = 0;
    const IS_END_TRUE  = 1;
    // 只读字段
    protected $readonly = ['id', 'shop_id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'      => 'integer',
        'shop_id' => 'string',
        'start'   => 'integer', // 店铺休假开始时间
        'end'     => 'integer', // 店铺休假结束时间
        'is_end'  => 'integer', // 是否主动结束 1:是 0:否
    ];
}