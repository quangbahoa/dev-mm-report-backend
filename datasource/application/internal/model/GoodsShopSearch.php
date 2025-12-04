<?php
declare(strict_types=1);

namespace app\internal\model;

use app\internal\model\traits\ModelName;
use app\internal\model\traits\NewModelQuery;
use think\Model;

/**
 * 店铺关联商品 搜索(视图) 基础模型
 * @property int $goods_shop_id
 * @property int $shop_id
 * @property int $goods_id
 */
class GoodsShopSearch extends Model
{
    use NewModelQuery, ModelName;

    const HASOPTION_FALSE = 0;
    const HASOPTION_TRUE  = 1;

    // 字段类型或者格式转换
    protected $type = [
        'goods_shop_id'        => 'integer', // 商品店铺关联ID
        'shop_id'              => 'integer', // 店铺ID
        'goods_id'             => 'integer', // 商品ID
        'goods_name'           => 'string',  // 商品名称
        'search_keywords'      => 'string',  // 搜索关键字
        'shcate_id'            => 'integer', // 商家分类ID
        'recommend'            => 'integer', // 是否推荐:1:是;2:否;（用于排查）
        'rec_sort'             => 'integer', // 推荐排序 降序 数值越大越靠前(用于排查)
        'recommend_sort'       => 'integer', // 推荐排序 降序 数值越大越靠前
        'sale'                 => 'integer', // 销售量
        'hasoption'            => 'integer', // 是否有规格：0否，1有
        'sale_highest_price'   => 'float',   // 商品销售最高价格
        'sale_lowest_price'    => 'float',   // 商品销售最低价格
        'no_option_price'      => 'float',   // 无商品规格价格
        'option_highest_price' => 'float',   // 商品规格最高价格
        'option_lowest_price'  => 'float',   // 商品规格最低价格
    ];
}