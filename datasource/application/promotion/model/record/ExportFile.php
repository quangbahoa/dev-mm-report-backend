<?php
declare(strict_types=1);

namespace app\promotion\model\record;

use think\Model;

/**
 * @property string $file
 * @property string $ended_at
 */
final class ExportFile extends Model
{
    const RECORD_TYPE_MEMBER_REGISTERED = 'member_registered';

    // 设置当前模型对应的完整数据表名称
    protected $table = 'sp_promotion_record_export_files';

    // 是否需要自动写入时间戳 如果设置为字符串 则表示时间字段的类型
    protected $autoWriteTimestamp = 'datetime';
    // 定义时间戳字段名
    protected $createTime = 'created_at';
    protected $updateTime = false;

    // 字段类型或者格式转换
    protected $type = [
        'id'             => 'integer',
        'record_type'    => 'string',
        'file'           => 'string',
        'period_of_time' => 'string',
        'started_at'     => 'datetime',
        'ended_at'       => 'datetime',
    ];
}