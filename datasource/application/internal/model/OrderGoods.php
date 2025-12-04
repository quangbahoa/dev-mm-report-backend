<?php
declare(strict_types=1);

namespace app\internal\model;

use app\internal\model\traits\NewModelQuery;
use think\db\Query;
use think\Model;

/**
 * 订单商品 基础模型
 *
 * @property-read int $id 主键ID
 * @property-read int $order_id 订单id
 * @property-read int $goods_shop_id 商品关联ID
 * @property-read int $shop_id 商铺id
 * @property-read int $goods_id 商品id
 * @property-read GoodsSpecAttr|null $goods_spec_attr 商品规格属性
 * @property-read string $goods_attr_id 商品属性id组合
 * @property-read string $goods_attr_str 商品属性字符串
 * @property-read float $price 商品实价
 * @property-read int $goods_num 商品数量
 * @property-read string $goods_name 商品名称
 * @property-read string $thumb_url 商品缩略图
 * @property-read int $status 状态 0：正常 1：仅退款  2：退货退款 9: 订单取消
 * @property-read int $ping 评价状态 0:待评价 1:已评价
 * @property-read int $supplier_id 供货商id(0:平台商品)
 *
 * @method Query|static byGoodsNameMatch(array $keywords) 匹配商品名称 关键字 查询范围
 * @see static::scopeByGoodsNameMatch()
 */
class OrderGoods extends Model
{
    use NewModelQuery;

    // 商品属性分隔符
    const GOODS_ATTR_ID_SEPARATOR = '_';

    const STATUS_NORMAL            = 0;
    const STATUS_REFUND_ONLY       = 1;
    const STATUS_REFUND_AND_RETURN = 2;

    const TH_STATUS_NORMAL       = 0;
    const TH_STATUS_REFUND_APPLY = 1;
    const TH_STATUS_ORDER_CANCEL = 9;

    // 只读字段
    protected $readonly = ['id', 'shop_id', 'goods_id'];

    // 新增自动完成列表
    protected $insert = ['status' => self::STATUS_NORMAL, 'th_status' => self::TH_STATUS_NORMAL];

    // 字段类型或者格式转换
    protected $type = [
        'id'             => 'integer', // ID
        'order_id'       => 'integer', // 订单id
        'goods_shop_id'  => 'integer', // 关联ID
        'shop_id'        => 'integer', // 商铺id
        'goods_id'       => 'integer', // 商品id
        'goods_attr_id'  => 'string',  // 商品属性id组合
        'goods_attr_str' => 'string',  // 属性字符串
        'price'          => 'float',   // 商品实价
        'goods_num'      => 'integer', // 购买数量
        'goods_name'     => 'string',  // 商品名称
        'thumb_url'      => 'string',  // 商品缩略图
        // 'is_send_free'   => 'integer', // 0:不包邮 1:包邮
        'status'         => 'integer', // 状态 0：正常 1：仅退款  2：退货退款
        'th_status'      => 'integer', // 退换状态 0：正常 1：退款申请中 9: 订单取消
        'ping'           => 'integer', // 0:待评价 1:已评价
        'supplier_id'    => 'integer', // 供货商id(0:平台商品)
    ];

    /**
     * 商品规格属性 获取器
     *
     * @param mixed $value
     * @param array<string, mixed> $data
     * @return GoodsSpecAttr|null
     */
    protected function getGoodsSpecAttrAttr($value, $data): ?GoodsSpecAttr
    {
        return GoodsSpecAttr::fromSpecItemIDsStr($data['goods_attr_id']);
    }

    /**
     * 匹配商品名称 关键字 查询范围
     * @param Query $query
     * @param string[] $keywords
     * @return void
     */
    public function scopeByGoodsNameMatch(Query $query, array $keywords)
    {
        $keywords = array_reduce($keywords, function (array $carry, string $keyword) {
            // 过滤掉 MySQL 特殊字符
            // 使用转译 addcslashes($keyword, '\+\-><\(\)~*:""&\|!') . '*';
            $keyword = trim(preg_replace('/[\+\-><\(\)~*:""&\|!]/', '', $keyword));
            if (!empty($keyword)) {
                $carry[] = "+{$keyword}*";
            }
            return $carry;
        }, []);

        if (!empty($keywords)) {
            $query->where('MATCH(goods_name) AGAINST(:keywords IN BOOLEAN MODE)', ['keywords' => implode(' ', $keywords)]);
        }
    }

    /**
     * 是否正常
     * @return bool
     */
    public function isNormal(): bool
    {
        return $this->getAttr('status') === self::STATUS_NORMAL;
    }

    /**
     * 订单取消
     *
     * @return void
     */
    public function orderCancel(): void
    {
        $this->setAttr('status', self::TH_STATUS_ORDER_CANCEL);
    }


    /**
     * 获取 商品规格属性
     *
     * @return GoodsSpecAttr|null
     */
    public function getGoodsSpecAttr(): ?GoodsSpecAttr
    {
        return GoodsSpecAttr::fromSpecItemIDsStr((string)$this->getAttr('goods_attr_id'));
    }

    /**
     * 获取 商品缩略图
     *
     * @return string
     */
    public function getSpecAttrThumbURL(): string
    {
        return (string)$this->getAttr('thumb_url');
    }

    /**
     * 获取 商品属性字符串
     *
     * @return string
     */
    public function getSpecAttrTitle(): string
    {
        return (string)$this->getAttr('goods_attr_str');
    }
}
