<?php
declare(strict_types=1);

namespace app\internal\model\traits\scopes;

use app\internal\model\Shops;
use think\db\Query;

/**
 * 店铺 查询范围
 * @phpstan-require-extends Shops
 *
 * @method Query|static whereByOpened() 营业中 查询范围
 * @use static::scopeWhereByOpened()
 *
 * @method Query|static whereByShopNameMatch(array $keywords) 营业中 查询范围
 * @use static::scopeWhereByShopNameMatch()
 */
trait ShopsScope
{
    /**
     * 店铺营业中 查询范围
     *
     * @param Query $query
     * @return void
     */
    public function scopeWhereByOpened(Query $query): void
    {
        $currentDate = new \DateTimeImmutable();

        $query->where('open_status', self::OPEN_STATUS_TRUE)
            ->where('normal', self::NORMAL_TRUE);
    }

    /**
     * 匹配店铺名称 关键字 查询范围
     *
     * @param Query $query
     * @param string[] $keywords
     * @return void
     */
    public function scopeWhereByShopNameMatch(Query $query, array $keywords)
    {
        $keywords = array_reduce($keywords, function (array $carry, string $keyword) {
            // 过滤掉 MySQL 特殊字符
            // 使用转译 addcslashes($keyword, '\+\-><\(\)~*:""&\|!') . '*';
            $keyword = trim(preg_replace('/[\+\-><\(\)~*:""&\|!]/', '', $keyword));
            if (!empty($keyword)) {
                $carry[] = "+{$keyword}*";
            }
            return $carry;
        }, []);

        if (!empty($keywords)) {
            $query->where('MATCH(shop_name) AGAINST(:keywords IN BOOLEAN MODE)', ['keywords' => implode(' ', $keywords)]);
        }
    }
}