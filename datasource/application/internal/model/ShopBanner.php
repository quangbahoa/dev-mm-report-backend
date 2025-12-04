<?php
declare(strict_types=1);

namespace app\internal\model;

use think\db\Query;
use think\Model;

/**
 * 店铺轮播图
 *
 * @property-read int $id ID
 * @property-read int $shop_id 商家ID
 * @property-read int $status 状态
 * @property-read int $is_on 是否开启
 * @property-read string $title 标题
 * @property-read string $img 图片URL
 * @property-read int $type 类型
 * @property-read int $sort 排序 降序 数值越大 越靠前
 *
 * @package app\api\model
 */
class ShopBanner extends Model
{
    const TYPE_WEB = 1;
    const TYPE_APP = 2;

    const IS_ON_FALSE = 0;
    const IS_ON_TRUE  = 1;

    const STATUS_AUDITING = 0;
    const STATUS_PASSED   = 1;
    const STATUS_REFUSED  = 2;

    // 只读字段
    protected $readonly = ['id', 'shop_id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'      => 'integer',
        'shop_id' => 'integer', // 商家ID
        'status'  => 'integer', // 0:审核中:1:通过;2:拒绝;
        'is_on'   => 'integer', // 是否开启
        'title'   => 'string',  // 标题
        'img'     => 'string',  // 图片URL
        'type'    => 'integer', // 类型，1Web端，2APP端
        'sort'    => 'integer', // 排序 降序 数值越大 越靠前
    ];

    /**
     * 判断 是否开启
     * @return bool
     */
    public function isEnabled(): bool
    {
        if ($this->getAttr('status') !== self::STATUS_PASSED) {
            return false;
        }

        if ($this->getAttr('is_on') !== self::IS_ON_TRUE) {
            return false;
        }

        return true;
    }
}
