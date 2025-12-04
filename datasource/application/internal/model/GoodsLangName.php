<?php
declare(strict_types=1);

namespace app\internal\model;

use think\Model;

/**
 * 商品多语言名称（视图） 基础类
 *
 * @property-read int $id ID
 * @property-read int $goods_id 商品ID
 * @property-read int $lang_id 语言ID
 * @property-read string $goods_name 商品名称
 */
class GoodsLangName extends Model
{
    // 字段类型或者格式转换
    protected $type = [
        'id'         => 'integer',
        'goods_id'   => 'integer', // 商品id
        'lang_id'    => 'integer', // 语言id
        'goods_name' => 'string',  // 商品名称
    ];
}