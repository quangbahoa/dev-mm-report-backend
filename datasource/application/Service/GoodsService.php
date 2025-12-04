<?php

namespace app\Service;

use app\api\model\GoodsOption;
use think\Db;
use think\Log;

class GoodsService
{
    const DEFAULT_STOCK_WARNING = 50;

    // 提取语言字段内容
    public static function extractLangField(&$data, $langs, $fieldPrefix, $outputField)
    {
        foreach ($langs as $lang) {
            $field = $fieldPrefix . $lang['lang_code'];
            if (!empty($data[$field])) {
                $data[$outputField] = $data[$field]; // 使用传入的输出字段
                break;
            }
        }
    }

    /**
     * 更新商品信息
     *
     * @param int $goodsId 商品ID
     * @param array $data 商品数据
     * @return void
     */
    public function updateGoods($goodsId, $data)
    {
        $info = Db::name('goods')->where('id', $goodsId)->find();
        Db::name('goods')->update(array_merge([
            'goods_name'      => $data['goods_name'],
            'thumb_url'       => $data['thumb_url'],
            'market_price'    => $data['market_price'],
            'shop_price'      => $data['shop_price'],
            'cost_price'      => $data['cost_price'],
            'cate_id'         => $data['cate_id'],
            'brand_id'        => $data['brand_id'],
            'goods_desc'      => $data['goods_desc'],
            'search_keywords' => $data['search_keywords'],
            'keywords'        => $data['keywords'],
            'goods_brief'     => $data['goods_brief'],
            'shcate_id'       => $data['shcate_id'],
            'hasoption'       => $data['hasoption'],
            'total'           => $data['total'],
            'can_cod'         => $data['can_cod'],
            'parameter'       => !empty($data['parameter']) ? $data['parameter'] : '',
            'tax_price'       => !empty($data['tax_price']) ? $data['tax_price'] : '',
            'sku'             => !empty($data['sku']) ? $data['sku'] : '',
        ], [
            'id'      => $goodsId,
            'checked' => $info['checked'] == 6 ? 0 : $info['checked'],
        ]));
    }

    /**
     * 创建新商品
     *
     * @param array $data 商品数据
     * @param int $shopId 商店ID
     * @return int 新商品的ID
     */
    public function createGoods($data, $shopId)
    {
        return Db::name('goods')->insertGetId(array_merge([
            'goods_name'      => $data['goods_name'],
            'thumb_url'       => $data['thumb_url'],
            'market_price'    => $data['market_price'],
            'shop_price'      => $data['shop_price'],
            'cost_price'      => $data['cost_price'],
            'cate_id'         => $data['cate_id'],
            'brand_id'        => intval($data['brand_id']),
            'search_keywords' => $data['search_keywords'],
            'goods_desc'      => $data['goods_desc'],
            'keywords'        => $data['keywords'],
            'goods_brief'     => $data['goods_brief'],
            'shcate_id'       => $data['shcate_id'],
            'hasoption'       => $data['hasoption'],
            'total'           => $data['total'],
            'can_cod'         => $data['can_cod'],
            'leixing'         => 2,
            'parameter'       => !empty($data['parameter']) ? $data['parameter'] : '',
            'tax_price'       => !empty($data['tax_price']) ? $data['tax_price'] : '',
            'sku'             => !empty($data['sku']) ? $data['sku'] : '',
        ], [
            'addtime' => time(),
            'checked' => 0,
            'shop_id' => $shopId,
        ]));
    }

    /**
     * 更新商品语言信息
     *
     * @param int $goodsId 商品ID
     * @param array $data 商品数据
     * @return void
     */
    public function updateGoodsLang($goodsId, $data, $langs)
    {
        $goodsLangDb = db('goods_lang');

        foreach ($langs as $lang) {
            $goodsLangData = [
                'goods_id'        => $goodsId,
                'lang_id'         => $lang['id'],
                'goods_name'      => $data['goods_name_' . $lang['lang_code']],
                'goods_desc'      => !empty($data['goods_desc_' . $lang['lang_code']]) ? $data['goods_desc_' . $lang['lang_code']] : '',
                'goods_parameter' => $data['goods_parameter_' . $lang['lang_code']],
            ];

            $exists = $goodsLangDb->where(['goods_id' => $goodsId, 'lang_id' => $lang['id']])->find();
            if ($exists) {
                $goodsLangDb->where(['goods_id' => $goodsId, 'lang_id' => $lang['id']])->update($goodsLangData);
            } else {
                $goodsLangDb->insert($goodsLangData);
            }
        }
    }

    /**
     * 创建新商品的语言信息
     *
     * @param int $goodsId 商品ID
     * @param array $data 商品数据
     * @return void
     */
    public function createGoodsLang($goodsId, $data, $langs)
    {
        // 与更新商品语言信息相同，针对新商品进行操作
        $this->updateGoodsLang($goodsId, $data, $langs);  // 复用相同的函数
    }

    /**
     * 同步商品与商店的价格信息（编辑模式）
     *
     * @param int $goodsId 商品ID
     * @param int $shopId 商店ID
     * @param float $shopPrice 商店价格
     * @return void
     */
    public function syncGoodsShop($goodsId, $shopId, $shopPrice)
    {
        Db::name('goods_shop')->where(['goods_id' => $goodsId, 'shop_id' => $shopId])->update(['price' => $shopPrice]);
    }

    /**
     * 同步商品与商店的价格信息（新增模式）
     *
     * @param int $goodsId 商品ID
     * @param int $shopId 商店ID
     * @param float $shopPrice 商店价格
     * @return void
     */
    public function syncNewGoodsShop($goodsId, $shopId, $shopPrice)
    {
        Db::name('goods_shop')->insert([
            'goods_id' => $goodsId,
            'shop_id'  => $shopId,
            'price'    => $shopPrice,
            'status'   => 2,
            'type'     => 2,
        ]);
    }

    /**
     * 处理商品图片
     *
     * @param int $goodsId 商品ID
     * @param array $data 商品数据
     * @return void
     */
    public function processImages($goodsId, $data)
    {
        // 处理商品的图片并根据需要更新
        if (!empty($data['ypic_id'])) {
            $sort2 = $data['sort2'];
            foreach ($data['ypic_id'] as $keypic => $valpic) {
                $sort      = $sort2[$keypic] ?? 0;
                $goodspics = Db::name('goods_pic')->where('id', $valpic)->where('goods_id', $goodsId)->find();
                if ($goodspics) {
                    Db::name('goods_pic')->where('id', $valpic)->where('goods_id', $goodsId)->update(['sort' => $sort]);
                }
            }
        }

        // 处理商品图标
        if (!empty($data['icon'])) {
            sort($data['icon']);
            $iconStr = implode(',', $data['icon']);
            Db::name('goods_shop')->where(['goods_id' => $goodsId, 'shop_id' => session('shop_id')])->update(['icon_id' => $iconStr]);
        }

        // 处理其他商品图片
        if (!empty($data['goods_pics'])) {
            $sort3 = $data['sort3'];
            foreach ($data['goods_pics'] as $key => $val) {
                $sort = $sort3[$key] ?? 0;
                Db::name('goods_pic')->insert(['img_url' => $val, 'sort' => $sort, 'goods_id' => $goodsId]);
            }
        }
    }

    /**
     * 更新商品价格信息
     *
     * @param int $goodsId 商品ID
     * @param array $data 商品数据
     * @return void
     */
    public function updateGoodsPrices($goodsId, $data)
    {
        $minShopPrice   = $data['shop_price'];
        $maxShopPrice   = $data['shop_price'];
        $minMarketPrice = $data['market_price'];
        $maxMarketPrice = $data['market_price'];

        Db::name('goods')->update([
            'min_market_price' => $minMarketPrice,
            'max_market_price' => $maxMarketPrice,
            'min_price'        => $minShopPrice,
            'max_price'        => $maxShopPrice,
            'zs_price'         => $minShopPrice,
            'is_activity'      => 0,
            'id'               => $goodsId,
        ]);
    }

    /**
     * 处理类别管理
     *
     * @param int $goodsId 商品ID
     * @param array $data 商品数据
     * @param int $shopId 商店ID
     * @return void
     */
    public function handleCategoryManagement($goodsId, $data, $shopId)
    {
        $currentCategoryId = $data['cate_id'];
        $goodsInfo         = Db::name('goods')->where('id', $goodsId)->field('cate_id')->find();

        if ($currentCategoryId != $goodsInfo['cate_id']) {
            // 处理新类别
            $this->manageCategory($shopId, $currentCategoryId);
            // 处理旧类别
            $this->cleanupOldCategory($shopId, $goodsInfo['cate_id']);
        }
    }

    /**
     * 管理新类别
     *
     * @param int $shopId 商店ID
     * @param int $categoryId 类别ID
     * @return void
     */
    public function manageCategory($shopId, $categoryId)
    {
        $data = [
            'shop_id'  => $shopId,
            'cate_id'  => $categoryId,
            'type'     => 2,
            'add_time' => time(),
        ];
        Db::name('goods_cate')->insert($data);
    }

    /**
     * 清理旧类别
     *
     * @param int $shopId 商店ID
     * @param int $categoryId 类别ID
     * @return void
     */
    public function cleanupOldCategory($shopId, $categoryId)
    {
        Db::name('goods_cate')->where(['shop_id' => $shopId, 'cate_id' => $categoryId])->delete();
    }

    /**
     * 处理商品参数
     *
     * @param int $goodsId 商品ID
     * @param array $data 商品数据
     * @return void
     */
    public function processProductParameters($goodsId, $data)
    {
        // 处理商品参数，插入或更新
        $paramIds       = $data['param_id'];
        $paramNames     = $data['param_name'];
        $paramValues    = $data['param_value'];
        $paramIdsToKeep = [];

        foreach ($paramIds as $k => $paramId) {
            $paramData = [
                'name'     => $paramNames[$k],
                'value'    => $paramValues[$k],
                'goods_id' => $goodsId,
            ];

            if (!is_numeric($paramId)) {
                $paramId = Db::name('goods_param')->insertGetId($paramData);
            } else {
                Db::name('goods_param')->where('id', $paramId)->update($paramData);
            }

            $paramIdsToKeep[] = $paramId;
        }

        // 移除未保留的旧参数
        if (!empty($paramIdsToKeep)) {
            Db::name('goods_param')->where('goods_id', $goodsId)->whereNotIn('id', $paramIdsToKeep)->delete();
        } else {
            Db::name('goods_param')->where('goods_id', $goodsId)->delete();
        }
    }

    /**
     * 处理商品规格
     *
     * @param int $goodsId 商品ID
     * @param array $data 商品数据
     * @param int $shopId 商店ID
     * @return void
     */
    public function processProductSpecifications($goodsId, $data, $shopId)
    {
        // 处理商品规格，插入或更新
        $specIds         = $data['spec_id'];
        $specNames       = $data['spec_name'];
        $specValues      = $data['spec_value'];
        $specStock       = $data['spec_stock'];
        $specPrice       = $data['spec_price'];
        $specMarketPrice = $data['spec_market_price'];
        $specIdsToKeep   = [];

        foreach ($specIds as $k => $specId) {
            $specData = [
                'name'         => $specNames[$k],
                'value'        => $specValues[$k],
                'stock'        => $specStock[$k],
                'price'        => $specPrice[$k],
                'market_price' => $specMarketPrice[$k],
                'goods_id'     => $goodsId,
                'shop_id'      => $shopId,
            ];

            if (!is_numeric($specId)) {
                $specId = Db::name('goods_spec')->insertGetId($specData);
            } else {
                Db::name('goods_spec')->where('id', $specId)->update($specData);
            }

            $specIdsToKeep[] = $specId;
        }

        // 移除未保留的旧规格
        if (!empty($specIdsToKeep)) {
            Db::name('goods_spec')->where('goods_id', $goodsId)->whereNotIn('id', $specIdsToKeep)->delete();
        } else {
            Db::name('goods_spec')->where('goods_id', $goodsId)->delete();
        }
    }

    /**
     * 获取规格最小价格
     * @param $value
     * @return mixed
     */
    public function minOptionPrice($data, $bbcb = 0)
    {
        $marketPriceArr = [];
        $productPriceArr = [];
        $costPriceArr = [];
        $weightArr = [];
        $value = json_decode($data['optionArray'], true);
        for ($i = 0; $i < count($value['option_ids']); $i++) {
            $marketPrice = trim($value['option_marketprice'][$i]);
            $productPrice = trim($value['option_productprice'][$i]);
            $costPrice = trim($value['option_costprice'][$i]);
            $weightOption = trim($value['option_weight'][$i]);
            //获取最小值
            if ($i > 0) {
                if ($productPrice < $minShopPrice) {
                    $minShopPrice = $productPrice;
                    $minKey = $i;
                }
                if ($productPrice > $maxShopPrice) {
                    $maxShopPrice = $productPrice;
                    $maxKey = $i;
                }
            }
            if ($i == 0) {
                $minShopPrice = $productPrice;
                $minKey = 0;
                $maxShopPrice = $productPrice;
                $maxKey = 0;
            }
            $marketPriceArr[$i] = $marketPrice;
            $productPriceArr[$i] = $productPrice;
            $costPriceArr[$i] = $costPrice;
            $weightArr[$i] = $weightOption;
        }
        $data['market_price'] = $marketPriceArr[$minKey];
        $data['shop_price'] = $productPriceArr[$minKey];
        $data['cost_price'] = $costPriceArr[$minKey];
        $data['weight'] = $weightArr[$minKey];
//        if ($bbcb == 1) {
            $data['min_price'] =$minShopPrice;
            $data['max_price'] =$maxShopPrice;
//        }
        return $data;
    }

    // 判断商品是否可删除
    public static function canDelete($goods_id)
    {
        $shop_stock = Db::name('shop_stock')->where('goods_id', $goods_id)->where('stock', '>', 0)->find();
        if ($shop_stock != null) {
            return api_throw('该商品还有囤货库存，无法删除');
        }

        $after_sale = Db::name('order_after_sale')->where('goods_id', $goods_id)->whereIn('status', [1, 2, 5])->find();
        if ($after_sale != null) {
            return api_throw('该商品还有订单未完结，无法删除');
        }
        return true;
    }

    public function canUnpublish($shop_id)
    {
        //最小上架数量
        $min = get_config_value('shop_min_goods');
        //商家当前上架数量
        $count_goods = Db::name('goods_shop')->where(['shop_id' => $shop_id, 'status' => 1, 'type' => 1])->count();
        if (($count_goods - 1) < $min) {
            return api_throw(lang('商品上架数量不能低于') . $min);
        }
    }

    public static function autoUnpublish($goods_id)
    {
        $goods = Db::name('goods')->where('id', $goods_id)->find();
        $stock = Db::name('goods_option')->where('goods_id', $goods_id)->column('stock');
        //如果有sku用sku判断
        if (count($stock) > 0) {
            if (array_sum($stock) <= 0) {
                $shop_ids = Db::name('shop_stock')->where('goods_id', $goods_id)->where('stock', '>', 0)->column('shop_id');
                Db::name('goods_shop')->where('goods_id', $goods_id)->whereNotIn('shop_id', $shop_ids)->update(['status' => 2]);
            }
            return true;
        }
        if ($goods['total'] <= 0) {
            $shop_ids = Db::name('shop_stock')->where('goods_id', $goods_id)->where('stock', '>', 0)->column('shop_id');
            Db::name('goods_shop')->where('goods_id', $goods_id)->whereNotIn('shop_id', $shop_ids)->update(['status' => 2]);
        }
        return true;
    }

    /**
     * 后台计算获取规格最小价格
     * @param $value
     * @return mixed
     */
    public function minOptionPriceBBCB($data, $bbcb = 0)
    {
        $marketPriceArr = [];
        $productPriceArr = [];
        $costPriceArr = [];
        $weightArr = [];
        $value = json_decode($data['optionArray'], true);
        for ($i = 0; $i < count($value['option_ids']); $i++) {
            $marketPrice = trim($value['option_marketprice'][$i]);
            $productPrice = trim($value['option_productprice'][$i]);
            $costPrice = trim($value['option_costprice'][$i]);

            $option_minprice = trim($value['option_minprice'][$i]);
            $option_maxprice = trim($value['option_maxprice'][$i]);

            $weightOption = trim($value['option_weight'][$i]);

            //获取最小值
            if ($i > 0) {
                if ($productPrice < $minShopPrice) {
                    $minShopPrice = $productPrice;
                    $minKey = $i;
                }
                if ($productPrice > $maxShopPrice) {
                    $maxShopPrice = $productPrice;
                    $maxKey = $i;
                }

                if ($minPrice > $option_minprice) {
                    $minPrice = $option_minprice;
                }
                if ($maxPrice > $option_maxprice) {
                    $maxPrice = $option_maxprice;
                }
            }
            if ($i == 0) {
                $minShopPrice = $productPrice;
                $minKey = 0;

                $maxShopPrice = $productPrice;
                $maxKey = 0;

                $minPrice = $option_minprice;
                $maxPrice = $option_maxprice;
            }
            $marketPriceArr[$i] = $marketPrice;
            $productPriceArr[$i] = $productPrice;
            $costPriceArr[$i] = $costPrice;
            $weightArr[$i] = $weightOption;
        }
        $data['market_price'] = $marketPriceArr[$minKey];
        $data['shop_price'] = $productPriceArr[$minKey];
        $data['cost_price'] = $costPriceArr[$minKey];
        $data['weight'] = $weightArr[$minKey];
//        if ($bbcb == 1) {
        $data['min_price'] = $minPrice;
        $data['max_price'] = $maxPrice;
//        }
        return $data;
    }

    //显示最低价格
    public function showPrice($goods, $isPrice = false)
    {
        if ($goods['hasoption'] == 1) { //多规格
            $goodsShopId = Db::name('goods')->where('id', $goods['goods_id'])->value("shop_id");
            if ($goodsShopId == 0) { //bbcb商品
                $productPriceArr = [];
                $optionIdArr = [];
                $goods_option_shop = Db::name('goods_option_shop')->alias('a')
                    ->join('shops c', 'c.id = a.shop_id')
                    ->join('goods g', 'g.id = a.goods_id')
                    ->where(['c.open_status' => 1, 'a.status' => 1])
                    ->where('a.shop_id','gt',0)->where('a.goods_id', $goods['goods_id'])
                    ->field("a.*")
                    ->select();
                if(empty($goods_option_shop)){
                    if ($isPrice == true) {
                        if(empty($goods['price'])){
                            $goods['price'] =$goods['shop_price'];
                        }
                    }
                    return  $goods;
                }
                foreach ($goods_option_shop as $key => $item) {
                    if ($key > 0) {
                        if ($item['price'] < $minShopPrice) {
                            $minShopPrice = $item['price'];
                            $minKey = $key;
                        }
                    }
                    if ($key == 0) {
                        $minShopPrice = $item['price'];
                        $minKey = 0;
                    }
                    $productPriceArr[$key] = $item['price'];
                    $optionIdArr[$key] = $item['option_id'];
                }

                $optionId = $optionIdArr[$minKey];
                $goodsOption=Db::name('goods_option')->where('goods_id', $goods['goods_id'])->where('id',$optionId)->find();
                $goods['shop_price'] = $minShopPrice;
                $goods['market_price'] = $goodsOption['market_price'];
                $goods['cost_price'] = $goodsOption['cost_price'];
                $goods['weight'] = $goodsOption['weight'];
            } else {
                $marketPriceArr = [];
                $productPriceArr = [];
                $costPriceArr = [];
                $weightArr = [];
                $goods_option = Db::name('goods_option')->where('goods_id', $goods['goods_id'])->select();
                foreach ($goods_option as $key => $item) {
                    if ($key > 0) {
                        if ($item['shop_price'] < $minShopPrice) {
                            $minShopPrice = $item['shop_price'];
                            $minKey = $key;
                        }
                    }
                    if ($key == 0) {
                        $minShopPrice = $item['shop_price'];
                        $minKey = 0;
                    }
                    $marketPriceArr[$key] = $item['market_price'];
                    $productPriceArr[$key] = $item['shop_price'];
                    $costPriceArr[$key] = $item['cost_price'];
                    $weightArr[$key] = $item['weight'];
                }
                $goods['market_price'] = $marketPriceArr[$minKey];
                $goods['shop_price'] = $productPriceArr[$minKey];
                $goods['cost_price'] = $costPriceArr[$minKey];
                $goods['weight'] = $weightArr[$minKey];
            }
            if ($isPrice == true) {
                $goods['price'] =$goods['shop_price'];
            }
        }
        return  $goods;
    }

    //显示最低价格
    public function showPriceMinAndMax($goods, $isPrice = false)
    {
        if ($goods['hasoption'] == 1) { //多规格
            $goodsShopId = Db::name('goods')->where('id', $goods['goods_id'])->value("shop_id");

            if ($goodsShopId == 0) { //bbcb商品
                $productPriceArr = [];
                $optionIdArr = [];
                $goods_option_shop = Db::name('goods_option_shop')->alias('a')
                    ->join('shops c', 'c.id = a.shop_id')
                    ->join('goods g', 'g.id = a.goods_id')
                    ->where(['c.open_status' => 1, 'a.status' => 1])
                    ->where('a.shop_id','gt',0)->where('a.goods_id', $goods['goods_id'])
                    ->field("a.*")
                    ->select();
                if(empty($goods_option_shop)){
                    $goods['min_price'] = $goods['shop_price'];
                    $goods['max_price'] = $goods['shop_price'];
                    if ($isPrice == true) {
                        if(empty($goods['price'])) {
                            $goods['price'] = $goods['shop_price'];
                        }
                    }
                    return  $goods;
                }
                foreach ($goods_option_shop as $key => $item) {
                    if ($key > 0) {
                        if ($item['price'] < $minShopPrice) {
                            $minShopPrice = $item['price'];
                            $minKey = $key;
                        }

                        if ($item['price'] > $maxShopPrice) {
                            $maxShopPrice = $item['price'];
                            $maxKey = $key;
                        }
                    }
                    if ($key == 0) {
                        $minShopPrice = $item['price'];
                        $minKey = 0;

                        $maxShopPrice = $item['price'];
                        $maxKey = 0;
                    }
                    $productPriceArr[$key] = $item['price'];
                    $optionIdArr[$key] = $item['option_id'];
                }
                $optionId = $optionIdArr[$minKey];

                $goodsOption=Db::name('goods_option')->where('goods_id', $goods['goods_id'])->where('id',$optionId)->find();
                $goods['shop_price'] = $minShopPrice;
                $goods['market_price'] = $goodsOption['market_price'];
                $goods['cost_price'] = $goodsOption['cost_price'];
                $goods['max_price'] = $productPriceArr[$maxKey];
            } else {
                $marketPriceArr = [];
                $productPriceArr = [];
                $costPriceArr = [];
                $goods_option = Db::name('goods_option')->where('goods_id', $goods['goods_id'])->select();
                foreach ($goods_option as $key => $item) {
                    if ($key > 0) {
                        if ($item['shop_price'] < $minShopPrice) {
                            $minShopPrice = $item['shop_price'];
                            $minKey = $key;
                        }
                        if ($item['shop_price'] > $maxShopPrice) {
                            $maxShopPrice = $item['price'];
                            $maxKey = $key;
                        }
                    }
                    if ($key == 0) {
                        $minShopPrice = $item['shop_price'];
                        $minKey = 0;
                        $maxShopPrice = $item['price'];
                        $maxKey = 0;
                    }
                    $marketPriceArr[$key] = $item['market_price'];
                    $productPriceArr[$key] = $item['shop_price'];
                    $costPriceArr[$key] = $item['cost_price'];
                }
                $goods['market_price'] = $marketPriceArr[$minKey];
                $goods['shop_price'] = $productPriceArr[$minKey];
                $goods['cost_price'] = $costPriceArr[$minKey];
                $goods['max_price'] = $productPriceArr[$maxKey];
            }
            if ($isPrice == true) {
                $goods['price'] = $goods['shop_price'];
            }
            $goods['min_price'] = $goods['shop_price'];
        }else{
            $goods['min_price'] = $goods['shop_price'];
            $goods['max_price'] = $goods['shop_price'];
        }
        return  $goods;
    }

    //显示最低价格
    public function showPriceMinAndMaxByShop($goods,$shopId, $isPrice = false)
    {
        if ($goods['hasoption'] == 1) { //多规格
            $goodsShopId = Db::name('goods')->where('id', $goods['goods_id'])->value("shop_id");
            if ($goodsShopId == 0) { //bbcb商品
                $productPriceArr = [];
                $optionIdArr = [];
                $goods_option_shop = Db::name('goods_option_shop')
                    ->where('goods_id', $goods['goods_id'])
                    ->where('shop_id',$shopId)
                    ->where('status',1)
                    ->select();
                if(empty($goods_option_shop)){
                    $goods['min_price'] = $goods['shop_price'];
                    $goods['max_price'] = $goods['shop_price'];
                    if ($isPrice == true) {
                        if(empty($goods['price'])) {
                            $goods['price'] = $goods['shop_price'];
                        }
                    }
                    return  $goods;
                }
                foreach ($goods_option_shop as $key => $item) {
                    if ($key > 0) {
                        if ($item['price'] < $minShopPrice) {
                            $minShopPrice = $item['price'];
                            $minKey = $key;
                        }

                        if ($item['price'] > $maxShopPrice) {
                            $maxShopPrice = $item['price'];
                            $maxKey = $key;
                        }
                    }
                    if ($key == 0) {
                        $minShopPrice = $item['price'];
                        $minKey = 0;

                        $maxShopPrice = $item['price'];
                        $maxKey = 0;
                    }
                    $productPriceArr[$key] = $item['price'];
                    $optionIdArr[$key] = $item['option_id'];
                }

                $optionId = $optionIdArr[$minKey];
                $goodsOption = Db::name('goods_option')->where('goods_id', $goods['goods_id'])->where('id', $optionId)->find();
                $goods['shop_price'] = $minShopPrice;
                $goods['market_price'] = $goodsOption['market_price'];
                $goods['cost_price'] = $goodsOption['cost_price'];
                $goods['max_price'] = $productPriceArr[$maxKey];
            } else {
                $marketPriceArr = [];
                $productPriceArr = [];
                $costPriceArr = [];
                $goods_option = Db::name('goods_option')->where('goods_id', $goods['goods_id'])->select();
                foreach ($goods_option as $key => $item) {
                    if ($key > 0) {
                        if ($item['shop_price'] < $minShopPrice) {
                            $minShopPrice = $item['shop_price'];
                            $minKey = $key;
                        }
                        if ($item['shop_price'] > $maxShopPrice) {
                            $maxShopPrice = $item['price'];
                            $maxKey = $key;
                        }
                    }
                    if ($key == 0) {
                        $minShopPrice = $item['shop_price'];
                        $minKey = 0;
                        $maxShopPrice = $item['price'];
                        $maxKey = 0;
                    }
                    $marketPriceArr[$key] = $item['market_price'];
                    $productPriceArr[$key] = $item['shop_price'];
                    $costPriceArr[$key] = $item['cost_price'];
                }
                $goods['market_price'] = $marketPriceArr[$minKey];
                $goods['shop_price'] = $productPriceArr[$minKey];
                $goods['cost_price'] = $costPriceArr[$minKey];
                $goods['max_price'] = $productPriceArr[$maxKey];
            }
            if ($isPrice == true) {
                $goods['price'] = $goods['shop_price'];
            }
            $goods['min_price'] = $goods['shop_price'];
        }else{
            $goods['min_price'] = $goods['shop_price'];
            $goods['max_price'] = $goods['shop_price'];
        }
        return  $goods;
    }

    public function commentStar($goods_id)
    {
        $star = Db::name('comment')->where('goods_id', $goods_id)->avg("goods_star");
        if (empty($star)) {
            return 5;
        } else {
            return $star;
        }
    }

    //后台选品库显示的价格
    public function onlyBbcbPrice($goods)
    {
        if ($goods['hasoption'] == 1) { //多规格
            $marketPriceArr = [];
            $productPriceArr = [];
            $costPriceArr = [];
            $weightArr = [];
            $goods_option = Db::name('goods_option')->where('goods_id', $goods['goods_id'])->select();
            foreach ($goods_option as $key => $item) {
                if ($key > 0) {
                    if ($item['shop_price'] < $minShopPrice) {
                        $minShopPrice = $item['shop_price'];
                        $minKey = $key;
                    }
                    if ($item['shop_price'] > $maxShopPrice) {
                        $maxShopPrice = $item['price'];
                        $maxKey = $key;
                    }
                }
                if ($key == 0) {
                    $minShopPrice = $item['shop_price'];
                    $minKey = 0;
                    $maxShopPrice = $item['price'];
                    $maxKey = 0;
                }
                $marketPriceArr[$key] = $item['market_price'];
                $productPriceArr[$key] = $item['shop_price'];
                $costPriceArr[$key] = $item['cost_price'];
                $weightArr[$key] = $item['weight'];
            }
            $goods['market_price'] = $marketPriceArr[$minKey];
            $goods['shop_price'] = $productPriceArr[$minKey];
            $goods['cost_price'] = $costPriceArr[$minKey];
            $goods['weight'] = $weightArr[$minKey];
        }

        return  $goods;
    }

    public function onlyBbcbPriceMinAndMax($goods)
    {
        if ($goods['hasoption'] == 1) { //多规格
            $goods_option = Db::name('goods_option')->where('goods_id', $goods['goods_id'])->select();
            foreach ($goods_option as $key => $item) {
                if ($key == 0) {
                    if ($key > 0) {
                        if ($item['min_price'] < $minPrice) {
                            $minPrice = $item['min_price'];
                        }
                        if ($item['max_price'] > $maxPrice) {
                            $maxPrice = $item['max_price'];
                        }
                    }
                    $minPrice = $item['min_price'];
                    $maxPrice = $item['max_price'];
                }
            }
            $goods['min_price'] = $minPrice;
            $goods['max_price'] = $maxPrice;
        }
        return  $goods;
    }

    //单规格的最高和最低价格
    public function showSellPriceMinAndMaxNoSpec($goods, $isPrice = false)
    {
        if ($goods['hasoption'] == 0) { //单规格的最高和最低价格
            $maxPrice = Db::name('goods_shop')->alias('a')
                ->join('shops c', 'c.id = a.shop_id')
                ->where('a.goods_id', $goods['goods_id'])
                ->where(['c.open_status' => 1, 'a.status' => 1])->where('a.shop_id', 'gt', 0)->max("price");

            $minPrice = Db::name('goods_shop')->alias('a')
                ->join('shops c', 'c.id = a.shop_id')
                ->where('a.goods_id', $goods['goods_id'])
                ->where(['c.open_status' => 1, 'a.status' => 1])->where('a.shop_id', 'gt', 0)->min("price");
            $goods['min_price'] = $minPrice;
            $goods['max_price'] = $maxPrice;
            if ($isPrice == true) {
                $goods['price'] = $minPrice;
            }
        }
        return $goods;
    }

    public static function getGoodsOptions($goods_id, $total = 0)
    {
        $options = Db::name('goods_option')->where('goods_id', $goods_id)->field('id,title,stock')->select();

        if (count($options) <= 0) {
            $options = [
                [
                    'id'    => 0,
                    'title' => GoodsDiscountService::getOptionDefaultName(),
                    'stock' => $total,
                ],
            ];
        }
        return $options;
    }

    //显示最低价格
    public function showBbcbShopPriceByShop($goods,$shopId)
    {
        if ($goods['hasoption'] == 1) { //多规格
            $goodsShopId = Db::name('goods')->where('id', $goods['goods_id'])->value("shop_id");
            if ($goodsShopId == 0) { //bbcb商品
                $productPriceArr = [];
                $optionIdArr = [];
                $goods_option_shop = Db::name('goods_option_shop')->where('goods_id', $goods['goods_id'])->where('shop_id', $shopId)->select();
                foreach ($goods_option_shop as $key => $item) {
                    if ($key > 0) {
                        if ($item['price'] < $minShopPrice) {
                            $minShopPrice = $item['price'];
                            $minKey = $key;
                        }

                        if ($item['price'] > $maxShopPrice) {
                            $maxShopPrice = $item['price'];
                            $maxKey = $key;
                        }
                    }
                    if ($key == 0) {
                        $minShopPrice = $item['price'];
                        $minKey = 0;

                        $maxShopPrice = $item['price'];
                        $maxKey = 0;
                    }
                    $productPriceArr[$key] = $item['price'];
                    $optionIdArr[$key] = $item['option_id'];
                }
                $goods['shop_price'] = $minShopPrice;
            }
        }
        return  $goods;
    }

    public static function getStockWarningConfig($goods_id)
    {
        $recovery_time = Db::name('goods')->where('id', $goods_id)->value('stock_warning');
        return $recovery_time ?: self::DEFAULT_STOCK_WARNING;
    }

    //从多规格中获取最低重量
    public function minOptionWeight($data)
    {
        $value = json_decode($data['optionArray'], true);
        for ($i = 0; $i < count($value['option_ids']); $i++) {
            $optionWeight = trim($value['option_weight'][$i]);
            //获取最小值
            if ($i > 0) {
                if ($optionWeight < $weight) {
                    $weight = $optionWeight;
                    $minKey = $i;
                }
            }
            if ($i == 0) {
                $weight = $optionWeight;
                $minKey = 0;
            }
        }
        $data['weight'] = $weight;
        return $data;
    }

    //创建订单时减去商品库存
    public static function decStockForOrder($shop_id, $goods_id, $num, $goods_option = null)
    {
        $goods_stock = 0;
        $option_id = 0;
        if ($goods_option != null) {
            $goods_stock = $goods_option['stock'];
            $option_id = $goods_option['id'];
        }else{
            $goods = Db::name('goods')->where('id', $goods_id)->find();
            $goods_stock = $goods['total'];
        }


        // 可用囤货库存
        $available_shop_stock = self::getAvailableShopStock($shop_id, $goods_id, $option_id);

        if (($goods_stock + $available_shop_stock) < $num){
            return api_throw('库存不足');
        }

        // 获取所有符合条件的囤货库存记录
        $shop_stock = Db::name('shop_stock')
            ->where('shop_id', $shop_id)
            ->where('goods_id', $goods_id)
            ->where('option_id', $option_id)
            ->where('stock', '>', 0)  // 确保库存大于0
            ->order('id asc')  // 按ID升序排序，优先减去最早的库存
            ->select();

        foreach ($shop_stock as $current_stock) {
            // 计算这次可以减少的库存量（可用库存 = 总库存 - 锁定库存）
            $available_stock = $current_stock['stock'] - $current_stock['lock'];

            // 如果可用库存小于等于 0，跳过当前记录
            if ($available_stock <= 0) {
                continue;
            }

            // 计算这次减去的库存量
            $decrement = min($num, $available_stock);

            if ($decrement > 0) {
                // 锁定相应的库存
                Db::name('shop_stock')
                    ->where('id', $current_stock['id'])
                    ->setInc('lock', $decrement);  // 增加锁定库存
                // 更新 $num，减去这次扣减的库存
                $num -= $decrement;
            }
            // 如果库存需求已经满足，退出循环
            if ($num <= 0) {
                break;
            }
        }

        //减去商品库存
        if ($num > 0){
            Db::name('goods')->where('id', $goods_id)->setDec('total', $num);
            if ($option_id > 0){
                Db::name('goods_option')->where('id', $option_id)->setDec('stock', $num);
            }
        }
        return true;
    }

    public static function getAvailableShopStock($shop_id, $goods_id, $option_id = null)
    {
        // 获取商家囤货库存的总库存和锁定库存
        $stock_data = Db::name('shop_stock')
            ->where('shop_id', $shop_id)
            ->where('goods_id', $goods_id)
            ->where('stock', '>', 0);

        // option_id = null 获取所有sku
        if ($option_id !== null){
            $stock_data = $stock_data->where('option_id', $option_id);
        }


        $stock_data = $stock_data->select();

        $shop_stock = 0;
        $locked_stock = 0;

        foreach ($stock_data as $data) {
            $shop_stock += $data['stock'];
            $locked_stock += $data['lock'];
        }

        // 可用库存 = 总库存 - 锁定库存
        $available_shop_stock = $shop_stock - $locked_stock;
        if ($available_shop_stock < 0){
            $available_shop_stock = 0;
        }
        return $available_shop_stock;
    }

    //订单取消增加库存
    public static function incStockForOrder($shop_id, $goods_id, $num, $option_id)
    {
        // 获取所有锁定库存记录
        $locked_stock_records = Db::name('shop_stock')
            ->where('shop_id', $shop_id)
            ->where('goods_id', $goods_id)
            ->where('option_id', $option_id)
            ->where('lock', '>', 0)  // 确保只释放锁定库存
            ->order('id asc')
            ->select();

        foreach ($locked_stock_records as $record) {
            if ($num <= 0) break;  // 如果已经释放足够的库存，跳出循环

            // 计算当前记录可以释放的库存数量（最小值：剩余的解锁库存和需要释放的库存量）
            $release = min($record['lock'], $num);

            // 释放锁定库存
            Db::name('shop_stock')
                ->where('id', $record['id'])
                ->setDec('lock', $release);

            // 更新剩余需要增加的库存量
            $num -= $release;
        }

        // 判断是否还有剩余的库存需要增加
        if ($num > 0) {
            // 增加到商品表
            Db::name('goods')->where('id', $goods_id)->setInc('total', $num);
            if ($option_id > 0){
                Db::name('goods_option')->where('id', $option_id)->setInc('stock', $num);
            }
        }

        return true;
    }

    public static function incStockForOrderShipped($goods_id, $num, $option_id)
    {
        // 判断是否还有剩余的库存需要增加
        if ($num > 0) {
            // 增加到商品表
            Db::name('goods')->where('id', $goods_id)->setInc('total', $num);
            if ($option_id > 0){
                Db::name('goods_option')->where('id', $option_id)->setInc('stock', $num);
            }
        }

        return true;
    }

    //设置显示的最低价格
    public function setMinPriceShow($goods_id){
        $goods = Db::name('goods')
            ->where('id',$goods_id)
            ->field("id,goods_name,market_price,shop_price,cost_price,hasoption,shop_id")
            ->select();
        foreach ($goods as $item) {
            $item['goods_id']=$item['id'];
            $minPrice=$item['shop_price'];
            if ($item['hasoption'] == 1) {
                $item = $this->showPriceMinAndMax($item);
            }else{
                $item = $this->showSellPriceMinAndMaxNoSpec($item);
            }
            $item = $this->showPrice($item);
            if(!empty($item['min_price']) && $item['min_price']>0){
                log::info("设置最低价-商品id{$goods_id}  第一种 ".$item['min_price']);
                Db::name('goods')->where('id',$item['id'])->update(['min_price_show'=>$item['min_price']]);
            }else{
                $goods_shop = Db::name('goods_shop')->alias('a')
                    ->join('shops c', 'c.id = a.shop_id')
                    ->where('a.goods_id', $item['id'])
                    ->where(['c.open_status' => 1, 'a.status' => 1])
                    ->field("a.*")->find();
                if($goods_shop!=null){
                    log::info("设置最低价-商品id{$goods_id}  第二种 ".$goods_shop['price']);
                    Db::name('goods')->where('id',$item['id'])->update(['min_price_show'=>$goods_shop['price']]);
                }else{
                    log::info("设置最低价-商品id{$goods_id}  第三种 ".$goods_shop['price']);
                    Db::name('goods')->where('id',$item['id'])->update(['min_price_show'=>$minPrice]);
                }
            }
        }
    }


    //显示最低价格
    public function showPriceMinAndMaxByShopNoStatus($goods,$shopId, $isPrice = false)
    {
        if ($goods['hasoption'] == 1) { //多规格
            $goodsShopId = Db::name('goods')->where('id', $goods['goods_id'])->value("shop_id");
            if ($goodsShopId == 0) { //bbcb商品
                $productPriceArr = [];
                $optionIdArr = [];
                $goods_option_shop = Db::name('goods_option_shop')
                    ->where('goods_id', $goods['goods_id'])
                    ->where('shop_id',$shopId)
                    ->select();
                if(empty($goods_option_shop)){
                    $goods['min_price'] = $goods['shop_price'];
                    $goods['max_price'] = $goods['shop_price'];
                    if ($isPrice == true) {
                        if(empty($goods['price'])) {
                            $goods['price'] = $goods['shop_price'];
                        }
                    }
                    return  $goods;
                }
                foreach ($goods_option_shop as $key => $item) {
                    if ($key > 0) {
                        if ($item['price'] < $minShopPrice) {
                            $minShopPrice = $item['price'];
                            $minKey = $key;
                        }

                        if ($item['price'] > $maxShopPrice) {
                            $maxShopPrice = $item['price'];
                            $maxKey = $key;
                        }
                    }
                    if ($key == 0) {
                        $minShopPrice = $item['price'];
                        $minKey = 0;

                        $maxShopPrice = $item['price'];
                        $maxKey = 0;
                    }
                    $productPriceArr[$key] = $item['price'];
                    $optionIdArr[$key] = $item['option_id'];
                }

                $optionId = $optionIdArr[$minKey];
                $goodsOption = Db::name('goods_option')->where('goods_id', $goods['goods_id'])->where('id', $optionId)->find();
                $goods['shop_price'] = $minShopPrice;
                $goods['market_price'] = $goodsOption['market_price'];
                $goods['cost_price'] = $goodsOption['cost_price'];
                $goods['max_price'] = $productPriceArr[$maxKey];
            } else {
                $marketPriceArr = [];
                $productPriceArr = [];
                $costPriceArr = [];
                $goods_option = Db::name('goods_option')->where('goods_id', $goods['goods_id'])->select();
                foreach ($goods_option as $key => $item) {
                    if ($key > 0) {
                        if ($item['shop_price'] < $minShopPrice) {
                            $minShopPrice = $item['shop_price'];
                            $minKey = $key;
                        }
                        if ($item['shop_price'] > $maxShopPrice) {
                            $maxShopPrice = $item['price'];
                            $maxKey = $key;
                        }
                    }
                    if ($key == 0) {
                        $minShopPrice = $item['shop_price'];
                        $minKey = 0;
                        $maxShopPrice = $item['price'];
                        $maxKey = 0;
                    }
                    $marketPriceArr[$key] = $item['market_price'];
                    $productPriceArr[$key] = $item['shop_price'];
                    $costPriceArr[$key] = $item['cost_price'];
                }
                $goods['market_price'] = $marketPriceArr[$minKey];
                $goods['shop_price'] = $productPriceArr[$minKey];
                $goods['cost_price'] = $costPriceArr[$minKey];
                $goods['max_price'] = $productPriceArr[$maxKey];
            }
            if ($isPrice == true) {
                $goods['price'] = $goods['shop_price'];
            }
            $goods['min_price'] = $goods['shop_price'];
        }else{
            $goods['min_price'] = $goods['shop_price'];
            $goods['max_price'] = $goods['shop_price'];
        }
        return  $goods;
    }

    public static function canPublish($shop_id, $goods_id)
    {
        $apply_config = Db::name('apply_config')->where(['id' => 2, 'status' => 1])->find();
        if ($apply_config == null){
            return true;
        }

        $goods_shop = Db::name('goods_shop')->where('goods_id', $goods_id)->where('shop_id', $shop_id)->find();
        if ($goods_shop != null){
            if ($goods_shop['type'] == 2) {
                $shop_deposit_balance = ShopService::getShopDepositBalance($shop_id);
                $config_amount = Db::name('apply_config')->where('id',2)->value('amount');
                if ($shop_deposit_balance < $config_amount) {
                    return api_throw('店铺保证金不足，请先充值', 0);
                }
            }
        }
        return true;
    }


    //显示最低价格
    public function showPriceMinAndMaxForShop($goods,$shopId, $isPrice = false)
    {
        if ($goods['hasoption'] == 1) { //多规格
            $goodsShopId = Db::name('goods')->where('id', $goods['goods_id'])->value("shop_id");
            if ($goodsShopId == 0) { //bbcb商品
                $productPriceArr = [];
                $optionIdArr = [];
                $goods_option_shop = Db::name('goods_option_shop')
                    ->where('goods_id', $goods['goods_id'])
                    ->where('shop_id',$shopId)
                    ->select();
                if(empty($goods_option_shop)){
                    $goods['min_price'] = $goods['shop_price'];
                    $goods['max_price'] = $goods['shop_price'];
                    if ($isPrice == true) {
                        if(empty($goods['price'])) {
                            $goods['price'] = $goods['shop_price'];
                        }
                    }
                    return  $goods;
                }
                foreach ($goods_option_shop as $key => $item) {
                    if ($key > 0) {
                        if ($item['price'] < $minShopPrice) {
                            $minShopPrice = $item['price'];
                            $minKey = $key;
                        }

                        if ($item['price'] > $maxShopPrice) {
                            $maxShopPrice = $item['price'];
                            $maxKey = $key;
                        }
                    }
                    if ($key == 0) {
                        $minShopPrice = $item['price'];
                        $minKey = 0;

                        $maxShopPrice = $item['price'];
                        $maxKey = 0;
                    }
                    $productPriceArr[$key] = $item['price'];
                    $optionIdArr[$key] = $item['option_id'];
                }

                $optionId = $optionIdArr[$minKey];
                $goodsOption = Db::name('goods_option')->where('goods_id', $goods['goods_id'])->where('id', $optionId)->find();
                $goods['shop_price'] = $minShopPrice;
                $goods['market_price'] = $goodsOption['market_price'];
                $goods['cost_price'] = $goodsOption['cost_price'];
                $goods['max_price'] = $productPriceArr[$maxKey];
            } else {
                $marketPriceArr = [];
                $productPriceArr = [];
                $costPriceArr = [];
                $goods_option = Db::name('goods_option')->where('goods_id', $goods['goods_id'])->select();
                foreach ($goods_option as $key => $item) {
                    if ($key > 0) {
                        if ($item['shop_price'] < $minShopPrice) {
                            $minShopPrice = $item['shop_price'];
                            $minKey = $key;
                        }
                        if ($item['shop_price'] > $maxShopPrice) {
                            $maxShopPrice = $item['price'];
                            $maxKey = $key;
                        }
                    }
                    if ($key == 0) {
                        $minShopPrice = $item['shop_price'];
                        $minKey = 0;
                        $maxShopPrice = $item['price'];
                        $maxKey = 0;
                    }
                    $marketPriceArr[$key] = $item['market_price'];
                    $productPriceArr[$key] = $item['shop_price'];
                    $costPriceArr[$key] = $item['cost_price'];
                }
                $goods['market_price'] = $marketPriceArr[$minKey];
                $goods['shop_price'] = $productPriceArr[$minKey];
                $goods['cost_price'] = $costPriceArr[$minKey];
                $goods['max_price'] = $productPriceArr[$maxKey];
            }
            if ($isPrice == true) {
                $goods['price'] = $goods['shop_price'];
            }
            $goods['min_price'] = $goods['shop_price'];
        }else{
            $goods['min_price'] = $goods['shop_price'];
            $goods['max_price'] = $goods['shop_price'];
        }
        return  $goods;
    }


}
