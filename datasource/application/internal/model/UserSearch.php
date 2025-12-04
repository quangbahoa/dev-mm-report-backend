<?php
declare(strict_types=1);

namespace app\internal\model;

use think\Model;

/**
 * 用户搜索记录 基础模型
 * @property-read int $id
 * @property-read int $uid 用户ID
 * @property-read string $keyword 搜索内容
 * @property-read int $total 总次数
 */
class UserSearch extends Model
{
    // 只读字段
    protected $readonly = ['id', 'uid', 'keyword'];

    // 字段类型或者格式转换
    protected $type = [
        'id'      => 'integer',
        'uid'     => 'integer', // 用户ID
        'keyword' => 'string',  // 搜索内容
        'total'   => 'integer', // 总次数
    ];
}