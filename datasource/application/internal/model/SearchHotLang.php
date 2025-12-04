<?php
declare(strict_types=1);

namespace app\internal\model;

use think\Model;

/**
 * 热门关键词语言详情 基础模型
 * @property-read int $id ID
 * @property-read int $search_hot_id 关键词id
 * @property-read int $lang_id 语言id
 * @property-read string $keyword_name 关键词
 */
class SearchHotLang extends Model
{
    // 只读字段
    protected $readonly = ['id', 'search_hot_id', 'lang_id'];
    // 字段类型或者格式转换
    protected $type = [
        'id'            => 'integer',
        'search_hot_id' => 'integer', // 关键词id
        'lang_id'       => 'integer', // 语言id
        'keyword_name'  => 'string',  // 关键词
    ];
}