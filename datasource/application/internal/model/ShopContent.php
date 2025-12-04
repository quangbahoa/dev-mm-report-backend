<?php
declare(strict_types=1);

namespace app\internal\model;

use think\Model;

/**
 * 商家介绍
 *
 * @property-read int $id ID
 * @property-read int $shop_id 商家ID
 * @property-read string $content 商家介绍
 */
class ShopContent extends Model
{
    // 只读字段
    protected $readonly = ['id', 'shop_id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'      => 'integer',
        'shop_id' => 'integer', // 商家ID
        'content' => 'string',  // 商家介绍
    ];
}