<?php

namespace app\internal\model;

use app\internal\model\traits\scopes\ShopsScope;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\Exception;
use think\exception\DbException;
use think\Model;

/**
 * Shops 基础类
 *
 * @property-read int $id 店铺ID
 * @property-read int $open_status 状态：1开启，0关闭
 * @property-read int $normal 店铺注销状态：1正常，0注销
 * @property-read string $shop_name 店铺名称
 * @property-read string $logo logo
 * @property-read string $contacts 联系人
 * @property-read string $telephone 联系电话
 * @property-read string $zalo zalo 账号
 * @property-read int $tag_id 标签ID
 * @property-read int $coll_num 收藏数
 * @property-read int $zonghe_fen 综合评分
 * @property-read float $goods_fen 宝贝评分
 * @property-read float $fw_fen 服务评分
 * @property-read float $wuliu_fen 物流评分
 * @property-read int $sale_num 店铺销量
 * @property-read int $sort 排序 降序 数值越大越靠前
 * @property-read int $updated_at 更新时间
 */
class Shops extends Model
{
    use ShopsScope;

    const OPEN_STATUS_TRUE  = 1;
    const OPEN_STATUS_FALSE = 0;
    const NORMAL_FALSE      = 0;
    const NORMAL_TRUE       = 1;

    // 只读字段
    protected $readonly = ['id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'          => 'integer',
        'open_status' => 'integer', // 状态：1开启，0关闭
        'normal'      => 'integer', // 1:正常 0:注销
        'shop_name'   => 'string',  // 店铺名称
        'logo'        => 'string',  // logo
        'contacts'    => 'string',  // 联系人
        'telephone'   => 'string',  // 联系电话
        'zalo'        => 'string',  // zalo 账号
        'tag_id'      => 'integer', // 标签ID
        'coll_num'    => 'integer', // 收藏数
        'zonghe_fen'  => 'float',   // 综合评分
        'goods_fen'   => 'float',   // 宝贝评分
        'fw_fen'      => 'float',   // 服务评分
        'wuliu_fen'   => 'float',   // 物流评分
        'sale_num'    => 'integer', // 店铺销量
        'sort'        => 'integer', // 排序 降序 数值越大越靠前
        'updated_at'  => 'integer', // 更新时间
    ];

    /**
     * 增加店铺收藏数
     * @param int $shopID
     * @return void
     * @throws Exception
     * @throws DataNotFoundException
     * @throws ModelNotFoundException
     * @throws DbException
     */
    public static function incrCollNum(int $shopID)
    {
        $shop = self::find($shopID);
        if (!$shop) {
            throw new \RuntimeException('shop not exist');
        }
        $shop->setInc('coll_num');
    }

    /**
     * 减少店铺收藏数
     * @param int $shopID
     * @return void
     * @throws DataNotFoundException
     * @throws DbException
     * @throws Exception
     * @throws ModelNotFoundException
     */
    public static function decrCollNum(int $shopID)
    {
        $shop = self::find($shopID);
        if (!$shop) {
            throw new \RuntimeException('shop not exist');
        }
        if ($shop->getAttr('coll_num') > 0) {
            $shop->setDec('coll_num');
        }
    }

    /**
     * 判断店铺是否开启
     *
     * @return bool
     */
    public function isOpened(): bool
    {
        if ($this->getAttr('open_status') !== self::OPEN_STATUS_TRUE) {
            return false;
        }

        if ($this->getAttr('normal') !== self::NORMAL_TRUE) {
            return false;
        }

        return true;
    }
}
