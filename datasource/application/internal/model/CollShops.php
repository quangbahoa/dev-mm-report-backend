<?php
declare(strict_types=1);

namespace app\internal\model;

use app\internal\model\Exceptions\ShopDuplicateFollowException;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\exception\DbException;
use think\Model;

/**
 * 店铺关注
 *
 * @property int $id ID
 * @property int $user_id 用户ID
 * @property int $shop_id 店铺ID
 */
class CollShops extends Model
{
    // 只读字段
    protected $readonly = ['id', 'user_id', 'shop_id'];

    // 是否需要自动写入时间戳 如果设置为字符串 则表示时间字段的类型
    protected $autoWriteTimestamp = true;

    // 创建时间字段
    protected $createTime = 'addtime';

    // 更新时间字段
    protected $updateTime = false;

    // 字段类型或者格式转换
    protected $type = [
        'id'      => 'integer',
        'user_id' => 'integer', // 用户ID
        'shop_id' => 'integer', // 店铺ID
        'addtime' => 'integer', // 收藏时间
    ];
}