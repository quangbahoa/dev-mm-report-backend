<?php
declare(strict_types=1);

namespace app\internal\model;

use app\internal\model\traits\ModelName;
use think\db\Query;
use think\Model;

/**
 * 运费配置 基础类
 *
 * @property int $id ID
 * @property int $shop_id 店铺ID(0为平台)
 */
class Delivery extends Model
{
    use ModelName;

    // 进货平台 店铺 ID
    const SUPPLIER_SHOP_ID = 0;

    // 首重重量
    const INITIAL_WEIGHT_KG = 3;
    // 续重重量
    const ADDITIONAL_WEIGHT_KG = 1;

    // 数据废弃字段
    protected $disuse = ['cate_id', 'second_cate_id', 'price', 'multiple'];

    // 只读字段
    protected $readonly = ['id', 'shop_id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'          => 'integer',
        'shop_id'     => 'integer', // 店铺ID(0为平台)
        'cid'         => 'integer', // 国家ID
        'pid'         => 'integer', // 省份ID
        'cate'        => 'integer', // 分类id
        'first_price' => 'float',   // 首重价格
        'next_price'  => 'float',   // 续重价格
        'sort'        => 'integer', // 排序
    ];

    /**
     * 全局查询范围
     *
     * @param Query $query
     * @return void
     */
    protected static function base(Query $query): void
    {
        $query->field((new static())->disuse, true);
    }

    /**
     * 获取 国家 ID
     *
     * @return int
     */
    public function getCountryID(): int
    {
        return (int)$this->getData('cty_id');
    }

    /**
     * 获取 省份 ID
     *
     * @return int
     */
    public function getProvinceID(): int
    {
        return (int)$this->getData('pro_id');
    }

    /**
     * 获取 分类 ID
     *
     * @return int
     */
    public function getCategoryID(): int
    {
        return (int)$this->getData('cate');
    }

    /**
     * 计算 费用
     *
     * @param float $weight 总重量（千克）
     * @return float 总运费
     */
    public function calculateCost(float $weight): float
    {
        // 重量为 0 返回 首重价格
        if ($weight <= 0) {
            return $this->getInitialWeightPrice();
        }

        if ($weight <= self::INITIAL_WEIGHT_KG) {
            return $this->getInitialWeightPrice();
        }

        // 续重重量
        $additionalWeightCount = ceil(($weight - self::INITIAL_WEIGHT_KG) / self::ADDITIONAL_WEIGHT_KG);
        return (float)bcadd((string)$this->getInitialWeightPrice(), bcmul((string)$additionalWeightCount, (string)$this->getAdditionalWeightPrice(), 2), 2);
    }


    /**
     * 获取 首重价格
     *
     * @return float
     */
    public function getInitialWeightPrice(): float
    {
        return (float)$this->getData('first_price');
    }

    /**
     * 获取 额外重量价格——续重价格
     *
     * @return float
     */
    public function getAdditionalWeightPrice(): float
    {
        return (float)$this->getData('next_price');
    }

    // public function scopeByCountry(Query $query, int $countryID): Query
    // {
    //     return $query->where('cty_id', $countryID);
    // }
    //
    // public function scopeByProvince(Query $query, int $provinceID): Query
    // {
    //     return $query->where('pro_id', $provinceID);
    // }
    //
    // public function scopeByCategory(Query $query, int $categoryID): Query
    // {
    //     return $query->where('cate', $categoryID);
    // }
}
