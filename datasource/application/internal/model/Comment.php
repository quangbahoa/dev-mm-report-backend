<?php
declare(strict_types=1);

namespace app\internal\model;

use think\db\Query;
use think\Model;
use think\model\relation\HasMany;

/**
 * 商品评价 基础类
 *
 * @property-read int $id 评价id
 * @property-read int $user_id 用户id
 * @property-read int $shop_id 商家id
 * @property-read int $goods_id 商品id
 * @proterty-read int $order_id 订单id
 * @property-read int $orgoods_id 订单商品id
 * @property-read int $goods_star 商品评价星数
 * @property-read int $service_star 服务评价星数
 * @property-read int $logistics_star 物流评价星数
 * @property-read string $content 评价内容
 * @property-read int $time 评价时间
 * @property-read integer $anonymous 匿名
 * @property-read int $checked 审核状态:0未审核，1显示，2隐藏
 *
 * @property-read CommentPic[] $comment_pics 评价图片
 * @method Query|static whereByChecked(int $checked = self::CHECKED_CHECKED) 审核状态 查询范围
 * @use static::scopeWhereByChecked()
 */
class Comment extends Model
{
    // 默认评价星数
    const DEFAULT_STAR = 5;

    // 平均星数保留小数位数
    const AVG_START_FORMAT_PRECISION = 1;

    const CHECKED_UNCHECKED = 0;
    const CHECKED_CHECKED   = 1;
    const CHECKED_HIDDEN    = 2;

    // 只读字段
    protected $readonly = ['id', 'user_id', 'goods_id', 'shop_id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'             => 'integer',
        'user_id'        => 'integer', // 用户id
        'shop_id'        => 'integer', // 商家id
        'goods_id'       => 'integer', // 商品id
        'orgoods_id'     => 'integer', // 订单商品id
        'order_id'       => 'integer', // 订单id
        'goods_star'     => 'integer', // 商品评价星数
        'service_star'   => 'integer', // 服务评价星数
        'logistics_star' => 'integer', // 物流评价星数
        'content'        => 'string',  // 评价内容
        'time'           => 'integer', // 评价时间
        'anonymous'      => 'integer', // 是否匿名：0否，1是
        'checked'        => 'integer', // 审核状态:0未审核，1显示，2隐藏
    ];

    /**
     * 评价图片
     * @return HasMany
     */
    public function commentPics(): HasMany
    {
        return $this->hasMany(CommentPic::class, 'com_id', 'id');
    }

    /**
     * 获取 商品评价星数
     *
     * @return int
     */
    public function getGoodsStar(): int
    {
        return $this->getAttr('goods_star');
    }

    /**
     * 审核状态 查询范围
     *
     * @param Query $query
     * @param int $checked
     * @return void
     */
    public function scopeWhereByChecked(Query $query, int $checked = self::CHECKED_CHECKED): void
    {
        $this->where('checked', $checked);
    }

    /**
     * 默认评价星数
     *
     * @return float
     */
    protected static function defaultStar(): float
    {
        return (float)self::DEFAULT_STAR;
    }

    protected static function avgStarRound(float $avgStar): float
    {
        return round($avgStar, self::AVG_START_FORMAT_PRECISION);
    }
}
