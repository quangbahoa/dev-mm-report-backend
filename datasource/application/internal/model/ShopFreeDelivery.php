<?php
declare(strict_types=1);

namespace app\internal\model;

use think\Model;

/**
 * 店铺免运费 基础类
 *
 * @property int $id
 * @property int $shop_id
 */
class ShopFreeDelivery extends Model
{
    const OPENED_FALSE = 0;
    const OPENED_TRUE  = 1;

    const DESC_DEFAULT_FORMAT = 'Shop threshold %f Free shipping';

    // 只读字段
    protected $readonly = ['id', 'shop_id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'      => 'integer',
        'shop_id' => 'integer',       // 商家ID
        'opened'  => 'integer',       // 是否开启，0:否;1:是;
        'threshold_price' => 'float', // 免运费阈值价格
    ];

    /**
     * 是否 免运费
     *
     * @param float $price
     * @return bool
     */
    public function isFreeCost(float $price): bool
    {
        if (!$this->isOpened()) {
            return false;
        }

        return $price >= $this->getThresholdPrice();
    }

    /**
     * 是否 开启免运费
     *
     * @return bool
     */
    private function isOpened(): bool
    {
        return (int)$this->getAttr('opened') === self::OPENED_TRUE;
    }

    /**
     * 获取 免运费阈值价格
     *
     * @return float
     */
    private function getThresholdPrice(): float
    {
        return (float)$this->getAttr('threshold_price');
    }

    /**
     * 获取 免运费描述格式化
     *
     * @param callable(float $thresholdPrice): (string)|null $formatter
     * @return string
     */
    public function descFormat(?callable $formatter = null): string
    {
        if (!$this->isOpened()) {
            return '';
        }

        $formatter = $formatter ?? [$this, 'descDefaultFormatter'];
        return $formatter($this->getThresholdPrice());
    }

    /**
     * 获取 免运费描述格式化默认实现
     *
     * @param float $thresholdPrice
     * @return string
     */
    private function descDefaultFormatter(float $thresholdPrice): string
    {
        return sprintf(self::DESC_DEFAULT_FORMAT, $thresholdPrice);
    }
}
