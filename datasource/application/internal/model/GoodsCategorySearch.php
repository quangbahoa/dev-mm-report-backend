<?php
declare(strict_types=1);

namespace app\internal\model;

use app\internal\model\traits\ModelName;
use app\internal\model\traits\NewModelQuery;
use think\Model;

/**
 * 商品 分类搜索 基础类
 *
 * @property int $goods_shop_id // 店铺关联商品ID
 * @property int $shop_id       // 店铺ID
 * @property int $goods_id      // 商品ID
 * @property int $cate_id       // 分类ID
 */
class GoodsCategorySearch extends Model
{
    use NewModelQuery, ModelName;

    const IS_RECOMMEND_false = 0;
    const IS_RECOMMEND_true  = 1;

    // 字段类型或者格式转换
    protected $type = [
        'goods_id'       => 'integer', // 商品ID
        'shop_id'        => 'integer', // 店铺ID
        'cate_id'        => 'integer', // 分类ID
        'goods_shop_num' => 'integer', // 店铺关联商品数量
        'is_recommend'   => 'integer', // 是否推荐 0:否 1:是
        'sale_num'       => 'integer', // 销售数量
        'lowest_price'   => 'float',   // 最低价格
        'highest_price'  => 'float',   // 最高价格
    ];

    /**
     * 获取 店铺关联商品数量
     *
     * @return int
     */
    public function getGoodsShopNum(): int
    {
        return (int)$this->getAttr('goods_shop_num');
    }

    /**
     * 获取 最低价格
     *
     * @return float
     */
    public function getLowestPrice(): float
    {
        return (float)$this->getAttr('lowest_price');
    }

    /**
     * 获取 最高价格
     *
     * @return float
     */
    public function getHighestPrice(): float
    {
        return (float)$this->getAttr('highest_price');
    }
}