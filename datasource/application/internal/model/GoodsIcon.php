<?php
declare(strict_types=1);

namespace app\internal\model;

use think\db\Query;
use think\Model;

/**
 * 产品icon图标 基础类
 *
 * @property int $id id
 *
 * @method static Query|static byStatusEnabled(bool $enabled = true) 是否可用 查询范围
 * @see static::scopeByStatusEnabled()
 */
class GoodsIcon extends Model
{
    const STATUS_ENABLED  = 1;
    const STATUS_DISABLED = 2;

    const TYPE_LEFT_TOP     = 1;
    const TYPE_LEFT_BOTTOM  = 2;
    const TYPE_RIGHT_TOP    = 3;
    const TYPE_RIGHT_BOTTOM = 4;
    const TYPE_TITLE_BEFORE = 5;
    const TYPE_PRICE_AFTER  = 6;
    const TYPE_PRICE_BEFORE = 7;

    // 只读字段
    protected $readonly = ['id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'     => 'integer',
        'img'    => 'string',
        'type'   => 'integer', // 位置:1:左上;2:左下;3:右上;4:右下;5:标题前;6:价格前;7:价格后;
        'status' => 'integer', // 状态:1:启用;2:禁用;
    ];

    /**
     * 获取 图标URL
     *
     * @return string
     */
    public function getIconURL(): string
    {
        return (string)$this->getAttr('img');
    }

    /**
     * 获取 位置
     * @return int
     */
    public function getPosition(): int
    {
        return (int)$this->getAttr('type');
    }

    /**
     * 状态可用 查询范围
     * @param Query $query
     * @param bool $enabled
     * @return void
     */
    public function scopeByStatusEnabled(Query $query, bool $enabled = true)
    {
        $query->where('status', $enabled ? '=' : '<>', self::STATUS_ENABLED);
    }
}