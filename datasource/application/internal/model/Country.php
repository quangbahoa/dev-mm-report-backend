<?php
declare(strict_types=1);

namespace app\internal\model;

use app\internal\model\traits\NewModelQuery;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\db\Query;
use think\exception\DbException;
use think\Model;
use think\model\relation\HasOne;

/**
 * 国家 基础模型
 * @property-read int $id
 * @property-read string $country_cname 国家中文名称
 * @property-read string $country_ename 英文名称
 * @property-read string $country_bname 本国名称
 * @property-read string $country_initials 首字母
 * @property-read string $country_code 国家代码
 * @property-read string $country_img 国旗
 * @property-read int $lang_id 默认语言ID
 * @property-read int $currency_id 默认货币ID
 * @property-read int $checked 是否关闭 0关闭，1开启
 * @property-read int $status 是否默认国家 1默认
 * @property-read string $create_time 创建时间
 *
 * @method static Query|static byChecked(bool $checked) 是否开启/关闭 查询范围
 * @see static::scopeByChecked()
 *
 * @method static Query|static orderByInitials(bool $checked) 首字母 排序 查询范围
 * @see static::scopeOrderByInitials()
 */
class Country extends Model
{
    use NewModelQuery;

    const RELATION_CURRENCY = 'currency';

    const CHECKED_OFF = 0;
    const CHECKED_ON  = 1;

    const STATUS_DEFAULT = 1;

    // 只读字段
    protected $readonly = ['id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'               => 'integer',
        'country_cname'    => 'string',   // 国家中文名称
        'country_ename'    => 'string',   // 英文名称
        'country_bname'    => 'string',   // 本国名称
        'country_initials' => 'string',   // 首字母
        'country_code'     => 'string',   // 国家代码
        'country_img'      => 'string',   // 国旗
        'lang_id'          => 'integer',  // 默认语言ID
        'currency_id'      => 'integer',  // 默认货币ID
        'checked'          => 'integer',  // 是否关闭 0关闭，1开启
        'status'           => 'integer',  // 是否默认国家 1默认
        'create_time'      => 'datetime', // 创建时间
    ];

    /**
     * 获取中文名称
     *
     * @return string
     */
    public function getChineseName(): string
    {
        return (string)$this->getAttr('country_cname');
    }

    /**
     * 获取英文名称
     *
     * @return string
     */
    public function getEnglishName(): string
    {
        return (string)$this->getAttr('country_ename');
    }

    /**
     * 获取本地名称
     *
     * @return string
     */
    public function getLocalName(): string
    {
        return (string)$this->getAttr('country_bname');
    }

    /**
     * 获取首字母
     *
     * @return string
     */
    public function getInitials(): string
    {
        return (string)$this->getAttr('country_initials');
    }

    /**
     * 获取国家代码
     *
     * @return string
     */
    public function getCountryCode(): string
    {
        return (string)$this->getAttr('country_code');
    }

    /**
     * 获取国旗
     *
     * @return string
     */
    public function getCountryImg(): string
    {
        return (string)$this->getAttr('country_img');
    }

    /**
     * @return int
     */
    public function getLangId(): int
    {
        return (int)$this->getAttr('lang_id');
    }

    /**
     * 获取 货币ID
     * @return int
     */
    public function getCurrencyID(): int
    {
        return (int)$this->getAttr('currency_id');
    }

    /**
     * 获取 货币名称
     *
     * @return string
     */
    public function getCurrencyName(): string
    {
        return $this->getCurrency() ? $this->getCurrency()->getName() : '';
    }

    /**
     * 获取 货币符号
     *
     * @return string
     */
    public function getCurrencySymbol(): string
    {
        return $this->getCurrency() ? $this->getCurrency()->getSymbol() : '';
    }

    /**
     * 获取 货币代码
     *
     * @return string
     */
    public function getCurrencyCode(): string
    {
        return $this->getCurrency() ? $this->getCurrency()->getCode() : '';
    }

    public function getCurrencyExchange(): string
    {
        return $this->getCurrency() ? $this->getCurrency()->getExchange() : '';
    }


    /**
     * 获取货币
     *
     * @return Currency|null
     */
    public function getCurrency(): ?Currency
    {
        return $this->getAttr('currency');
    }

    /**
     * 关联 货币
     * @return HasOne
     */
    public function currency(): HasOne
    {
        return $this->hasOne(Currency::class, 'id', 'currency_id');
    }

    /**
     * 是否开启/关闭 查询范围
     *
     * @param Query $query
     * @param bool $checked
     * @return void
     */
    public function scopeByChecked(Query $query, bool $checked)
    {
        $query->where('checked', $checked ? self::CHECKED_ON : self::CHECKED_OFF);
    }

    /**
     * 首字母 排序
     *
     * @param Query $query
     * @param bool $asc
     * @return void
     */
    public function scopeOrderByInitials(Query $query, bool $asc = true): void
    {
        $query->order('country_initials', $asc ? 'asc' : 'desc');
    }

    /**
     * 获取所有国家信息
     *
     * @return static[]
     * @throws DbException
     * @throws ModelNotFoundException
     * @throws DataNotFoundException
     */
    public static function fetchAll(): array
    {
        return static::all();
    }
}