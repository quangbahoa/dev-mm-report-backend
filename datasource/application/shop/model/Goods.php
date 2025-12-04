<?php

namespace app\shop\model;

use app\internal\model\traits\fetcher\IDFetcher;

class Goods extends \app\internal\model\Goods
{
    const PRICE_MAX_AMOUNT = 1000000000000;
    const WEIGHT_MAX       = 10000000;
    const TOTAL_MAX        = 1000000000;

    use IDFetcher;

    protected function initialize()
    {
        parent::initialize();

        $this->insert = array_merge($this->insert, [
            'leixing'      => self::LEIXING_MERCHANT,
            'checked'      => self::CHECKED_AUDITING,
            // 'shcate_id'    => 0,
            // 'market_price' => 0.00,
            // 'shop_price'   => 0.00,
            // 'cost_price'   => 0.00,
            // 'weight'       => 0.00,
        ]);
    }


    // 旧
    public function getGoodsInfoByGoodsId($goods_id)
    {
        $where = array('a.id' => $goods_id, 'a.onsale' => 1);
        return Goods::alias('a')->field('a.id,a.goods_name,a.thumb_url,a.shop_price,b.cate_name')
            ->join('sp_category b', 'a.cate_id = b.id', 'LEFT')
            ->where($where)
            ->find();
    }

    public function getGoodsInfo($goods_ids)
    {
        $where = array('id' => array('in', $goods_ids), 'onsale' => 1);
        return Goods::field('goods_name,shop_price')->where($where)->select();
    }

    public function getGoodsListByIds($goods_ids)
    {
        $where = array('a.id' => array('in', $goods_ids), 'a.onsale' => 1);
        return Goods::alias('a')->field('a.id,a.goods_name,a.thumb_url,a.shop_price,b.cate_name')
            ->join('sp_category b', 'a.cate_id = b.id', 'LEFT')
            ->where($where)
            ->select();
    }
}
