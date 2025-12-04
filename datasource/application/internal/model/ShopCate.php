<?php
declare(strict_types=1);

namespace app\internal\model;

use think\db\Query;
use think\Model;

/**
 * 分类模型 基础类
 *
 * @property int id ID
 * @property int shop_id 店铺ID
 * @property int pid 上级id
 * @property int is_show 是否显示 1显示,0不显示
 * @property string cate_name 分类名称
 * @property string|null cate_pic 分类图片
 * @property int sort 排序 升序 数值越小越靠前
 *
 * @method Query|static whereByShow() 显示 查询范围
 * @see static::scopeWhereByShow()
 *
 * @method Query|static sortByDefault() 默认排序 查询范围
 * @see static::scopeSortByDefault()
 */
class ShopCate extends Model
{
    // 根分类ID
    const ROOT_ID = 0;

    // 最大分类等级, 0 表示无限制
    const MAX_LEVEL = 2;

    const IS_SHOW_FALSE = 0;
    const IS_SHOW_TURE  = 1;

    // 只读字段
    protected $readonly = ['id', 'shop_id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'        => 'integer',
        'shop_id'   => 'integer', // 店铺ID
        'is_show'   => 'integer', // 1显示,0不显示
        'pid'       => 'integer', // 父级id
        'cate_name' => 'string',  // 分类名称
        'cate_pic'  => 'string',  // 分类图片
        'sort'      => 'integer', // 排序 升序 数值越小越靠前
    ];

    /**
     * 显示 查询范围
     *
     * @param Query $query
     * @return void
     */
    public function scopeWhereByShow(Query $query): void
    {
        $query->where('is_show', self::IS_SHOW_TURE);
    }

    /**
     * 默认排序 查询范围
     *
     * @param Query $query
     * @return void
     */
    public function scopeSortByDefault(Query $query)
    {
        $query->order('sort', 'asc')
            ->order('id', 'asc');
    }

    /**
     * 获取 分类列表
     *
     * @param int $shopID
     * @return array
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public static function fetchListByShop(int $shopID): array
    {
        return (new static)
            ->where('shop_id', $shopID)
            ->sortByDefault()
            ->select();
    }
}
