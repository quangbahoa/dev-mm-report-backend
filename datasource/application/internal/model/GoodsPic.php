<?php
declare(strict_types=1);

namespace app\internal\model;

use think\db\Query;
use think\Model;

/**
 * 商品图片 基础类
 *
 * @property int $id
 * @property int $goods_id 商品ID
 * @property string $img_url 图片URL
 * @property int $sort 排序 升序 小的排序值靠前
 *
 * @method static Query|static sortBySort() 排序 查询范围
 * @see static::scopeSortBySort()
 */
class GoodsPic extends Model
{
    // 只读字段
    protected $readonly = ['id', 'goods_id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'       => 'integer',
        'goods_id' => 'integer', // 商品ID
        'img_url'  => 'string', // 图片URL
        'sort'     => 'integer', // 排序 升序 小的排序值靠前
    ];

    // /**
    //  * 排序 查询范围
    //  *
    //  * @param Query $query
    //  * @return void
    //  */
    // public function scopeSortBySort(Query $query): void
    // {
    //     $query->order('sort', 'asc')
    //         ->order('id', 'asc');
    // }
}