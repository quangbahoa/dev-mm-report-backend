<?php
declare(strict_types=1);

namespace app\internal\model;

use think\Model;

/**
 * 退换种类原因信息 基础模型
 * @property-read int $id
 * @property-read int $cate_id 退换种类id
 * @property-read string $mess 原因信息
 * @property-read int $leixing 0：未收货  1：已收货
 * @property-read int $sort 排序
 */
class Thmess extends Model
{
    const LEIXING_NO_RECEIVE = 0;
    const LEIXING_RECEIVED   = 1;

    // 只读字段
    protected $readonly = ['id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'      => 'integer',
        'cate_id' => 'integer',
        'mess'    => 'string',
        'leixing' => 'integer',
        'sort'    => 'integer',
    ];
}