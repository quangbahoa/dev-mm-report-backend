<?php
declare(strict_types=1);

namespace app\internal\model;

use app\internal\model\traits\ModelName;
use think\db\Query;
use think\Model;

/**
 * 商家入驻审核时的经营类目 基础模型
 *
 * @property-read int $id
 * @property-read int $shop_id 商家id
 * @property-read int $cate_id 经营类目id
 * @property-read int $checked 审核状态 0:待审核 1:已审核 2:已拒绝
 * @property-read int $apply_time 申请时间
 * @property-read int $checked_time 审核时间
 * @property-read string $refuse 拒绝原因
 *
 * @method Query|static whereByCheckedPassed() 已审核通过的 查询范围
 * @see self::scopeWhereByCheckedPassed()
 */
class ManageCate extends Model
{
    const CHECKED_PENDING = 0; // 待审核
    const CHECKED_PASSED  = 1; // 已审核
    const CHECKED_REFUSED = 2; // 已拒绝

    // 新增自动完成列表
    protected $insert = [
        'checked' => self::CHECKED_PENDING,
        'apply_time' => 0,
        'checked_time' => 0,
        'refuse' => '',
    ];

    // 只读字段
    protected $readonly = ['id', 'shop_id', 'cate_id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'           => 'integer', // 主键ID
        'shop_id'      => 'integer', // 商家ID
        'cate_id'      => 'integer', // 经营类目ID
        'checked'      => 'integer', // 审核状态 0:待审核 1:已审核 2:已拒绝
        'apply_time'   => 'integer', // 申请时间
        'checked_time' => 'integer', // 审核时间
        'refuse'       => 'string',  // 拒绝原因
    ];

    /**
     * 已审核通过的 查询范围
     *
     * @param Query $query
     */
    public function scopeWhereByCheckedPassed(Query $query)
    {
        $query->where('checked', self::CHECKED_PASSED);
    }
}