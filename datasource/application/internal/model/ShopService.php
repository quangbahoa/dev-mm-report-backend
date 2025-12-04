<?php
declare(strict_types=1);

namespace app\internal\model;

use think\db\Query;
use think\Model;

/**
 * 店铺服务
 *
 * @property int $id
 * @property int $shop_id
 * @property int $ser_id
 */
class ShopService extends Model
{
    const STATUS_HIDE = 0;
    const STATUS_SHOW = 1;

    // 只读字段
    protected $readonly = ['id', 'shop_id', 'ser_id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'      => 'integer',
        'shop_id' => 'integer', // 店铺id
        'ser_id'  => 'integer', // 服务id
        'status'  => 'integer', // 0:隐藏;1:显示
        'sort'    => 'integer', // 排序 升序 小的排序值靠前
    ];
}
