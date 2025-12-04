<?php
declare(strict_types=1);

namespace app\internal\model;

use think\Model;
use think\model\relation\HasMany;

/**
 * 热门搜索 基础模型
 * @property-read int $id ID
 * @property-read string $keyword 关键词
 * @property-read int $sort 排序 数值越大越靠前
 * @property-read int $not_display 不显示 0显示，1不显示
 * @property-read string $created_at 创建时间
 * @property-read string $updated_at 更新时间
 */
class SearchHot extends Model
{
    const RELATION_SEARCH_HOT_LANGS = 'search_hot_langs';

    // 显示状态
    const NOT_DISPLAY_FALSE = 0;
    const NOT_DISPLAY_TRUE  = 1;

    // 只读字段
    protected $readonly = ['id', 'uid', 'keyword'];

    // 是否需要自动写入时间戳 如果设置为字符串 则表示时间字段的类型
    protected $autoWriteTimestamp = 'datetime';

    // 创建时间字段
    protected $createTime = 'created_at';

    // 更新时间字段
    protected $updateTime = 'updated_at';

    // 字段类型或者格式转换
    protected $type = [
        'id'          => 'integer',
        'keyword'     => 'string',   // 关键词
        'sort'        => 'integer',  // 排序 数值越大越靠前
        'not_display' => 'integer',  // 不显示 0显示，1不显示
        'created_at'  => 'datetime', // 创建时间
        'updated_at'  => 'datetime', // 更新时间
    ];

    /**
     * 获取 多语言 关键词
     * @param int|null $langID
     * @return array|bool|float|int|mixed|object|\stdClass|null
     */
    public function getLangKeyword(?int $langID = null)
    {
        if (!$langID) {
            return $this->getAttr('keyword');
        }

        $searchHotLang = $this->getSearchHostLangByLangID($langID);
        return $searchHotLang && $searchHotLang->keyword_name ? $searchHotLang->keyword_name : $this->getAttr('keyword');
    }

    /**
     * 根据语言ID获取搜索多语言
     * @param int $langID
     * @return SearchHotLang|null
     */
    public function getSearchHostLangByLangID(int $langID): ?SearchHotLang
    {
        $searchHotLangs = array_combine(
            array_column($this->getAttr(self::RELATION_SEARCH_HOT_LANGS), 'lang_id'),
            $this->getAttr(self::RELATION_SEARCH_HOT_LANGS)
        );

        return $searchHotLangs[$langID] ?? null;
    }

    /**
     * 关联搜索多语言
     * @return HasMany
     */
    public function searchHotLangs(): HasMany
    {
        return $this->hasMany(SearchHotLang::class, 'search_hot_id', 'id');
    }
}