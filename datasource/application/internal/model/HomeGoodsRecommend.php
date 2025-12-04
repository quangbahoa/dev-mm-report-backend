<?php
declare(strict_types=1);

namespace app\internal\model;

use think\Model;

/**
 * HomeGoodsRecommend 模型
 * @property-read int $id ID
 * @property-read int $goods_shop_id 商品ID
 * @property-read string $created_at 创建时间
 */
class HomeGoodsRecommend extends Model
{
    // 只读字段
    protected $readonly = ['id'];

    // 字段类型或者格式转换
    protected $type = [
        'id' => 'integer',
        'goods_shop_id' => 'integer',
        'created_at' => 'datetime',
    ];
}
