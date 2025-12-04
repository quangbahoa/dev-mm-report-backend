<?php
declare(strict_types=1);

namespace app\internal\model;

use think\Model;
use think\model\relation\HasMany;

/**
 * 退换种类 基础模型
 * @property-read int $id
 * @property-read string $cate_name 种类名称
 * @property-read string $desc 描述
 * @property-read int $fh_type 是否需要平台发货 0：不需要  1：需要
 * @property-read int $tui_type 是否需要用户退货 0：不需要  1：需要
 * @property-read int $zcfh_type 是否需要平台再次发货 0：不需要 1：需要
 * @property-read int $sort 排序 升序排序
 * @property-read int $is_show 显示 0：隐藏  1：显示
 *
 * @property-read Thmess[] $thmesses 退货原因信息
 */
class Thcate extends Model
{
    const RELATION_THMESSES = 'thmesses';

    const CATE_REFUND_ONLY_ID    = 1;
    const CATE_REFUND_AND_RETURN = 2;

    const FH_TYPE_NO_NEED = 0;
    const FH_TYPE_NEED    = 1;

    const TUI_TYPE_NO_NEED = 0;
    const TUI_TYPE_NEED    = 1;

    const ZCFH_TYPE_NO_NEED = 0;
    const ZCFH_TYPE_NEED    = 1;

    const IS_SHOW_FALSE = 0;
    const IS_SHOW_TRUE  = 1;

    // 只读字段
    protected $readonly = ['id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'        => 'integer',
        'cate_name' => 'string',
        'desc'      => 'string',
        'fh_type'   => 'integer',
        'tui_type'  => 'integer',
        'zcfh_type' => 'integer',
        'sort'      => 'integer',
        'is_show'   => 'integer',
    ];

    /**
     * 关联退货原因信息
     * @return HasMany
     */
    public function thmesses(): HasMany
    {
        return $this->hasMany(Thmess::class, 'cate_id', 'id');
    }
}