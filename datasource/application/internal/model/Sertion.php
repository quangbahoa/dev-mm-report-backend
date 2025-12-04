<?php
declare(strict_types=1);

namespace app\internal\model;

use app\internal\model\traits\fetcher\IDFetcher;
use think\db\Query;
use think\Model;

/**
 * 服务配置 基础类
 *
 * @property int $id
 *
 * @method static Query|static sortBySort() 排序 查询范围
 * @use static::scopeSortBySort()
 *
 * @method static Query|static byShow(bool $isShow= true) 是否展示 查询范围
 * @use static::scopeByShow()
 *
 * @package app\api\model
 */
class Sertion extends Model
{
    use IDFetcher;

    const IS_SHOW_FALSE = 0;
    const IS_SHOW_TRUE  = 1;

    // 只读字段
    protected $readonly = ['id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'         => 'integer',
        'ser_name'   => 'string',  // 服务名称
        'ser_remark' => 'string',  // 服务说明
        'is_show'    => 'integer', // 0:不显示 1:显示
        'sort'       => 'integer'  // 排序 升序 小的排序值靠前
    ];

    /**
     * 判断 是否显示
     * @return bool
     */
    public function isShow(): bool
    {
        return (int)$this->getAttr('is_show') === self::IS_SHOW_TRUE;
    }

    /**
     * 获取 服务名称
     * @return string
     */
    public function getServerName(): string
    {
        return (string)$this->getAttr('ser_name');
    }

    /**
     * 服务说明
     *
     * @return string
     */
    public function getServerRemark(): string
    {
        return (string)$this->getAttr('ser_remark');
    }

    /**
     * 是否显示 查询范围
     *
     * @param Query $query
     * @param bool $isShow
     * @return void
     */
    public function scopeByShow(Query $query, bool $isShow = true): void
    {
        $query->where('is_show', $isShow ? '=' : '<>', self::IS_SHOW_TRUE);
    }

    /**
     * 排序 查询范围
     *
     * @param Query $query
     * @return void
     */
    public function scopeSortBySort(Query $query): void
    {
        $query->order('sort', 'asc')
            ->order('id', 'asc');
    }
}
