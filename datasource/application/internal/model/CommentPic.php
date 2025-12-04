<?php
declare(strict_types=1);

namespace app\internal\model;

use think\Model;

/**
 * 商品评价图片 基础模型
 * @property-read int $id
 * @property int $com_id 评价ID
 * @property string $img_url 图片地址
 */
class CommentPic extends Model
{
    // 只读字段
    protected $readonly = ['id'];

    // 字段类型或者格式转换
    protected $type = [
        'id' => 'integer',
        'com_id' => 'integer',
        'img_url' => 'string',
    ];
}