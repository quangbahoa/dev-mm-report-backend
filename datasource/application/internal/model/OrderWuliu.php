<?php
declare(strict_types=1);

namespace app\internal\model;

use think\Model;

/**
 * 订单物流信息 基础模型
 *
 * @property-read int $id
 * @property-read string $ps_name 配送公司名称
 * @property-read string $ps_num 配送单号
 * @property-read string $telephone 联系电话
 * @property-read int $order_id 订单id
 * @property-read int $has_edit 0:未修改，1：已经修改过
 */
class OrderWuliu extends Model
{
    // 只读字段
    protected $readonly = ['id', 'shop_id', 'user_id'];

    // 字段类型或者格式转换
    protected $type = [
        'id' => 'integer',
        'ps_name' => 'string',
        'ps_num' => 'string',
        'telephone' => 'string',
        'order_id' => 'integer',
        'has_edit' => 'integer',
    ];
}