<?php
declare(strict_types=1);

namespace app\shopapi\model;

use think\Model;

class ShopMcoinWithdraw extends Model
{
    /**
     * @var string
     */
    protected $table = 'sp_shop_mcoin_withdraws';

    // 是否需要自动写入时间戳 如果设置为字符串 则表示时间字段的类型
    protected $autoWriteTimestamp = 'datetime';
    // 定义时间戳字段名
    protected $createTime = 'created_at';
    protected $updateTime = false;

    // 字段类型或者格式转换
    protected $type = [
        'id'      => 'integer',
        'shop_id' => 'integer',
        'amount'  => 'integer',
    ];
}