<?php

namespace app\api\model;

use app\internal\model\traits\fetcher\IDFetcher;
use think\db\Query;

/**
 * Class Goods 基础类
 *
 * @method Query|static whereByGoodsAvailable() 获取可用商品 查询范围
 * @see static::scopeWhereByGoodsAvailable()
 *
 * @method Query|static whereByPriceBetween(?float $minPrice, ?float $maxPrice) 获取商品价格区间 查询范围
 * @see static::scopeWhereByPriceBetween()
 */
final class Goods extends \app\internal\model\Goods
{
    use IDFetcher;
    // /**
    //  * 可用商品 查询范围
    //  *
    //  * @param Query $query
    //  * @return void
    //  */
    // public function scopeWhereByGoodsAvailable(Query $query): void
    // {
    //     $alias = self::modelName();
    //     $query->alias($alias)->where(function (Query $query) use ($alias) {
    //         $query->whereExists(
    //             (new GoodsShop())
    //                 ->fetchSql()
    //                 ->whereByAvailable()
    //                 ->whereExp('goods_id', " = `{$alias}`.`id`")
    //                 ->column('1')
    //         );
    //     });
    // }
    //
    // /**
    //  * 商品价格区间 查询范围
    //  *
    //  * @param Query $query
    //  * @param float|null $minPrice
    //  * @param float|null $maxPrice
    //  * @return void
    //  */
    // public function scopeWhereByPriceBetween(Query $query, ?float $minPrice, ?float $maxPrice): void
    // {
    //     $alias = self::modelName();
    //     $query->alias($alias)->where(function (Query $query) use ($alias, $minPrice, $maxPrice) {
    //         $query->whereExists(
    //             (new GoodsShop())
    //                 ->fetchSql()
    //                 ->whereByDisplayPriceBetween($minPrice, $maxPrice)
    //                 ->whereExp('goods_id', " = `{$alias}`.`id`")
    //                 ->column('1')
    //         );
    //     });
    // }


    // public function scopeSortByLowestPrice(Query  $query, bool $asc = true, bool $available = false) {
    //     $goodsShopLowestPricesSQL = (function() use($available) {
    //         $goodsShopSQL = (new GoodsShop)
    //             ->fetchSql()
    //             ->whereByMultipleOption(false)
    //             ->column('`goods_id`, MIN(`price`) as `price`');
    //
    //         $goodsOptionShopSQL = (function() {
    //             $alias = GoodsOptionShop::modelName();
    //             return (new GoodsOptionShop)
    //                 ->fetchSql()
    //                 ->alias($alias)
    //                 ->whereExists(
    //                     (new GoodsShop)
    //                         ->fetchSql()
    //                         ->whereByMultipleOption(true)
    //                         ->whereExp("id", "= `{$alias}`.`goods_shop_id`")
    //                         ->column('1')
    //                 )
    //                 ->group('`{$alias}`.`goods_id`')
    //                 ->column('`{$alias}`.`goods_id`, MIN(`price`) as `price`');
    //         })();
    //
    //         Db::table("({$goodsOptionShopSQL} UNION ALL {$goodsShopSQL})")->alias('goods_shop_prices')->buildSql();
    //     })();
    //
    //     $query->join($goodsShopLowestPricesSQL, '`goods_shop_prices`.', 'LEFT')
    // }



//     private $cateIdArr;
//     private $defaultWeight = 3;
//     /*
//      * 获取标签（新品、热销）商品列表
//      * @param $tag string 新品：is_new 热销：is_hot 包邮：is_send_free 推荐：is_recommend
//      * @param $num int 记录条数
//      * */
//     public function getTagGoods($tag, $num)
//     {
//         $tags = ['is_new', 'is_hot', 'is_send_free', 'is_recommend'];
//         if (!in_array($tag, $tags)) {
//             $tag = 'is_new';
//         }
//         return Db::name('goods')
//             ->field('id,id as goods_id,thumb_url,goods_name,shop_price,sale_num+sale_virtual as sale_num')
//             ->where([$tag => 1, 'checked' => 1, 'is_recycle' => 0, 'onsale' => 1])
//             ->order('id DESC')
//             ->limit($num)
//             ->select();
//     }
//
//     public function getGoodsListByIds($goods_ids)
//     {
//         $where = array('id' => array('in', $goods_ids), 'onsale' => 1);
//         return $this->field('id goods_id,goods_name,shop_price,thumb_url goods_img')->where($where)->select();
//     }
//
//     public function getIntegralGoodsList($offset, $pageSize)
//     {
//         $where = array('a.checked' => 1, 'a.is_show' => 1, 'b.onsale' => 1, 'b.checked' => 1, 'b.is_recycle' => 0);
//         return db('integral_shop')->field('a.goods_id,a.price shop_price,a.integral,a.goods_attr,b.goods_name,b.thumb_url goods_img')->alias('a')->join('goods b', 'a.goods_id = b.id')->where($where)->limit($offset, $pageSize)->select();
//     }
//
//     /**
//      * @description 获取商品总库存
//      * @param int $goodsId 商品ID
//      * @param string $type 商品类型：seckill-秒杀，integral-积分，assemble-拼团，normal-普通商品
//      */
//     public function getGoodsStock($goodsId, $type = 'normal')
//     {
//         $goods = $this::get($goodsId);
//         switch ($type) {
//             case 'normal':
//                 $stock = $this->where('id', $goodsId)->value('total');
//                 break;
//             case 'seckill':
//                 if ($goods['hasoption']) {
//                     $goodsOptionModel = new GoodsOption();
//                     $stock = $goodsOptionModel->where(['goods_id' => $goodsId, 'is_seckill' => 1])->sum('seckill_stock');
//                 } else {
//                     $seckillModel = new Seckill();
//                     $seckillStock = $seckillModel->where('goods_id', $goodsId)
//                         ->where('checked', 1)
//                         ->where('is_show', 1)
//                         ->where('start_time', 'elt', time())
//                         ->where('end_time', 'gt', time())
//                         ->order('id asc')
//                         ->value('stock');
//                     $stock = intval($seckillStock);
//                 }
//                 break;
//             case 'integral':
//                 if ($goods['hasoption']) {
//                     $goodsOptionModel = new GoodsOption();
//                     $stock = $goodsOptionModel->where(['goods_id' => $goodsId, 'is_integral' => 1])->sum('integral_stock');
//                 } else {
//                     $integralShopModel = new IntegralShop();
//                     $integralStock = $integralShopModel->where('goods_id', $goodsId)
//                         ->where('checked', 1)
//                         ->where('is_show', 1)
//                         ->order('id asc')
//                         ->value('stock');
//                     $stock = intval($integralStock);
//                 }
//                 break;
//             case 'assemble':
//                 if ($goods['hasoption']) {
//                     $goodsOptionModel = new GoodsOption();
//                     $stock = $goodsOptionModel->where(['goods_id' => $goodsId, 'is_assemble' => 1])->sum('assemble_stock');
//                 } else {
//                     $assembleModel = new Assemble();
//                     $assembleStock = $assembleModel->where('goods_id', $goodsId)
//                         ->where('checked', 1)
//                         ->where('is_show', 1)
//                         ->where('start_time', 'elt', time())
//                         ->where('end_time', 'gt', time())
//                         ->order('id asc')
//                         ->value('stock');
//                     $stock = intval($assembleStock);
//                 }
//                 break;
//             default:
//                 $stock = 0;
//         }
//         return $stock;
//     }
//
//
//     /**
//      * @description 获取商品规格库存
//      * @param int $goodsId 商品ID
//      * @param string $type 商品类型：seckill-秒杀，integral-积分，assemble-拼团，normal-普通商品
//      * @param string $specItemIdStr 商品规格组合
//      */
    public function getGoodsOptionStock($goodsId, $specItemIdStr = '', $shop_id = 0, $type = 'normal')
    {
        $goods            = $this::get($goodsId);
        $goodsOptionModel = new GoodsOption();
        switch ($type) {
            case 'normal':
                $option_id = 0;
                if ($goods['hasoption']) {
                    // $stock = $goodsOptionModel->where(['goods_id' => $goodsId, 'specs' => $specItemIdStr])->value('stock');
                    $goodsOption = $goodsOptionModel->getGoodsOption($goodsId, $specItemIdStr);
                    $stock       = $goodsOption !== null ? (int)$goodsOption['stock'] : 0;
                    $option_id   = $goodsOption['id'];
                    unset($goodsOption);
                } else {
                    $stock = $this->where('id', $goodsId)->value('total');
                }

                //加上囤货可用库存
                // $shop_stock = GoodsService::getAvailableShopStock($shop_id, $goodsId, $option_id);
                // $stock += $shop_stock;
                break;
            case 'seckill':
                if ($goods['hasoption']) {
                    // $stock = $goodsOptionModel->where(['goods_id' => $goodsId, 'is_seckill' => 1, 'specs' => $specItemIdStr])->value('seckill_stock');
                    $goodsOption = $goodsOptionModel->getGoodsOption($goodsId, $specItemIdStr, ['is_seckill' => 1]);
                    $stock       = $goodsOption !== null ? (int)$goodsOption['seckill_stock'] : 0;
                    unset($goodsOption);
                } else {
                    $seckillModel = new Seckill();
                    $seckillStock = $seckillModel->where('goods_id', $goodsId)
                        ->where('checked', 1)
                        ->where('is_show', 1)
                        ->where('start_time', 'elt', time())
                        ->where('end_time', 'gt', time())
                        ->order('id asc')
                        ->value('stock');
                    $stock        = intval($seckillStock);
                }
                break;
            case 'integral':
                if ($goods['hasoption']) {
                    // $stock = $goodsOptionModel->where(['goods_id' => $goodsId, 'is_integral' => 1, 'specs' => $specItemIdStr])->value('is_integral');
                    $goodsOption = $goodsOptionModel->getGoodsOption($goodsId, $specItemIdStr, ['is_integral' => 1]);
                    $stock       = $goodsOption !== null ? (int)$goodsOption['integral_stock'] : 0;
                    unset($goodsOption);
                } else {
                    $integralShopModel = new IntegralShop();
                    $integralStock     = $integralShopModel->where('goods_id', $goodsId)
                        ->where('checked', 1)
                        ->where('is_show', 1)
                        ->order('id asc')
                        ->value('stock');
                    $stock             = intval($integralStock);
                }
                break;
            case 'assemble':
                if ($goods['hasoption']) {
                    // $stock = $goodsOptionModel->where(['goods_id' => $goodsId, 'is_assemble' => 1, 'specs' => $specItemIdStr])->value('assemble_stock');
                    $goodsOption = $goodsOptionModel->getGoodsOption($goodsId, $specItemIdStr, ['is_assemble' => 1]);
                    $stock       = $goodsOption !== null ? (int)$goodsOption['assemble_stock'] : 0;
                    unset($goodsOption);
                } else {
                    $assembleModel = new Assemble();
                    $assembleStock = $assembleModel->where('goods_id', $goodsId)
                        ->where('checked', 1)
                        ->where('is_show', 1)
                        ->where('start_time', 'elt', time())
                        ->where('end_time', 'gt', time())
                        ->order('id asc')
                        ->value('stock');
                    $stock         = intval($assembleStock);
                }
                break;
            default:
                $stock = 0;
        }
        if (!$stock) {
            $stock = 0;
        }
        return $stock;
    }
//
//     /**
//      * @description 获取商品规格价格
//      * @param int $goodsId 商品ID
//      * @param string $type 商品类型：seckill-秒杀，integral-积分，assemble-拼团，normal-普通商品
//      * @param string $specItemIdStr 商品规格组合
//      */
//     public function getGoodsOptionPrice($goodsId, $specItemIdStr = '', $type = 'normal')
//     {
//         $goods = $this::get($goodsId);
//         $goodsOptionModel = new GoodsOption();
//         switch ($type) {
//             case 'normal':
//                 if ($goods['hasoption']) {
//                     // $price = $goodsOptionModel->where(['goods_id' => $goodsId, 'specs' => $specItemIdStr])->value('shop_price');
//                     $goodsOption = $goodsOptionModel->getGoodsOption($goodsId, $specItemIdStr);
//                     $price = $goodsOption !== null ? $goodsOption['shop_price'] : 0;
//                     unset($goodsOption);
//                 } else {
//                     $price = $this->where('id', $goodsId)->value('shop_price');
//                 }
//                 break;
//             case 'seckill':
//                 if ($goods['hasoption']) {
//                     // $price = $goodsOptionModel->where(['goods_id' => $goodsId, 'is_seckill' => 1, 'specs' => $specItemIdStr])->value('seckill_price');
//                     $goodsOption = $goodsOptionModel->getGoodsOption($goodsId, $specItemIdStr, ['is_seckill' => 1]);
//                     $price = $goodsOption !== null ? $goodsOption['seckill_price'] : 0;
//                     unset($goodsOption);
//                 } else {
//                     $seckillModel = new Seckill();
//                     $seckillPrice = $seckillModel->where('goods_id', $goodsId)
//                         ->where('checked', 1)
//                         ->where('is_show', 1)
//                         ->where('start_time', 'elt', time())
//                         ->where('end_time', 'gt', time())
//                         ->order('id asc')
//                         ->value('price');
//                     $price = $seckillPrice;
//                 }
//                 break;
//             case 'integral':
//                 if ($goods['hasoption']) {
//                     // $price = $goodsOptionModel->field('integral_price price,integral')->where(['goods_id' => $goodsId, 'is_integral' => 1, 'specs' => $specItemIdStr])->find();
//                     $goodsOption = $goodsOptionModel->getGoodsOption($goodsId, $specItemIdStr, ['is_integral' => 1]);
//                     $price = $goodsOption !== null ?
//                         [
//                             'price' => $goodsOption['integral_price'],
//                             'integral' => $goodsOption['integral']
//                         ]
//                         : null;
//                     unset($goodsOption);
//                 } else {
//                     $integralShopModel = new IntegralShop();
//                     $integralPrice = $integralShopModel->where('goods_id', $goodsId)
//                         ->field('price,integral')
//                         ->where('checked', 1)
//                         ->where('is_show', 1)
//                         ->order('id asc')
//                         ->find();
//                     $price = $integralPrice;
//                 }
//                 break;
//             case 'assemble':
//                 if ($goods['hasoption']) {
//                     // $price = $goodsOptionModel->where(['goods_id' => $goodsId, 'is_assemble' => 1, 'specs' => $specItemIdStr])->value('assemble_price');
//                     $goodsOption = $goodsOptionModel->getGoodsOption($goodsId, $specItemIdStr, ['is_assemble' => 1]);
//                     $price = $goodsOption !== null ? $goodsOption['assemble_price'] : 0;
//                     unset($goodsOption);
//                 } else {
//                     $assembleModel = new Assemble();
//                     $assemblePrice = $assembleModel->where('goods_id', $goodsId)
//                         ->where('checked', 1)
//                         ->where('is_show', 1)
//                         ->where('start_time', 'elt', time())
//                         ->where('end_time', 'gt', time())
//                         ->order('id asc')
//                         ->value('price');
//                     $price = $assemblePrice;
//                 }
//                 break;
//             default:
//                 $price = 0;
//         }
//         if (!$price) {
//             $price = 0;
//         }
//         return $price;
//     }
//
//     /**
//      * @description 获取商品规格重量
//      * @param int $goodsId 商品ID
//      * @param string $type 商品类型：seckill-秒杀，integral-积分，assemble-拼团，normal-普通商品
//      * @param string $specItemIdStr 商品规格组合
//      */
//     public function getGoodsOptionWeight($goodsId, $specItemIdStr = '', $type = 'normal')
//     {
//         $goods = $this::get($goodsId);
//         $goodsOptionModel = new GoodsOption();
//
//         if ($goods['hasoption']) {
//             switch ($type) {
//                 case 'normal':
//                     $where = '';
//                     break;
//                 case 'seckill':
//                     $where['is_seckill'] = 1;
//                     break;
//                 case 'integral':
//                     $where['is_integral'] = 1;
//                     break;
//                 case 'assemble':
//                     $where['is_assemble'] = 1;
//                     break;
//                 default:
//                     $price = 0;
//             }
//             // $weight = $goodsOptionModel->where(['goods_id' => $goodsId, 'specs' => $specItemIdStr])->where($where)->value('weight');
//             $goodsOption = $goodsOptionModel->getGoodsOption($goodsId, $specItemIdStr, isset($where) && $where !== '' ? $where : []);
//             $weight = $goodsOption !== null ? $goodsOption['weight'] : 0;
//             unset($goodsOption);
//         } else {
//             $weight = $this->where('id', $goodsId)->value('weight');
//         }
//         if (!$weight) {
//             $weight = 0;
//         }
//         return $weight;
//     }
//
//     /**
//      * @description 获取商品显示价格
//      * @param int $goodsId 商品ID
//      * @param string $type 商品类型：seckill-秒杀，integral-积分，assemble-拼团，normal-普通商品
//      * @param string $position 位置：detail-详情页，list-列表页
//      */
//     public function getGoodsShowPrice($goodsId, $type = 'normal', $position = "detail")
//     {
//         $goods = $this::get($goodsId);
//         switch ($type) {
//             case 'normal':
//                 if ($goods->min_price != $goods->max_price && $position == 'detail') {
//                     $priceData['shop_price'] = $goods->min_price . '~' . $goods->max_price;
//                 } else {
//                      $priceData['shop_price'] = $goods->min_price;
// //                    $goodsOption = Db::name("goods_option")->where("goods_id",$goodsId)->count();   //查看是否有规格
// //                    $priceData['shop_price'] = $goodsOption ? $goods->min_price : $goods->shop_price;
//                 }
//                 if ($goods->min_market_price != $goods->max_market_price && $position == 'detail') {
//                     $priceData['market_price'] = $goods->min_market_price . '~' . $goods->max_market_price;
//                 } else {
//                     $priceData['market_price'] = $goods->min_market_price;
//                 }
//                 break;
//             case 'seckill':
//                 if ($goods['hasoption']) {
//                     $goodsOptionModel = new GoodsOption();
//                     $minSeckillPrice = $goodsOptionModel->where(['goods_id' => $goodsId, 'is_seckill' => 1])->min('seckill_price');
//                     $maxSeckillPrice = $goodsOptionModel->where(['goods_id' => $goodsId, 'is_seckill' => 1])->max('seckill_price');
//                     $minSeckillShopPrice = $goodsOptionModel->where(['goods_id' => $goodsId, 'is_seckill' => 1])->min('shop_price');
//                     $maxSeckillShopPrice = $goodsOptionModel->where(['goods_id' => $goodsId, 'is_seckill' => 1])->max('shop_price');
//
//                     if ($minSeckillPrice != $maxSeckillPrice && $position == 'detail') {
//                         $priceData['seckill_price'] = $minSeckillPrice . '~' . $maxSeckillPrice;
//                     } else {
//                         $priceData['seckill_price'] = $minSeckillPrice;
//                     }
//                     if ($minSeckillShopPrice != $maxSeckillShopPrice && $position == 'detail') {
//                         $priceData['shop_price'] = $minSeckillShopPrice . '~' . $maxSeckillShopPrice;
//                     } else {
//                         $priceData['shop_price'] = $minSeckillShopPrice;
//                     }
//                 } else {
//                     $seckillModel = new Seckill();
//                     $seckillPrice = $seckillModel->where('goods_id', $goodsId)
//                         ->where('checked', 1)
//                         ->where('is_show', 1)
//                         ->where('start_time', 'elt', time())
//                         ->where('end_time', 'gt', time())
//                         ->order('id asc')
//                         ->value('price');
//                     $priceData['seckill_price'] = $seckillPrice;
//                     $priceData['shop_price'] = $goods->shop_price;
//                 }
//                 break;
//             case 'integral':
//                 if ($goods['hasoption']) {
//                     $goodsOptionModel = new GoodsOption();
//                     $minPriceOption = $goodsOptionModel->where(['goods_id' => $goodsId, 'is_integral' => 1])->order('integral_price ASC')->find();
//                     $minShopPriceOption = $goodsOptionModel->where(['goods_id' => $goodsId, 'is_integral' => 1])->order('shop_price ASC')->find();
//                     $minIntegralOption = $goodsOptionModel->where(['goods_id' => $goodsId, 'is_integral' => 1])->order('integral ASC')->find();
//                     $priceData['integral_price'] = $minPriceOption['integral_price'];
//                     $priceData['integral'] = $minIntegralOption['integral'];
//                     $priceData['shop_price'] = $minShopPriceOption['shop_price'];
//
//                 } else {
//                     $integralShopModel = new IntegralShop();
//                     $integral = $integralShopModel->field('price,integral')->where('goods_id', $goodsId)
//                         ->where('checked', 1)
//                         ->where('is_show', 1)
//                         ->order('id asc')
//                         ->find();
//                     $priceData['integral_price'] = $integral['price'];
//                     $priceData['integral'] = $integral['integral'];
//                     $priceData['shop_price'] = $goods->shop_price;
//                 }
//                 break;
//             case 'assemble':
//                 if ($goods['hasoption']) {
//                     $goodsOptionModel = new GoodsOption();
//                     $minAseemblePrice = $goodsOptionModel->where(['goods_id' => $goodsId, 'is_assemble' => 1])->min('assemble_price');
//                     $maxAseemblePrice = $goodsOptionModel->where(['goods_id' => $goodsId, 'is_assemble' => 1])->max('assemble_price');
//                     $minAseembleShopPrice = $goodsOptionModel->where(['goods_id' => $goodsId, 'is_assemble' => 1])->min('shop_price');
//                     $maxAseembleShopPrice = $goodsOptionModel->where(['goods_id' => $goodsId, 'is_assemble' => 1])->max('shop_price');
//
//                     if ($minAseemblePrice != $maxAseemblePrice && $position == 'detail') {
//                         $priceData['assemble_price'] = $minAseemblePrice . '~' . $maxAseemblePrice;
//                     } else {
//                         $priceData['assemble_price'] = $minAseemblePrice;
//                     }
//                     if ($minAseembleShopPrice != $maxAseembleShopPrice && $position == 'detail') {
//                         $priceData['shop_price'] = $minAseembleShopPrice . '~' . $maxAseembleShopPrice;
//                     } else {
//                         $priceData['shop_price'] = $minAseembleShopPrice;
//                     }
//                 } else {
//                     $assembleModel = new Assemble();
//                     $assemblePrice = $assembleModel->where('goods_id', $goodsId)
//                         ->where('checked', 1)
//                         ->where('is_show', 1)
//                         ->where('start_time', 'elt', time())
//                         ->where('end_time', 'gt', time())
//                         ->order('id asc')
//                         ->value('price');
//                     $priceData['assemble_price'] = $assemblePrice;
//                     $priceData['shop_price'] = $goods->shop_price;
//                 }
//                 break;
//             default:
//                 $stock = 0;
//         }
//         return $priceData;
//     }
//
//     /**
//      * @description 获取活动商品销售比率
//      * @param int $activityId 活动ID
//      * @param string $type 活动类型：seckill-秒杀，integral-积分，assemble-拼团
//      */
//     public function getSalesRatio($activityId, $type = 'seckill')
//     {
//         switch ($type) {
//             case 'seckill':
//                 $activityModel = new Seckill();
//                 $whereField = 'is_seckill';
//                 $sumField = 'seckill_stock';
//                 break;
//             case 'integral':
//                 $activityModel = new IntegralShop();
//                 $whereField = 'is_integral';
//                 $sumField = 'integral_stock';
//                 break;
//             case 'assemble':
//                 $activityModel = new Assemble();
//                 $whereField = 'is_assemble';
//                 $sumField = 'assemble_stock';
//                 break;
//         }
//
//         $activity = $activityModel::get($activityId);
//         $goodsModel = new Goods();
//         $goods = $goodsModel::get($activity->goods_id);
//         if (!empty($activity->goods_attr) && $goods->hasoption) {
//             $optionModel = new GoodsOption();
//             $totalStock = $optionModel->where('goods_id', $goods->id)->where($whereField, 1)->sum($sumField);
//             $salesRatio = round($activity->sold / ($activity->sold + $totalStock), 2) * 100;
//         } else {
//             $salesRatio = round($activity->sold / ($activity->sold + $activity->stock), 2) * 100;
//         }
//         return $salesRatio;
//     }
//
//     /**
//      * @description 获取商品的格式化库存数据
//      * @param int $goodsId 商品ID
//      * @param string $type 商品类型：seckill-秒杀，integral-积分，assemble-拼团，normal-普通商品
//      */
    public function getFormatSkuList($goodsId, $type = 'normal')
    {
        $goodsOptionModel   = new GoodsOption();
        $goodsSpecItemModel = new GoodsSpecItem();
        $skuList            = array();
        switch ($type) {
            case 'normal':
                break;
            case 'seckill':
                $where['is_seckill'] = 1;
                break;
            case 'integral':
                $where['is_integral'] = 1;
                break;
            case 'assemble':
                $where['is_assemble'] = 1;
                break;
        }
        $goodsOptionList = $goodsOptionModel->where('goods_id', $goodsId)->where($where)->where('stock', '>', 0)->select();
        foreach ($goodsOptionList as $k => $v) {
            $skuList[$k]['id'] = $v['id'];
            $specItemArr       = array();
            $specItemIdArr     = explode('_', $v['specs']);
            foreach ($specItemIdArr as $v2) {
                $specItemTitle = $goodsSpecItemModel->where('id', $v2)->value('title');
                array_push($specItemArr, $specItemTitle);
                unset($specItemTitle);
            }
            $skuList[$k]['specs'] = $specItemArr;

        }
        return $skuList;
    }

//
    public function getShopGoods($shopId, $num)
    {
        $goodsList = $this->field('id,goods_name,thumb_url,shop_price,min_price')
            ->where('shop_id', $shopId)
            ->where('is_recommend', 1)
            ->where('checked', 1)
            ->where('onsale', 1)
            ->where('is_recycle', 0)
            ->order('is_hot DESC,id DESC')
            ->limit($num)
            ->select();
        $webUrl    = get_config_value('weburl');
        foreach ($goodsList as $k => $v) {
            $goodsList[$k]['thumb_url'] = url_format($v['thumb_url'], $webUrl);
        }
        return $goodsList;
    }
//
//     /**
//      * 计算商品运费
//      * @param $cate_id，商品分类 ID
//      * @param $shop_id，商品发货店铺 ID,0表示进货平台
//      * @param $country_id，收货地址国家 ID
//      * @param $province_id，收货地址省份 ID
//      * @param $num，商品数量
//      * @return string
//      * @throws \think\Exception
//      * @throws \think\db\exception\DataNotFoundException
//      * @throws \think\db\exception\ModelNotFoundException
//      * @throws \think\exception\DbException
//      */
//     public function getDeliveryFee($cate_id,$shop_id,$country_id,$province_id,$num):string
//     {
//         if ((int)$cate_id === 0 || $num === 0) {
//             return '0';
//         }
//
//         // 获取上级分类 ID 三级才能挂商品
//         $second_cate_id = (int)Db::name('category')->where('id', $cate_id)->value('pid');
//         if ($second_cate_id === 0) {
//             return '0';
//         }
//
//         // 获取二级分类 运费
//         $delivery = Db::name('delivery')
//             ->where('shop_id', (int)$shop_id)
//             ->where('cid', (int)$country_id)
//             ->where('second_cate_id', (int)$second_cate_id)
//             ->where(function($query) use ($province_id) {
//                 $query->where('pid', (int)$province_id)
//                     ->whereOr('pid', 0);
//             })
//             ->order(['pid' => 'desc'])
//             ->find();
//
//         // 获取不到运费规则 获取一级分类 运费规则
//         if ($delivery === null) {
//             // 获取一级分类 ID
//             $first_cate_id = (int)Db::name('category')->where('id', $second_cate_id)->value('pid');
//             if ((int)$first_cate_id === 0) {
//                 return '0';
//             }
//
//             // 获取一级分类 运费
//             $delivery = Db::name('delivery')
//                 ->where('shop_id', (int)$shop_id)
//                 ->where('cid', (int)$country_id)
//                 ->where('cate_id', (int)$first_cate_id)
//                 ->where('second_cate_id', 0)
//                 ->where(function($query) use ($province_id) {
//                     $query->where('pid', (int)$province_id)
//                         ->whereOr('pid', 0);
//                 })
//                 ->order(['pid' => 'desc'])
//                 ->find();
//         }
//
//         if ($delivery === null) {
//             return '0';
//         }
//
//         return bcadd((string)$delivery['price'], bcmul((string)((int)$num - 1), (string)$delivery['multiple'], 2), 2);
//     }
//
    /**
     * 计算商品税价格
     * @param float $price
     * @param float $tax_rate
     * @return float
     */
    public static function tax_price(float $price, float $tax_rate): float
    {
        return (float)bcdiv(bcmul((string)$price, (string)$tax_rate, 2), '100', 2);
    }

//     //新的运费规则
//     public function getDeliveryFeeOption($shop_id, $country_id, $province_id, $cate_id = 0, $goods_id, $goods_attr, $option, $num)
//     {
//         //先从品类找
//         $delivery = $this->getDeliveryDataByCate($shop_id, $country_id, $province_id, $cate_id);
//         if ($delivery == null) {
//             //匹配地区
//             $delivery = $this->getDeliveryData($shop_id, $country_id, $province_id, 0);
//         }
//         if ($delivery == null) {  //如果品类和地区都没匹配到就是包邮
//             Log::log("  采购  店铺 {$shop_id}  商品 {$goods_id} 没有设置这个订单运费_".$country_id.'_'.$province_id.'_'.$cate_id);
//             return 0;
//         }
//         if (empty($delivery['first_price']) || empty($delivery['next_price'])) {
//             Log::log("  采购  店铺 {$shop_id}  商品 {$goods_id} 没有设置这个订单运费_".$country_id.'_'.$province_id.'_'.$cate_id);
//             return 0;
//         }
//
//         $goods = Db::name('goods')->where('id', $goods_id)->find();
//         $weight = $this->defaultWeight;
//         if ($goods['hasoption'] == 1 && !empty($goods_attr)) {
//             if (!empty($option['weight']) && $option['weight']>0) {
//                 $weight = $option['weight'];
//             }
//         } else {
//             if (!empty($goods['weight']) &&  $goods['weight']>0 ) {
//                 $weight = $goods['weight'];
//             }
//         }
//         if ($weight == 0) {
//             Log::log(" 采购  店铺 {$shop_id}  商品 {$goods_id} 没有设置总量");
//             return 0;  //无重量  等于包邮
//         }
//         $weightPrice = $this->weightPrice($weight, $delivery);//计算重量金额
//         return $weightPrice * $num;
//     }
//
//     //新的运费规则
//     public function getDeliveryFeeNew($shop_id, $country_id, $province_id, $cate_id = 0, $goods_id, $goods_attr, $num)
//     {
//         //先从品类找
//         $delivery = $this->getDeliveryDataByCate($shop_id, $country_id, $province_id, $cate_id);
//         if ($delivery == null) {
//             //匹配地区
//             $delivery = $this->getDeliveryData($shop_id, $country_id, $province_id, 0);
//         }
//         if ($delivery == null) {  //如果品类和地区都没匹配到就是包邮
//             Log::log("店铺 {$shop_id}  商品 {$goods_id} 没有设置这个订单运费_".$country_id.'_'.$province_id.'_'.$cate_id);
//             return 0;
//         }
//
//         if (empty($delivery['first_price']) || empty($delivery['next_price'])) {
//             Log::log("店铺 {$shop_id}  商品 {$goods_id} 没有设置这个订单运费_".$country_id.'_'.$province_id.'_'.$cate_id);
//             return 0;
//         }
//
//         $goods = Db::name('goods')->where('id', $goods_id)->find();
//         $weight = $this->defaultWeight;
//         if ($goods['hasoption'] == 1 && !empty($goods_attr)) {
//             $option = (new GoodsOption())->getGoodsOption($goods_id, $goods_attr);
//
//             if (!empty($option['weight']) && $option['weight']>0) {
//                 $weight = $option['weight'];
//             }
//         } else {
//             if (!empty($goods['weight']) &&  $goods['weight']>0 ) {
//                 $weight = $goods['weight'];
//             }
//         }
//
//         if ($weight == 0) {
//             Log::log("店铺 {$shop_id}  商品 {$goods_id} 没有设置总量");
//             return 0;  //无重量  等于包邮
//         }
//         $weightPrice = $this->weightPrice($weight, $delivery);//计算重量金额
//         return $weightPrice * $num;
//     }
//
//     public function getDeliveryDataByCate($shop_id, $country_id, $province_id, $cate_id)
//     {
//         $delivery = $this->getDeliveryData($shop_id, $country_id, $province_id, $cate_id);
//         if ($delivery == null) {
//             $delivery = $this->getDeliveryDataByCateParent($shop_id, $country_id, $province_id, $cate_id);
//             return $delivery;
//         } else {
//             return $delivery;
//         }
//     }
//
//     public function getDeliveryData($shop_id, $country_id, $province_id, $cate_id)
//     {
//         return Db::name('delivery')
//             ->where('shop_id', (int)$shop_id)
//             ->where('cate', (int)$cate_id)
//             ->where('cid', (int)$country_id)
//             ->where('pid', (int)$province_id)
//             ->find();
//     }
//
//     public function getDeliveryDataByCateParent($shop_id, $country_id, $province_id, $cate_id)
//     {
//         $category = Db::name('category')->where('id', $cate_id)->find();
//         if ($category['pid'] > 0) {
//             $delivery = Db::name('delivery')
//                 ->where('shop_id', (int)$shop_id)
//                 ->where('cate', (int)$category['pid'])
//                 ->where('cid', (int)$country_id)
//                 ->where('pid', (int)$province_id)
//                 ->find();
//             if ($delivery == null) {
//                 return $this->getDeliveryDataByCateParent($shop_id, $country_id, $province_id, $category['pid']);
//             }
//             return $delivery;
//         }
//         return null;
//     }
//
//
//     //获取父级分类
//     public function catIdParentRow($cateId)
//     {
//         $category = Db::name('category')->where('id', $cateId)->find();
//         $this->cateIdArr[$category['level']] = $category[$cateId];
//         if ($category['pid'] > 0) {
//             $this->parentRow($category['pid']);
//         }
//     }
//
//     //根据重量计算金额
//     public function weightPrice($weight, $delivery)
//     {
//         if ($weight <= 3) {
//             $weightPrice = $delivery['first_price'];
//         } else {
//             $remainingWeight = ceil($weight - 3);
//             $weightPrice = $delivery['first_price'] + bcmul($remainingWeight, $delivery['next_price'], 2);
//         }
//         return $weightPrice;
//     }

}
