<?php
declare(strict_types=1);

namespace app\internal\model;

use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\exception\DbException;
use think\Model;

/**
 * 物流公司信息 基础模型
 * @property int $id
 * @property string $log_name 物流公司名称
 * @property string $kdniao_code 快递鸟编码
 * @property string $telephone 联系电话
 * @property int $sort 排序
 * @property int $is_show 是否显示 1:显示 0:不显示
 */
class Logistics extends Model
{
    // 只读字段
    protected $readonly = ['id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'          => 'integer', // ID
        'log_name'    => 'string',  // 物流公司名称
        'kdniao_code' => 'string',  // 快递鸟编码
        'telephone'   => 'string',  // 联系电话
        'sort'        => 'integer', // 排序
        'is_show'     => 'integer', // 是否显示 1:显示 0:不显示
    ];

    /**
     * @throws ModelNotFoundException
     * @throws DbException
     * @throws DataNotFoundException
     */
    public static function fetchByLogName(string $logName): self
    {
        return (new Logistics)->where('log_name', $logName)->find();
    }
}