<?php
declare(strict_types=1);

namespace app\promotion\model\record;

use think\Model;

final class MemberRegistered extends Model
{
    // 设置当前模型对应的完整数据表名称
    protected $table = 'sp_promotion_record_member_registereds';

    // 是否需要自动写入时间戳 如果设置为字符串 则表示时间字段的类型
    protected $autoWriteTimestamp = 'datetime';
    // 定义时间戳字段名
    protected $createTime = 'created_at';
    protected $updateTime = false;
}