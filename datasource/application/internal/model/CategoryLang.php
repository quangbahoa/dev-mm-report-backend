<?php
declare(strict_types=1);

namespace app\internal\model;

use think\Model;

/**
 * 分类多语言 基础类
 *
 * @property-read int id ID
 * @property-read int cate_id 分类id
 * @property-read int lang_id 语言id
 * @property-read string cate_name 分类名称
 */
class CategoryLang extends Model
{
    // 只读字段
    protected $readonly = ['id', 'cate_id', 'lang_id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'        => 'integer',
        'cate_id'   => 'integer', // 分类id
        'lang_id'   => 'integer', // 语言id
        'cate_name' => 'string'   // 分类名称
    ];
}