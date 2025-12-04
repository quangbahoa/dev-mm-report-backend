<?php

namespace app\api\controller;

use app\api\model\ApplyConfig;
use app\api\model\BrowseRecords;
use app\api\model\Category;
use app\api\model\CollShops;
use app\api\model\Config;
use app\api\model\Coupon;
use app\api\model\GoodsIcon;
use app\api\model\GoodsShop;
use app\api\model\MemberCoupon;
use app\api\model\ShopAdmin;
use app\api\model\ShopFreeDelivery;
use app\api\model\Shops;
use app\api\model\ShopService;
use app\api\model\ShopTag;
use app\api\model\ShopVacation;
use app\api\validate\GoodsGetCategoryGoodsList as GoodsGetCategoryGoodsListValidate;
use app\internal\model\GoodsOption;
use app\internal\model\GoodsPic;
use app\internal\model\GoodsSpec;
use app\internal\model\GoodsSpecItem;
use app\Service\ImageUrlHandlerService;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\db\Query;
use think\Exception;
use think\exception\DbException;
use think\exception\PDOException;
use think\Log;
use function app\internal\moneyCalculator;
use function app\internal\moneyCurrency;
use function app\internal\moneyFormatAmount;
use function app\internal\moneyFormatAmounts;

class Goods extends Common
{
    /**
     * 商品详情
     *
     * input('id') goods_shop.id 商品ID
     *
     * @return void
     * @throws DataNotFoundException
     * @throws ModelNotFoundException
     * @throws DbException
     * @throws PDOException
     * @throws Exception
     */
    public function goodsInfo()
    {
        $tokenRes = $this->checkToken((string)input('post.token') ? 1 : 0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data'], false);
        }

        $uid = (int)$tokenRes['user_id'] ?: null;
        $id  = (int)input('post.id');

        $goodsShop = (function () use ($id): GoodsShop {
            if (empty($id)) {
                datamsg(400, '请输入关联id', ['status' => 400], false);
            }

            $goods = GoodsShop::fetchByID($id);
            if ($goods === null) {
                datamsg(400, '商品不存在', ['status' => 400], false);
            }

            if (!$goods->isOnSale()) {
                datamsg(400, '商品已下架', ['status' => 400], false);
            }

            return $goods;
        })();

        $shop = (function () use ($goodsShop): Shops {
            $shop = Shops::fetchByID($goodsShop->shop_id);
            if (!$shop) {
                datamsg(400, '店铺不存在', ['status' => 400], false);
            }

            // 自营商品 自营保证金未支付
            if ($goodsShop->isOwnedBySelf() && ApplyConfig::selfDepositRequired() && !ShopAdmin::isSelfDepositPaidByShopID($shop->id)) {
                datamsg(400, '商品已下架', ['status' => 400], false);
            }

            return $shop;
        })();

        // 商品数据
        $goodsData = (function () use ($goodsShop) {
            $data = array_merge(
                $goodsShop->visible(['id', 'goods_id', 'shop_id', 'status', 'sale'])->toArray(),
                $goodsShop->goods->visible(['is_recycle', 'cate_id', 'market_price', 'tax_price', 'sku', 'hasoption'])->toArray(),
                [
                    'goods_name'         => $goodsShop->goods->getGoodsLangName($this->langID()),
                    'thumb_url'          => url_format($goodsShop->goods->thumb_url),
                    'goods_desc'         => $goodsShop->goods->getGoodsLangDescription($this->langID()),
                    'goods_parameter'    => $goodsShop->goods->getGoodsLangParameter($this->langID()),
                    'price'              => $goodsShop->getDisplayPrice(),
                    'total'              => $goodsShop->getAllStock(),
                    'default_freight'    => (float)Config::getValueByEName(Config::E_NAME_KEY_DEFAULT_FREIGHT),
                    'free_delivery_desc' => $goodsShop->freeFreeShippingFeeDescFormat(
                        fn(float $price) => sprintf("%s %s", lang('此商品满免运费'), moneyCurrency()->symbol() . moneyFormatAmount($price))
                    ),
                    'banner' => array_map(fn(GoodsPic $goodsPicture) => url_format($goodsPicture->img_url), $goodsShop->goods->goods_pics),
                    'star'   => \app\api\model\Comment::avgStarFormat(\app\api\model\Comment::getAvgGoodsStarByGoodsID($goodsShop->goods_id)),
                    'gpres'              => array_map(
                        fn(GoodsPic $goodsPicture) => array_merge(
                            $goodsPicture->visible(['id', 'goods_id', 'img_url', 'sort'])->toArray(),
                            ['img_url' => url_format($goodsPicture->img_url)]
                        ),
                        $goodsShop->goods->goods_pics
                    ),
                    'attr'               => array_map(
                        fn(GoodsSpec $goodsSpec) => [
                            'spec' => $goodsSpec->title,
                            'item' => array_map(
                                fn(GoodsSpecItem $goodsSpecItem) => array_merge(
                                    $goodsSpecItem->visible(['spec_id', 'title'])->toArray(),
                                    [
                                        'item_id' => $goodsSpecItem->id,
                                        'thumb'   => url_format($goodsSpecItem->thumb)
                                    ]
                                ),
                                $goodsSpec->goods_spec_items
                            )
                        ],
                        $goodsShop->getGoodsSpecs()
                    ),
                    'attr_price'         => array_map(
                        function (GoodsOption $goodsOption) use ($goodsShop) {
                            // 前端一定要用 降序，否则多规格认不到
                            $itemID = (function (array $specAttr) {
                                rsort($specAttr);
                                return implode('_', $specAttr);
                            })($goodsOption->getSpecItemIDs());

                            $data = [
                                'id'           => $goodsShop->getShopGoodsOptionIDByOptionID($goodsOption->id),
                                'shop_id'      => $goodsShop->shop_id,
                                'goods_id'     => $goodsShop->goods_id,
                                'option_id'    => $goodsOption->id,
                                'item_id'      => $itemID,
                                'title'        => $goodsOption->title,
                                'price'        => $goodsShop->getSpecAttrSalePrice($goodsOption->getGoodsSpecAttr()),
                                'market_price' => $goodsOption->market_price,
                                'sku'          => $goodsOption->sku,
                                'stock'        => $goodsShop->getSpecAttrStock($goodsOption->getGoodsSpecAttr()),
                            ];

                            // 计算折扣百分比、税费
                            $data['discount_ratio'] = moneyCalculator()->percentageDifference($data['price'], $data['market_price']);
                            $data['tax_price']      = $goodsShop->calculateTaxFee($data['price']);

                            // 金额格式化
                            return array_merge($data, moneyFormatAmounts(
                                array_intersect_key($data, array_flip(['price', 'market_price', 'tax_price']))
                            ));
                        },
                        $goodsShop->getGoodsOptions(),
                    ),
                    'formatSkuList'      => array_reduce(
                        $goodsShop->getGoodsOptions(),
                        function (array $carry, GoodsOption $goodsOption) use ($goodsShop) {
                            // 判断 没有库存 不展示
                            if (!$goodsShop->isSpecAttrStockSufficient($goodsOption->getGoodsSpecAttr())) {
                                return $carry;
                            }

                            // 获取规格项
                            $carry[] = [
                                'id'    => $goodsOption->id,
                                'specs' => array_map(
                                    fn(GoodsSpecItem $goodsSpecItem) => $goodsSpecItem->title,
                                    $goodsShop->getGoodsSpecItemsByOptionID($goodsOption->id)
                                ),
                            ];
                            return $carry;
                        },
                        []
                    ),
                ]
            );

            // 计算折扣百分比、税费
            $data['discount_ratio'] = moneyCalculator()->percentageDifference($data['price'], $data['market_price']);
            $data['tax_price']      = $goodsShop->calculateTaxFee($data['price']);

            // 是否包邮，TODO 全站免运费，目前先这样处理。后期考虑使用打标。
            $data['is_free_shipping'] = 1;


            // 金额格式化
            return array_merge($data, moneyFormatAmounts(
                array_intersect_key($data, array_flip(['price', 'market_price', 'tax_price', 'default_freight']))
            ));
        })();

        // 店铺数据
        $shopData = array_merge(
            $shop->visible(['id', 'shop_name', 'open_status', 'zonghe_fen', 'tag_id', 'sale_num', 'telephone', 'zalo'])->toArray(),
            [
                'logo'               => url_format($shop->logo),
                'shop_icon'          => $shop->tag_id ? ShopTag::fetchTagIconURLByID($shop->tag_id) : '',
                'is_holiday'         => ShopVacation::isInVacationByShopID($shop->id) ? 1 : 0,
                'is_follow'          => $uid && CollShops::userIsFollowShop($uid, $shop->id) ? 1 : 0,
                'free_delivery_desc' => (function () use ($shop) {
                    $shopFreeDelivery = ShopFreeDelivery::fetchByShopID($shop->id);
                    return $shopFreeDelivery
                        ? $shopFreeDelivery->descFormat(fn(float $price) => sprintf("%s %s", lang('店铺所有商品满免运费'), moneyCurrency()->symbol() . moneyFormatAmount($price)))
                        : '';
                })(),
                'shop_service'       => (function () use ($shop) {
                    $shopServices = ShopService::fetchByShopId($shop->id);
                    return $shopServices
                        ? \app\api\model\Sertion::getServerNamesByIDs(...array_map(fn(ShopService $shopService) => $shopService->ser_id, $shopServices))
                        : [];
                })(),
                'goods'              => (function () use ($shop) {
                    $query = GoodsShop::newModelQuery()
                        ->whereByOnSale()
                        ->where('shop_id', $shop->id);
                    // 自营保证金
                    if (ApplyConfig::selfDepositRequired() && !ShopAdmin::isSelfDepositPaidByShopID($shop->id)) {
                        $query->whereByOwnedBySelf(false);
                    }

                    $goodsShops = $query->limit(4)
                        ->with([GoodsShop::RELATION_GOODS => [\app\internal\model\Goods::RELATION_GOODS_LANG_NAMES]])
                        ->select();

                    return array_map(function (GoodsShop $goodsShop) {
                        return array_merge(
                            $goodsShop->visible(['id', 'goods_id', 'shop_id'])->toArray(),
                            [
                                'goods_name' => $goodsShop->goods->getGoodsLangName($this->langID()),
                                'thumb_url'  => url_format($goodsShop->goods->thumb_url),
                            ]
                        );
                    }, (array)$goodsShops);
                })(),
                'coupon'             => (function () use ($shop, $uid) {
                    // 获取优惠券
                    $coupons = Coupon::fetchValidListByShop($shop->id);
                    if (empty($coupons)) {
                        return [];
                    }

                    // 用户是否拥有优惠券列表
                    $userIsOwnCoupons = $uid ? MemberCoupon::userIsOwnCoupons($uid, ...array_column($coupons, 'id')) : [];

                    return array_map(
                        function (Coupon $coupon) use ($userIsOwnCoupons) {
                            $data = array_merge(
                                $coupon->visible(['id', 'man_price', 'dec_price', 'start_time', 'end_time', 'num'])->toArray(),
                                [
                                    'start_time_date' => $coupon->getStartAt()->format('Y-m-d'),
                                    'end_time_date'   => $coupon->getExpireAt()->format('Y-m-d'),
                                    'is_have'         => isset($userIsOwnCoupons[$coupon->id]) && $userIsOwnCoupons[$coupon->id] ? 1 : 0,
                                ]
                            );

                            // 金额格式化
                            return array_merge($data, moneyFormatAmounts(
                                array_intersect_key($data, array_flip(['man_price', 'dec_price']))
                            ));
                        },
                        $coupons
                    );
                })(),
            ]
        );

        if (!empty($uid)) {
            // 添加用户访问记录
            try {
                BrowseRecords::addRecord($shop->id, $uid);
            } catch (\Exception $e) {
                Log::notice($e);
            }
        }

        //图片处理
        $goodsData['thumb_url'] = ImageUrlHandlerService::getAdjustedImageUrl($goodsData['thumb_url']);
        // $goodsData['banner'] = ImageUrlHandlerService::batchProcessImageUrls(array_merge([$goodsData['thumb_url']], $goodsData['banner']), 'default');
        $goodsData['banner'] = array_merge([$goodsData['thumb_url']], $goodsData['banner']);
        $shopData['goods']   = ImageUrlHandlerService::batchProcessImageUrls($shopData['goods'], 'default', 'thumb_url');


        datamsg(200, '成功', ['goodsinfo' => $goodsData, 'shopinfos' => $shopData], false);
    }

    /**
     * 获取商品sku规格信息
     *
     * input('id') goods_shop.id 商品ID
     *
     * @return void
     * @throws DbException
     */
    public function goodsSpecInfo()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data'], false);
        }

        $id = (int)input('post.id');
        if (empty($id)) {
            datamsg(400, '请输入关联id', ['status' => 400], false);
        }

        $goodsShop = (function () use ($id): GoodsShop {
            $goods = GoodsShop::fetchByID($id);
            if ($goods === null) {
                datamsg(400, '商品不存在', ['status' => 400], false);
            }

            if (!$goods->isOnSale()) {
                datamsg(400, '商品已下架', ['status' => 400], false);
            }

            return $goods;
        })();

        // 检查店铺状态
        (function () use ($goodsShop): Shops {
            $shop = Shops::fetchByID($goodsShop->shop_id);
            if (!$shop) {
                datamsg(400, '店铺不存在', ['status' => 400], false);
            }

            // 自营商品 自营保证金未支付
            if ($goodsShop->isOwnedBySelf() && ApplyConfig::selfDepositRequired() && !ShopAdmin::isSelfDepositPaidByShopID($shop->id)) {
                datamsg(400, '商品已下架', ['status' => 400], false);
            }

            return $shop;
        })();

        // 商品数据
        $goodsData = (function () use ($goodsShop) {
            $data = array_merge(
                $goodsShop->visible(['id', 'goods_id', 'shop_id', 'sale'])->toArray(),
                $goodsShop->goods->visible(['cate_id', 'market_price', 'sku', 'hasoption'])->toArray(),
                [
                    'thumb_url'     => url_format($goodsShop->goods->thumb_url),
                    'price'         => $goodsShop->getDisplayPrice(),
                    'total'         => $goodsShop->getAllStock(),
                    'attr'          => array_map(
                        fn(GoodsSpec $goodsSpec) => [
                            'spec' => $goodsSpec->title,
                            'item' => array_map(
                                fn(GoodsSpecItem $goodsSpecItem) => array_merge(
                                    $goodsSpecItem->visible(['spec_id', 'title'])->toArray(),
                                    [
                                        'item_id' => $goodsSpecItem->id,
                                        'thumb'   => url_format($goodsSpecItem->thumb)
                                    ]
                                ),
                                $goodsSpec->goods_spec_items
                            )
                        ],
                        $goodsShop->getGoodsSpecs()
                    ),
                    'attr_price'    => array_map(
                        function (GoodsOption $goodsOption) use ($goodsShop) {
                            // 前端一定要用 降序，否则多规格认不到
                            $itemID = (function (array $specAttr) {
                                rsort($specAttr);
                                return implode('_', $specAttr);
                            })($goodsOption->getSpecItemIDs());

                            $data = [
                                'id'           => $goodsShop->getShopGoodsOptionIDByOptionID($goodsOption->id),
                                'shop_id'      => $goodsShop->shop_id,
                                'goods_id'     => $goodsShop->goods_id,
                                'option_id'    => $goodsOption->id,
                                'item_id'      => $itemID,
                                'title'        => $goodsOption->title,
                                'price'        => $goodsShop->getSpecAttrSalePrice($goodsOption->getGoodsSpecAttr()),
                                'market_price' => $goodsOption->market_price,
                                'sku'          => $goodsOption->sku,
                                'stock'        => $goodsShop->getSpecAttrStock($goodsOption->getGoodsSpecAttr()),
                            ];

                            // 计算折扣百分比、税费
                            $data['discount_ratio'] = moneyCalculator()->percentageDifference($data['price'], $data['market_price']);
                            $data['tax_price']      = $goodsShop->calculateTaxFee($data['price']);

                            // 金额格式化
                            return array_merge($data, moneyFormatAmounts(
                                array_intersect_key($data, array_flip(['price', 'market_price', 'tax_price']))
                            ));
                        },
                        $goodsShop->getGoodsOptions(),
                    ),
                    'formatSkuList' => array_reduce(
                        $goodsShop->getGoodsOptions(),
                        function (array $carry, GoodsOption $goodsOption) use ($goodsShop) {
                            // 判断 没有库存 不展示
                            if (!$goodsShop->isSpecAttrStockSufficient($goodsOption->getGoodsSpecAttr())) {
                                return $carry;
                            }

                            // 获取规格项
                            $carry[] = [
                                'id'    => $goodsOption->id,
                                'specs' => array_map(
                                    fn(GoodsSpecItem $goodsSpecItem) => $goodsSpecItem->title,
                                    $goodsShop->getGoodsSpecItemsByOptionID($goodsOption->id)
                                ),
                            ];
                            return $carry;
                        },
                        []
                    ),
                ]
            );

            // 计算税费
            $data['tax_price'] = $goodsShop->calculateTaxFee($data['price']);

            // 金额格式化
            return array_merge($data, moneyFormatAmounts(
                array_intersect_key($data, array_flip(['price', 'market_price', 'tax_price', 'default_freight']))
            ));
        })();

        datamsg(200, '成功', ['goodsinfo' => $goodsData], false);
    }

    /**
     * 商品推荐列表
     *
     * input('rows') 条数
     *
     * @return void
     * @throws DbException
     */
    public function recommend()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data'], false);
        }

        $rows = min((int)input('post.rows'), 100) ?: 6;

        $paginate = (function () {
            $query = GoodsShop::newModelQuery()
                ->whereByOnSale()
                ->whereByShopOpened();
            // 自营保证金
            if (ApplyConfig::selfDepositRequired()) {
                $query->whereBySelfDepositPaid();
            }

            /** @use GoodsShop::scopeWhereByRecommend() */
            $query->whereByRecommend()
                ->orderRaw('RAND()');

            return $query;
        })()
            ->with([
                GoodsShop::RELATION_GOODS => [
                    \app\internal\model\Goods::RELATION_GOODS_LANG_NAMES,
                    \app\internal\model\Goods::RELATION_GOODS_OPTIONS,
                ],
                GoodsShop::RELATION_GOODS_OPTION_SHOPS
            ])
            ->paginate($rows);

        $goodsData = $paginate->each((function () use ($paginate) {
            $goodsIconFetcher = GoodsIcon::createIDFetcher(...array_reduce(
                $paginate->items(),
                fn(array $carry, GoodsShop $goodsShop) => array_merge($carry, $goodsShop->goods->getIconIDs()),
                []
            ));

            return function (GoodsShop &$goodsShop) use ($goodsIconFetcher) { // TODO 不明白为什么要用分页
                $data = array_merge(
                    $goodsShop->visible(['id', 'goods_id', 'shop_id', 'sale'])->toArray(),
                    [
                        'icon_id'    => $goodsShop->goods->icon_id,
                        'hasoption'  => $goodsShop->goods->hasoption,
                        'goods_name' => $goodsShop->goods->getGoodsLangName($this->langID()),
                        'thumb_url'  => url_format($goodsShop->goods->thumb_url),
                        'price'      => $goodsShop->getDisplayPrice(),
                    ]
                );
                if (!empty($goodsShop->goods->getIconIDs())) {
                    $data['goods_icon'] = array_reduce($goodsShop->goods->getIconIDs(), function (array $carry, int $iconID) use ($goodsIconFetcher) {
                        $icon = $goodsIconFetcher->fetch($iconID);
                        return $icon ? array_merge($carry, [$icon['type'] => $icon['img']]) : $carry;
                    }, []);
                }

                // 金额格式化
                $goodsShop = array_merge($data, moneyFormatAmounts(
                    array_intersect_key($data, array_flip(['price']))
                ));
                return $goodsShop;
            };
        })());

        datamsg(200, '成功', $goodsData, false);
    }

    /**
     * 根据分类获取商品列表
     *
     * input('cate_id')   分类ID
     * input('page')      页码
     * input('page_size') 每页条数
     * input('sort_name') 排序字段
     * input('sort_type') 排序方式
     * input('min_price') 最小金额
     * input('max_price') 最大金额
     *
     * @return void
     * @throws DbException
     */
    public function getCategoryGoodsList()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data'], false);
        }

        $validate = new GoodsGetCategoryGoodsListValidate();
        if (!$validate->check(input('post.'))) {
            datamsg(400, $validate->getError(), ['status' => 400], false);
        }
        unset($validate);

        $cateID   = (int)input('post.cate_id');
        $page     = max((int)input('post.page'), 1);
        $pageSize = min(max((int)input('post.page_size', 10), 1), 100);
        $keyword = trim(input('post.keyword')) ?: null;
        $minPrice = input('post.min_price') ? (float)input('post.min_price') : null;
        $maxPrice = input('post.max_price') ? (float)input('post.max_price') : null;
        $sortName = input('post.sort_name') ? trim(input('post.sort_name')) : 'recommend';
        $sortType = input('post.sort_type') ? trim(input('post.sort_type')) : 'desc';

        $category = (function () use ($cateID): Category {
            $category = Category::fetchById($cateID);
            if (!$category) {
                datamsg(400, '分类信息参数错误', ['status' => 400], false);
            }
            return $category;
        })();

        $shopGoodsQuery = function () {
            $query = GoodsShop::newModelQuery()
                ->whereByOnSale()
                ->whereByShopOpened();
            // 自营保证金
            if (ApplyConfig::selfDepositRequired()) {
                $query->whereBySelfDepositPaid();
            }
            return $query;
        };

        $alias = \app\api\model\Goods::modelName();
        $query = \app\api\model\Goods::newModelQuery()
            ->alias($alias)
            ->where(function (Query $query) use ($alias, $shopGoodsQuery) {
                $query->whereExists($shopGoodsQuery()->fetchSql()->whereExp("goods_id", "= `{$alias}`.id")->column('1'));
            })
            ->whereIn('cate_id', [$category->id, ...array_map(fn($category) => $category->id, Category::fetchAllChildren($category->id))]);

        // 关键字搜索
        (function () use ($query, $keyword) {
            if ($keyword !== null) {
                $query->whereByGoodsNameMatch(explode(' ', $keyword));
            }
        })();

        // 价格
        (function () use ($query, $minPrice, $maxPrice, $alias, $shopGoodsQuery) {
            if ($minPrice !== null || $maxPrice !== null) {
                if ($minPrice !== null && $maxPrice !== null && $minPrice > $maxPrice) {
                    datamsg(400, '最低价格需小于最大价格', ['status' => 400], false);
                }

                $query->where(function (Query $query) use ($minPrice, $maxPrice, $alias, $shopGoodsQuery) {
                    $query->whereExists($shopGoodsQuery()->whereByDisplayPriceBetween($minPrice, $maxPrice)->fetchSql()->whereExp("goods_id", "= `{$alias}`.id")->column('1'));
                });
            }
        })();

        // 排序
        (function () use ($query, $sortName, $sortType, $alias, $shopGoodsQuery) {
            switch ($sortName) {
                case 'recommend':
                    $query->order('is_recommend', 'DESC');
                    break;
                case 'sale':
                    $query->order('sale_num', 'DESC');
                    break;
                case 'price':
                    $query->join(
                        $shopGoodsQuery()->withDisplayPrice('min(`display_price`) as `goods_display_price`, `goods_id`')->group('goods_id')->buildSql() . ' `goods_display_price`',
                        "`goods_display_price`.`goods_id` = `{$alias}`.`id`"
                    )
                        ->orderRaw("`goods_display_price`.`goods_display_price` " . $sortType ?: 'asc');
                    break;
                case 'new':
                default:
                    $query->order('id', 'DESC');
                    break;
            }
        })();

        $paginate = $query->with([\app\api\model\Goods::RELATION_GOODS_LANG_NAMES])
            ->paginate(['list_rows' => $pageSize, 'page' => $page]);

        $goodsDate = $paginate->each((function () use ($paginate, $shopGoodsQuery) {
            $goodsShops = (function () use ($paginate, $shopGoodsQuery) {
                return $shopGoodsQuery()->whereIn('goods_id', array_column($paginate->items(), 'id'))
                    ->with([
                        GoodsShop::RELATION_GOODS => [\app\internal\model\Goods::RELATION_GOODS_OPTIONS],
                        GoodsShop::RELATION_GOODS_OPTION_SHOPS,
                    ])
                    ->select();
            })();

            $avgStars = \app\api\model\Comment::fetchAvgGoodsStarsByGoodsIDS(...array_column($paginate->items(), 'id'));

            return function (\app\api\model\Goods &$goods) use ($avgStars, $goodsShops) {
                /** @var GoodsShop[] $goodsShops */
                $goodsShops = array_filter($goodsShops, fn(GoodsShop $goodsShop) => $goodsShop->goods_id === $goods->id);

                $goods = array_merge(
                    $goods->visible(
                        ['id', 'shop_id', 'market_price', 'cost_price', 'zs_price', 'hasoption', 'sale_num', 'leixing', 'is_live']
                    )->toArray(),
                    [
                        'goods_id'      => $goods->id,
                        'goods_name'    => $goods->getGoodsLangName($this->langID()),
                        // 'thumb_url'     => url_format($goods->thumb_url),
                        'thumb_url'     => ImageUrlHandlerService::getAdjustedImageUrl($goods->thumb_url),
                        'goodsType'     => 2,
                        'star'          => \app\api\model\Comment::avgStarFormat((float)$avgStars[$goods->id]),
                        'shop_price'    => count($goodsShops) !== 0
                            ? count($goodsShops) === 1 ? current($goodsShops)->getDisplayPrice() : min(...array_map(fn(GoodsShop $goodsShop) => $goodsShop->getDisplayPrice(), $goodsShops))
                            : $goods->shop_price,
                        'single'        => count($goodsShops) === 1 ? 1 : 0,
                        'goods_shop_id' => count($goodsShops) === 1 ? current($goodsShops)->id : 0,
                        // 最低售价
                        'min_price'    => count($goodsShops) > 1 ? min(...array_map(fn(GoodsShop $goodsShop) => $goodsShop->getDisplayPrice(), $goodsShops)) : $goods->min_price,
                        // 最高售价
                        'max_price'    => count($goodsShops) > 1 ? max(...array_map(fn(GoodsShop $goodsShop) => $goodsShop->getDisplayPrice(), $goodsShops)) : $goods->max_price,
                        'coupon'        => 0,
                        'is_activity'   => 0,
                    ]
                );

                $goods['discount_ratio'] = moneyCalculator()->percentageDifference($goods['shop_price'], $goods['market_price']);

                // 金额格式化
                return array_merge($goods, moneyFormatAmounts(
                    array_intersect_key((array)$goods, array_flip(['price', 'market_price', 'shop_price', 'min_price', 'max_price']))
                ));
            };
        })());

        $resultData = [
            'goodres' => $goodsDate->toArray(),
        ];

        if ($page === 1) {
            $resultData['cates']    = [
                'id'        => $category->id,
                'cate_name' => $category->getLangName($this->langID()),
            ];
            $resultDate['brandres'] = [];
            $resultDate['shaixuan'] = [];
        }

        datamsg(200, '获取商品信息成功', $resultData, false);
    }
}
