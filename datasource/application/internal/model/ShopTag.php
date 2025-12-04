<?php
declare(strict_types=1);

namespace app\internal\model;

use think\db\Query;
use think\Model;

/**
 * 店铺标签 基础类
 *
 * @property-read int $id ID
 * @property-read string $img 图标URL
 * @property-read int $status 状态：1开启，0关闭
 */
class ShopTag extends Model
{
    const STATUS_ENABLED  = 1;
    const STATUS_DISABLED = 2;

    // 只读字段
    protected $readonly = ['id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'     => 'integer',
        'img'    => 'string',
        'status' => 'integer' // 状态：1开启，0关闭
    ];
}
