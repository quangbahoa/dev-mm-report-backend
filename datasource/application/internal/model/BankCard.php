<?php
declare(strict_types=1);

namespace app\internal\model;

use app\internal\model\traits\fetcher\IDFetcher;
use think\Model;

/**
 * 用户银行卡 基础模型
 * @property-read int $id
 * @property-read int $user_id
 * @property-read int $bank_id
 * @property-read string $card_number
 * @property-read string $bank_name
 * @property-read string $name
 * @property-read string $create_time
 */
class BankCard extends Model
{
    use IDFetcher;

    // 只读字段
    protected $readonly = ['id'];

    // 是否需要自动写入时间戳 如果设置为字符串 则表示时间字段的类型
    protected $autoWriteTimestamp = true;

    // 更新时间字段
    protected $updateTime = false;

    // 字段类型或者格式转换
    protected $type = [
        'id'          => 'integer',
        'user_id'     => 'integer',
        'bank_id'     => 'integer',
        'bank_name'   => 'string',
        'card_number' => 'string',
        'name'        => 'string',
        'create_time' => 'timestamp',
    ];
}