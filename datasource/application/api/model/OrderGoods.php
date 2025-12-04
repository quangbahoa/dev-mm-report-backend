<?php

namespace app\api\model;

use app\internal\model\GoodsSpecAttr;
use app\internal\model\traits\fetcher\IDFetcher;
use app\internal\model\traits\ModelName;

/**
 *
 */
class OrderGoods extends \app\internal\model\OrderGoods
{
    use ModelName, IDFetcher;

    /**
     * 设置商品信息
     *
     * @param GoodsSpecAttr|null $goodsSpecAttr
     * @param string $specAttrTitle
     * @param string $goodsName
     * @param string $specAttrThumbURL
     * @param int $supplierId
     * @param float $unitPrice
     * @param int $quantity
     * @return void
     */
    public function setGoodsInfo(?GoodsSpecAttr $goodsSpecAttr, string $specAttrTitle, string $goodsName, string $specAttrThumbURL, int $supplierId, float $unitPrice, int $quantity)
    {
        $this->setAttr('goods_attr_id', $goodsSpecAttr ? $goodsSpecAttr->toString(self::GOODS_ATTR_ID_SEPARATOR) : '');
        $this->setAttr('goods_attr_str', $specAttrTitle);
        $this->setAttr('goods_name', $goodsName);
        $this->setAttr('thumb_url', $specAttrThumbURL);
        $this->setAttr('supplier_id', $supplierId);
        $this->setAttr('price', $unitPrice);
        $this->setAttr('goods_num', $quantity);
    }

    // 旧
    public function order()
    {
        return $this->belongsTo('order', 'order_id', 'id');
    }

    /**
     * @description 获取用户已买商品数量
     * @param int $userId 用户ID
     * @param int $goodsId 商品ID
     * @param string $type 商品类型：seckill-秒杀，integral-积分换购，assemble-拼团，normal-普通商品
     */
    public function getUserOrderGoodsCount($userId, $goodsId, $type = "normal")
    {
        switch ($type) {
            case 'normal':
                $activityType = 0;
                break;
            case 'seckill':
                $activityType = 1;
                break;
            case 'integral':
                $activityType = 2;
                break;
            case 'assemble':
                $activityType = 3;
                break;
            default:
                $activityType = 0;
        }


        $count = $this->join('sp_order o', 'o.id = sp_order_goods.order_id')
            ->where('o.user_id', $userId)
            ->where('o.state', 1)
            ->where('goods_id', $goodsId)
            ->where('hd_type', $activityType)
            ->sum('goods_num');
        return $count;
    }

    // 获取订单商品
    public function getOrderGoods($orderId)
    {
        return $this->where('order_id', $orderId)->select();
    }


}