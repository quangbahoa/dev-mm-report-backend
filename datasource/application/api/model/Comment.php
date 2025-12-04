<?php

namespace app\api\model;

use app\internal\model\traits\NewModelQuery;
use think\Exception;

final class Comment extends \app\internal\model\Comment
{
    use NewModelQuery;

    /**
     * 获取 单个商品评价星数
     * @param int $goodsID
     * @return float
     */
    public static function getAvgGoodsStarByGoodsID(int $goodsID): float
    {
        $query = (new Comment)->whereByChecked()
            ->where('goods_id', $goodsID);

        // 如果没有评价，则返回默认值
        if ($query->value(1) === null) {
            return self::defaultStar();
        }

        $avgStar = (new Comment)->whereByChecked()
            ->where('goods_id', $goodsID)
            ->avg('goods_star');
        return self::avgStarRound($avgStar);
    }

    /**
     * 获取 多个商品评价星数
     *
     * @return array<int, float>
     */
    public static function fetchAvgGoodsStarsByGoodsIDS(int ...$goodsIDs): array
    {
        if (empty($goodsIDs)) {
            return [];
        }

        $avgStars = self::whereByChecked(self::CHECKED_CHECKED)
            ->whereIn('goods_id', $goodsIDs)
            ->group('goods_id')
            ->column('avg(goods_star)', 'goods_id');

        return array_reduce(
            $goodsIDs,
            function (array $carry, int $goodsID) use ($avgStars) {
                $carry[$goodsID] = isset($avgStars[$goodsID])
                    ? self::avgStarRound($avgStars[$goodsID])
                    : self::defaultStar();
                return $carry;
            },
            [],
        );
    }

    /**
     * 平均星数 格式化
     *
     * @param float|null $star
     * @return float
     */
    public static function avgStarFormat(float $star): string
    {
        return number_format($star, self::AVG_START_FORMAT_PRECISION);
    }


    // 旧


    public function getShopCommentList($shop_id, $offset, $pageSize)
    {
        $where = array('a.shop_id' => $shop_id, 'a.checked' => 1);
        return Comment::alias('a')->field('a.*,b.ordernumber,c.goods_name,c.thumb_url')
            ->join('sp_order b', 'a.order_id = b.id', 'left')
            ->join('sp_order_goods c', 'a.orgoods_id = c.id', 'left')
            ->where($where)
            ->order('time desc')
            ->limit($offset, $pageSize)
            ->select();
    }
}
