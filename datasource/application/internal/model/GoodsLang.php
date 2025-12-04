<?php
declare(strict_types=1);

namespace app\internal\model;

use think\Model;

/**
 * 商品多语言 基础类
 *
 * @property-read int $id
 * @property-read int $goods_id 商品ID
 * @property-read int $lang_id 语言ID
 * @property-read string $goods_name 商品名称
 * @property-read string $goods_desc 商品描述
 * @property-read string $goods_parameter 商品参数
 */
class GoodsLang extends Model
{
    // 只读字段
    protected $readonly = ['id', 'goods_id', 'lang_id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'              => 'integer',
        'goods_id'        => 'integer', // 商品ID
        'lang_id'         => 'integer', // 语言ID
        'goods_name'      => 'string',  // 商品名称
        'goods_desc'      => 'string',  // 商品描述
        'goods_parameter' => 'string',  // 商品参数
    ];
}
