<?php
declare(strict_types=1);

namespace app\internal\model;

use think\Model;

/**
 * 商品的详细信息，包括描述和参数（视图）基础类
 * @property-read  $goods_id 商品 ID
 * @property-read string $goods_desc 商品描述
 * @property-read string $parameter 商品参数
 */
class GoodsDetail extends Model
{
    // 字段类型或者格式转换
    protected $type = [
        'goods_id'   => 'integer', // 商品 ID
        'goods_desc' => 'string',  // 商品详情
        'parameter'  => 'string',  // 商品参数
    ];
}