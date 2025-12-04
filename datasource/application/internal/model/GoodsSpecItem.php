<?php

namespace app\internal\model;

use think\Model;

/**
 * 商品规格项 基础类
 *
 * @property-read int $id
 * @property-read int $spec_id 规格id
 * @property-read string $title 规格项标题
 * @property-read string $thumb 规格项缩略图
 * @property-read int $sort 排序 升序 小的排序值靠前
 */
class GoodsSpecItem extends Model
{
    // 只读字段
    protected $readonly = ['id', 'spec_id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'      => 'integer',
        'spec_id' => 'integer', // 规格id
        'title'   => 'string',  // 规格项标题
        'thumb'   => 'string',  // 规格项缩略图
        'sort'    => 'integer', // 排序 升序 小的排序值靠前
    ];
}
