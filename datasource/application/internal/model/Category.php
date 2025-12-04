<?php
declare(strict_types=1);

namespace app\internal\model;


use think\db\Query;
use think\Model;
use think\model\relation\HasMany;

/**
 * 分类模型 基础类
 *
 * @property int id ID
 * @property int pid 上级id
 * @property string cate_name 分类名称
 * @property string|null cate_pic 分类图片
 * @property int is_show 是否显示 1显示,0不显示
 * @property int show_in_recommend 是否设为推荐分类
 * @property int sort 排序 升序 数值越小越靠前
 * @property CategoryLang[] category_langs 分类多语言
 *
 * @method Query|static sortByDefault() 默认排序 查询范围
 * @see static::scopeSortByDefault()
 */
class Category extends Model
{
    const RELATION_CATEGORY_LANGS = 'category_langs';

    const ROOT_ID = 0;

    const IS_SHOW_TRUE  = 1;
    const IS_SHOW_FALSE = 0;

    const SHOW_IN_RECOMMEND_FALSE = 0;
    const SHOW_IN_RECOMMEND_TRUE  = 1;

    // 只读字段
    protected $readonly = ['id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'                => 'integer',
        'pid'               => 'integer', // 父级id
        'cate_name'         => 'string',  // 分类名称
        'cate_pic'          => 'string',  // 分类图片
        'is_show'           => 'integer', // 1显示,0不显示
        'show_in_recommend' => 'integer', // 是否设为推荐分类
        'sort'              => 'integer'  // 排序 升序 数值越小越靠前
    ];


    const CATEGORY_LANGS_INDEX_KEY_LANG_ID = 'lang_id';
    /**
     * @var array<string, array<scalar, static>>
     */
    protected array $_categoryLangsIndices;

    /**
     * 关联 多语言
     *
     * @return HasMany
     */
    public function categoryLangs(): HasMany
    {
        return $this->hasMany(CategoryLang::class, 'cate_id', 'id');
    }

    /**
     * 默认排序 查询范围
     *
     * @param Query $query
     * @return void
     */
    public function scopeSortByDefault(Query $query)
    {
        $query->order('sort', 'asc')
            ->order('id', 'asc');
    }

    /**
     * 判断 是否有父级分类
     * @return bool
     */
    public function hasParent(): bool
    {
        return $this->getAttr('pid') !== self::ROOT_ID;
    }

    /**
     * 获取 多语言 分类名称
     * @param int $langID
     * @return string
     */
    public function getLangName(int $langID): string
    {
        $categoryLang = $this->getCategoryLangByLangID($langID);
        return $categoryLang && $categoryLang->cate_name ? $categoryLang->cate_name : $this->getAttr('cate_name');
    }

    /**
     * 判断 是否是根分类
     * @param int $categoryID
     * @return bool
     */
    public static function isRootID(int $categoryID): bool {
        return $categoryID === self::ROOT_ID;
    }

    /**
     * 获取 多语言
     *
     * @param int $langID
     * @return CategoryLang|null
     */
    protected function getCategoryLangByLangID(int $langID): ?CategoryLang
    {
        if (!isset($this->_categoryLangsIndices[self::CATEGORY_LANGS_INDEX_KEY_LANG_ID])) {
            $this->_categoryLangsIndices[self::CATEGORY_LANGS_INDEX_KEY_LANG_ID] = array_reduce(
                $this->getAttr('category_langs'),
                function (array $carry, CategoryLang $categoryLang) {
                    if (!isset($carry[$categoryLang->lang_id])) {
                        $carry[$categoryLang->lang_id] = $categoryLang;
                    }
                    return $carry;
                },
                []
            );
        }

        return $this->_categoryLangsIndices[self::CATEGORY_LANGS_INDEX_KEY_LANG_ID][$langID] ?? null;
    }
}
