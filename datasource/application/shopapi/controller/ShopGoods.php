<?php

namespace app\shopapi\controller;

use app\Service\GoodsDiscountService;
use app\Service\GoodsService;
use think\Db;
use think\Log;
use function app\internal\moneyFormatAmount;

class ShopGoods extends Common
{

    //商家商品列表
    public function lst()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shopId = $tokenRes['shop_id'];

        $size = input('param.size') ? input('param.size') : 10;
        if (!is_numeric($size)) {
            datamsg(400, '长度类型错误');
        }
        if (!input('post.type') || !in_array(input('post.type'), [1, 2])) {
            datamsg(400, '参数错误');
        }
        $type = input('post.type');//1,平台;2,商家

        $filter = input('filter');
        if (!$filter || !in_array($filter, array(1, 2, 3))) {
            $filter = 1;
        }

        // $where['b.checked'] = 1;
        $where = [];

        //搜索
        $where_search = [];
        if (input('post.search')) {
            $where_search['b.goods_name'] = ['like', '%'.input('post.search').'%'];
        }

        if ($filter == 2) {
            //销售中
            $where['a.status'] = 1;
        } elseif ($filter == 3) {
            //仓库中
            $where['a.status'] = 2;
        }
        $GoodsService = new GoodsService();
        $list = Db::name('goods_shop')->alias('a')
            ->join('goods b', 'a.goods_id=b.id')
            ->field('a.goods_id,b.thumb_url,b.goods_name,a.status,a.price,b.shop_price,b.cost_price,b.total,b.sku,b.hasoption')
            ->where('b.is_recycle', 0)
            ->where(['a.shop_id' => $shopId, 'a.type' => $type, 'b.checked' => 1])
            ->where($where)
            ->where($where_search)
            ->order('a.id', 'desc')
            ->paginate($size)
            ->each(function ($v) use ($type, $shopId,$GoodsService) {
                //进价
                if ($type == 1) {
                    $v['purchase_price'] = $v['shop_price'];
                } elseif ($type == 2) {
                    $v['purchase_price'] = $v['cost_price'];
                }
                unset($v['shop_price'], $v['cost_price']);

                $month_start = strtotime(date('Y-m-01 00:00:00'));//本月开始时间
                $month_end   = strtotime(date('Y-m-t 23:59:59')); //本月结束时间
                //本月销量
                $v['month_sales'] = Db::name('order_goods')->alias('a')
                    ->join('order b', 'a.order_id = b.id')
                    ->where(['a.goods_id' => $v['goods_id'], 'a.shop_id' => $shopId, 'shouhou' => 0])
                    ->where('b.finish_time', 'between', [$month_start, $month_end])
                    ->count();
                //总销量
                $v['total_sales'] = Db::name('order_goods')->alias('a')
                    ->join('order b', 'a.order_id = b.id')
                    ->where(['a.goods_id' => $v['goods_id'], 'a.shop_id' => $shopId, 'shouhou' => 0])
                    ->where('finish_time', '>', 0)
                    ->count();

                $v['has_discount'] = GoodsDiscountService::hasDiscount($v['goods_id']);
                if ($v['hasoption'] == 1) {
                    $v = $GoodsService->showPriceMinAndMaxByShop($v, $shopId,true);
                }
                return $v;
            });

        datamsg(200, '成功', set_lang($list));
    }

    public function goods_price()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shopId = $tokenRes['shop_id'];

        $goods_id = input('post.goods_id/d');

        // 获取商品信息
        $goods = Db::name('goods')
            ->where('is_recycle', 0)
            ->where('id', (int)$goods_id)
            ->find();
        if ($goods === null) {
            datamsg(400, '找不到相关信息');
        }

        // 获取 goods_shop
        $goods_shop = Db::name('goods_shop')
            ->where('shop_id', (int)$shopId)
            ->where('goods_id', (int)$goods['id'])
            ->find();
        if ($goods_shop === null) {
            datamsg(400, '找不到相关信息');
        }

        // 多规格 option
        $goods_option = Db::name('goods_option')
            ->where('goods_id', (int)$goods['id'])
            ->order('id', 'asc')
            ->select();
        $return=[
            'id'                => (int)$goods_shop['id'],
            'goods_id'          => (int)$goods['id'],
            'shop_id'           => (int)$goods_shop['shop_id'],
            'goods_name'        => (string)$this->getGoodsLangName($goods['id'], $this->langCode),
            'thumb_url'         => (string)$goods['thumb_url'],
            'is_self_operated'  => (int)$goods_shop['type'] === 2,
            'hasoption'         => (int)$goods['hasoption'],
            'market_price'      => (float)$goods['market_price'], // 市场价格
            'shop_price'        => (float)$goods_shop['price'],   // 销售价格
            'cost_price'        => (float)$goods['cost_price'],   // 成本价格
            'cost_price_format' => moneyFormatAmount($goods['cost_price']), // 金额格式化
            'skus'              => array_map(
                (function () use ($goods, $shopId, $goods_option) {
                    $goods_option_shop = Db::name('goods_option_shop')
                        ->where('shop_id', (int)$shopId)
                        ->where('goods_id', (int)$goods['id'])
                        ->whereIn('option_id', array_column($goods_option, 'id'))
                        ->order('id', 'desc')
                        ->column('*', 'option_id');
                    return function ($option) use ($goods_option_shop) {
                        return [
                            'id'           => (int)$option['id'],
                            'title'        => (string)$option['title'],
                            'market_price' => (float)$option['market_price'],
                            'shop_price'   => (float)$goods_option_shop[$option['id']]['price'] ?: 0,
                            'cost_price'   => (float)$option['cost_price'],
                            // 金额格式化
                            'cost_price_format' => moneyFormatAmount($option['cost_price']),
                        ];
                    };
                })(),
                $goods_option
            )
        ];
        
        datamsg(200, '成功', $return);
    }

    public function change_goods_price()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shopId = $tokenRes['shop_id'];

        $goods_id = input('post.goods_id/d');

        // 获取商品信息
        $goods = Db::name('goods')
            // ->where('is_recycle', 0)
            ->where('id', (int)$goods_id)
            ->find();
        if ($goods === null) {
            datamsg(400, '找不到相关信息');
        }

        // 获取 goods_shop
        $goods_shop = Db::name('goods_shop')
            ->where('shop_id', (int)$shopId)
            ->where('goods_id', (int)$goods['id'])
            ->find();

        if ($goods_shop === null) {
            datamsg(400, '找不到相关信息');
        }

        // 第三方商品修改
        if ((int)$goods_shop['type'] === 1) {
            // 单规格
            if ((int)$goods['hasoption'] === 0) {
                $shop_price = input('post.shop_price/f');
                $cost_price = input('post.cost_price/f');
                if (!is_numeric($shop_price) || $shop_price < 0) {
                    datamsg(400, '参数错误');
                }

                // 价格必须在平台设置范围内
                if ($shop_price < $goods['min_price'] || $shop_price > $goods['max_price']) {
                    datamsg(400, lang('价格设置范围需在') . "{$goods['min_price']}~{$goods['max_price']}");
                }

//                if ($shop_price < $cost_price) {
//                    datamsg(400, '销售价不能低于成本价');
//                }


                if ((float)$goods_shop['price'] !== (float)$shop_price) {
                    Db::name('goods_shop')
                        ->where('id', (int)$goods_shop['id'])
                        ->update(['price' => (float)$shop_price]);
                }

                datamsg(200, '修改成功');
            }

            // 启用 多规格
            if ((int)$goods['hasoption'] === 1) {
                $skus = input('post.skus/a', []);

                $goods_options = Db::name('goods_option')
                    ->where('goods_id', (int)$goods['id'])
                    ->column('*', 'id');
                if (count($goods_options) === 0) {
                    datamsg(400, '找不到相关信息');
                }
                $goods_option_prices = [];
                // 验证价格
                foreach ($skus as $key=>$sku) {
                    if (!isset($sku['id']) || !isset($goods_options[$sku['id']])) {
                        continue;
                    }
                    if (!isset($sku['shop_price']) || !is_numeric($sku['shop_price']) || $sku['shop_price'] < 0) {
                        datamsg(400, '参数错误');
                    }

//                    if ($sku['shop_price'] < $sku['cost_price']) {
//                        datamsg(400, '销售价不能低于成本价');
//                    }
                    if ($sku['shop_price'] < $goods_options[$sku['id']]['min_price'] || $sku['shop_price'] > $goods_options[$sku['id']]['max_price']) {
                        datamsg(400, lang('价格设置范围需在') . "{$goods_options[$sku['id']]['min_price']}~{$goods_options[$sku['id']]['max_price']}");
                    }
                    $goods_option_prices[] = [
                        'id'           => (int)$sku['id'],
                        'shop_price'   => (float)$sku['shop_price'],
                    ];
                }

                Db::startTrans();
                try {
                    foreach ($goods_option_prices as $goods_option_price) {
                        $goods_option_shop = Db::name('goods_option_shop')
                            ->where('shop_id', (int)$shopId)
                            ->where('goods_id', (int)$goods['id'])
                            ->where('option_id', (int)$goods_option_price['id'])
                            ->find();
                        if ($goods_option_shop !== null) {
                            if ((float)$goods_option_shop['price'] !== (float)$goods_option_price['shop_price']) {
                                Db::name('goods_option_shop')
                                    ->where('id', (int)$goods_option_shop['id'])
                                    ->update(['price' => (float)$goods_option_price['shop_price']]);
                            }
                        } else {
                            Db::name('goods_option_shop')
                                ->insert([
                                    'shop_id'   => (int)$shopId,
                                    'goods_id'  => (int)$goods['id'],
                                    'option_id' => (int)$goods_option_price['id'],
                                    'price'     => (float)$goods_option_price['shop_price'],
                                    'status'    => 1,
                                    'type'      => 1,
                                ]);
                        }

                    }
                    Db::commit();
                    datamsg(200, '修改成功');
                } catch (\Exception $e) {
                    Db::rollback();
                    Log::error($e->getMessage());
                    datamsg(400, '修改失败');
                }
            }
        }

        // 自营商品修改
        if ((int)$goods_shop['type'] === 2) {
            // 单规格
            if ((int)$goods['hasoption'] === 0) {
                $shop_price   = input('post.shop_price/f');
                $market_price = input('post.market_price/f');
                $cost_price   = input('post.cost_price/f');

                if ((!is_numeric($shop_price) || $shop_price < 0) ||
                    (!is_numeric($market_price) || $market_price < 0) ||
                    (!is_numeric($cost_price) || $cost_price < 0)) {
                    datamsg(400, '参数错误');
                }

                if ((float)$shop_price > (float)$market_price) {
                    datamsg(400, '商品价格需小于市场价格');
                }

//                if ($shop_price < $cost_price) {
//                    datamsg(400, '销售价不能低于成本价');
//                }


                try {
                    Db::name('goods')
                        ->where('id', (int)$goods['id'])
                        ->update([
                            'market_price' => (float)$market_price,
                            'shop_price'   => (float)$shop_price,
                            'cost_price'   => (float)$cost_price,
                        ]);

                    // 同步更新店铺商品关联表
                    Db::name('goods_shop')
                        ->where('id', (int)$goods_shop['id'])
                        ->update(['price' => (float)$shop_price]);

                    Db::commit();
                    datamsg(200, '修改成功');
                } catch (\Exception $e) {
                    Db::rollback();
                    Log::error($e->getMessage());
                    datamsg(400, '修改失败');
                }
            }

            // 启用 多规格
            if ((int)$goods['hasoption'] === 1) {
                $skus = input('post.skus/a', []);

                // 多规格
                $goods_options = Db::name('goods_option')
                    ->where('goods_id', (int)$goods['id'])
                    ->column('*', 'id');
                if (count($goods_options) === 0) {
                    datamsg(400, '找不到相关信息');
                }

                $goods_option_prices = [];
                // 验证价格
                foreach ($skus as $key=>$sku) {
                    if (!isset($sku['id']) || !isset($goods_options[$sku['id']])) {
                        continue;
                    }

                    if ((!isset($sku['shop_price']) || !is_numeric($sku['shop_price']) || $sku['shop_price'] < 0) ||
                        (!isset($sku['market_price']) || !is_numeric($sku['market_price']) || $sku['market_price'] < 0) ||
                        (!isset($sku['cost_price']) || !is_numeric($sku['cost_price']) || $sku['cost_price'] < 0)) {
                        datamsg(400, '参数错误');
                    }

                    if ((float)$sku['shop_price'] > (float)$sku['market_price']) {
                        datamsg(400, '商品价格需小于市场价格');
                    }

                    $goods_option_prices[] = [
                        'id'          => (int)$sku['id'],
                        'shop_price'  => (float)$sku['shop_price'],
                        'market_price' => (float)$sku['market_price'],
                        'cost_price'  => (float)$sku['cost_price'],
                    ];

                    if ($key == 0) {
                        $minMarketPrice = $sku['market_price'];
                        $minKey = 0;
                    }
                    //获取最小值
                    if ($key > 0) {
                        if ($sku['market_price'] < $minMarketPrice) {
                            $minMarketPrice = $sku['market_price'];
                            $minKey = $key;
                        }
                    }
                }

                Db::startTrans();
                try {
                    Db::name('goods')->where(['id' => $goods['id']])->update(['market_price' => $minMarketPrice, 'shop_price' => $skus[$minKey]['shop_price'], 'cost_price' => $skus[$minKey]['cost_price']]);

                    // 更新 goods_option 表
                    foreach ($goods_option_prices as $option_price) {
                        Db::name('goods_option')
                            ->where('goods_id', (int)$goods['id'])
                            ->where('id', (int)$option_price['id'])
                            ->update([
                                'shop_price'   => (float)$option_price['shop_price'],
                                'market_price' => (float)$option_price['market_price'],
                                'cost_price'   => (float)$option_price['cost_price'],
                            ]);

                        // 同步新增店铺商品规格关联表
                        $goods_option_shop = Db::name('goods_option_shop')
                            ->where('shop_id', (int)$shopId)
                            ->where('goods_id', (int)$goods['id'])
                            ->where('option_id', (int)$option_price['id'])
                            ->find();
                        if ($goods_option_shop) {
                            Db::name('goods_option_shop')
                                ->where('id', (int)$goods_option_shop['id'])
                                ->update(['price' => (float)$option_price['shop_price']]);
                        } else {
                            Db::name('goods_option_shop')
                                ->insert([
                                    'shop_id'   => (int)$shopId,
                                    'goods_id'  => (int)$goods['id'],
                                    'option_id' => (int)$option_price['id'],
                                    'price'     => (float)$option_price['shop_price'],
                                    'status'    => 1,
                                    'type'      => 2,
                                ]);
                        }
                    }
                    Db::commit();
                    datamsg(200, '修改成功');
                } catch (\Exception $e) {
                    Db::rollback();
                    Log::error($e->getMessage());
                    datamsg(400, '修改失败');
                }
            }
        }

        datamsg(400, '修改失败');
    }


    //统计数量
    public function total()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shopId = $tokenRes['shop_id'];

        if (!input('post.type') || !in_array(input('post.type'), [1, 2])) {
            datamsg(400, '参数错误');
        }
        $type = input('post.type');//1,平台;2,商家

        $data['all']   = Db::name('goods_shop')->alias('a')
            ->join('goods b', 'a.goods_id=b.id')
            ->where([
                'a.shop_id' => $shopId, 'a.type' => $type, 'b.checked' => 1,
            ])->where('b.is_recycle', 0)->count();
        $data['sale']  = Db::name('goods_shop')->alias('a')
            ->join('goods b', 'a.goods_id=b.id')->where([
                'a.shop_id' => $shopId, 'a.type' => $type, 'b.checked' => 1, 'a.status' => 1,
            ])->where('b.is_recycle', 0)->count();
        $data['stock'] = Db::name('goods_shop')->alias('a')
            ->join('goods b', 'a.goods_id=b.id')->where([
                'a.shop_id' => $shopId, 'a.type' => $type, 'b.checked' => 1, 'a.status' => 2,
            ])->where('b.is_recycle', 0)->count();
        datamsg(200, '成功', $data);
    }

    //商品改价
    public function price()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        if (!input('post.type') || !in_array(input('post.type'), [1, 2])) {
            datamsg(400, '参数错误');
        }
        if (!input('post.goods_id')) {
            datamsg(400, '参数错误');
        }
        $goods_id = input('post.goods_id');
        $type     = input('post.type');//1:查询可设置价格区间,2:改价

        $goods_info = Db::name('goods_shop')->alias('a')
            ->join('goods b', 'a.goods_id = b.id')
            ->field('a.price,b.shop_price,b.cost_price,b.min_price,b.max_price,b.shop_id')
            ->where(['a.shop_id' => $shopId, 'a.goods_id' => $goods_id])
            ->find();
        if (empty($goods_info)) {
            datamsg(400, '找不到相关信息');
        }

        if ($type == 1) {
            if ($goods_info['shop_id'] > 0) {//商家自营商品
                $data = [
                    'min_price'      => $goods_info['cost_price'],
                    'max_price'      => 0,
                    'price'          => $goods_info['price'],
                    'purchase_price' => $goods_info['cost_price'],
                ];
            } else {//平台商品
                $data = [
                    'min_price'      => $goods_info['min_price'],
                    'max_price'      => $goods_info['max_price'],
                    'price'          => $goods_info['price'],
                    'purchase_price' => $goods_info['shop_price'],
                ];
            }
            datamsg(200, '成功', $data);
        } else {
            if (!input('post.price')) {
                datamsg(400, '参数错误');
            }
            $price = $this->getMainCurrencyPrice(input('post.price'), $this->currency);

            //平台商品价格区间设置判断
            if ($goods_info['shop_id'] == 0) {
                $info = Db::name('goods')->where('id', $goods_id)->field('min_price,max_price')->find();
                if ($price < $info['min_price'] || $price > $info['max_price']) {
                    datamsg(400, '价格设置错误');
                }
            } else {
                if ($price < $goods_info['cost_price']) {
                    datamsg(400, '价格设置错误');
                }
            }

            Db::name('goods_shop')->where(['shop_id' => $shopId, 'goods_id' => $goods_id])->update(['price' => $price]);
            Db::name('goods')->where(['shop_id' => $shopId, 'id' => $goods_id])->update(['shop_price' => $price]);

            datamsg(200, '成功');
        }
    }

    //商品上下架
    public function status()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shopId        = $tokenRes['shop_id'];
        $shop_admin_id = $tokenRes['shop_admin_id'];
        if (!input('post.goods_id') || !input('post.status') || !in_array(input('post.status'), [1, 2])) {
            datamsg(400, '参数错误');
        }
        $goods_id = input('post.goods_id');
        $status   = input('post.status');

        $goods_info = Db::name('goods_shop')->alias('a')
            ->join('goods b', 'a.goods_id = b.id')
            ->field('a.id,b.shop_id,b.is_recycle')
            ->where(['a.shop_id' => $shopId, 'a.goods_id' => $goods_id])
            ->find();
        if (empty($goods_info)) {
            datamsg(400, '找不到相关信息');
        }

        if ($status == 1) {//上架
            //自营商品判断是否缴纳自营保证金
            if ($goods_info['shop_id'] > 0) {
                $zy_pay = Db::name('shop_admin')->where('id', $shop_admin_id)->value('zy_pay');
                // 自营保证金
                $apply_config = Db::name('apply_config')->where(['id' => 2, 'status' => 1])->find();
                if ($zy_pay != 2) {
                    if ($apply_config && $apply_config['amount'] > 0) {
                        datamsg(2, '未缴纳保证金');
                    }
                }
            } else {
                //平台商品,判断是否商品上架
                if ($goods_info['is_recycle'] == 1) {
                    datamsg(400, '商品已下架');
                }
            }
        } elseif ($status == 2) {
            // 最小上架数量
            $min = get_config_value('shop_min_goods');
            // 商家当前上架数量
            $count_goods = Db::name('goods_shop')->where('goods_id', '<>', $goods_id)->where(['shop_id' => $shopId, 'status' => 1, 'type' => 1])->count();
            if ($count_goods < $min) {
                datamsg(400, lang('商品上架数量不能低于') . $min);
            }
        }
        Db::name('goods_shop')->where('id', $goods_info['id'])->update(['status' => $status]);
        datamsg(200, '成功');
    }

    //删除
    public function delete()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        //最小上架数量
        $min = get_config_value('shop_min_goods');
        //商家当前上架数量
        $count_goods = Db::name('goods_shop')->where('goods_id', '<>', input('goods_id'))->where(['shop_id' => $shopId, 'status' => 1, 'type' => 1])->count();
        if ($count_goods < $min) {
            datamsg(400, lang('商品上架数量不能低于') . $min);
        }

        if (!input('post.goods_id')) {
            datamsg(400, '参数错误');
        }
        $goods_id = input('post.goods_id');

        $goods_info = Db::name('goods_shop')->where(['shop_id' => $shopId, 'goods_id' => $goods_id])->find();
        if (empty($goods_info)) {
            datamsg(400, '找不到相关信息');
        }

        // 启动事务
        Db::startTrans();
        try {
            Db::name('goods_shop')->where('id', $goods_info['id'])->delete();
            Db::name('goods_option_shop')->where(['goods_id' => $goods_info['id'], 'shop_id' => $shopId])->delete();
            //购物车一并删除
            Db::name('cart')->where(['goods_id' => $goods_info['id'], 'shop_id' => $shopId])->delete();
            // 提交事务
            Db::commit();
            datamsg(200, '成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '失败');
        }
    }

    //判断商家是否缴纳自营保证金
    public function check()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        $is_self = Db::name('shops')->where('id', $shopId)->value('is_self');
        datamsg(200, '成功', ['status' => $is_self]);
    }

    //创建自营保证金订单
    public function order()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        $is_set = Db::name('zy_order')->where(['shop_id' => $shopId, 'state' => 1])->find();
        if ($is_set) {
            datamsg(400, '已缴纳');
        }

        //保证金
        $total_price = Db::name('apply_config')->where('id', 2)->value('amount');
        $ordernumber = 'Z'.date('Ymd').substr(implode(null, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0,
                8);
        $number      = $this->check_order($ordernumber);

        $re = Db::name('zy_order')->insert(array(
            'ordernumber' => $number,
            'shop_id'     => $shopId,
            'total_price' => $total_price,
            'addtime'     => time(),
        ));

        if ($re) {
            datamsg(200, '成功', ['order_number' => $ordernumber]);
        } else {
            datamsg(400, '提交订单失败');
        }
    }

    public function check_order($ordernumber)
    {
        $re = Db::name('zy_order')->where('ordernumber', $ordernumber)->find();
        if ($re) {
            $ordernumber = 'Z'.date('Ymd').substr(implode(null,
                    array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8);
            $number      = $this->check_order($ordernumber);

            return $number;
        }

        return $ordernumber;
    }
}
