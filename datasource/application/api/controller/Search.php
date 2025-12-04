<?php

namespace app\api\controller;

use app\api\model\ApplyConfig;
use app\api\model\CollShops;
use app\api\model\GoodsIcon;
use app\api\model\GoodsShop;
use app\api\model\SearchHot;
use app\api\model\Shops;
use app\api\model\ShopTag;
use app\api\model\UserSearch;
use app\api\validate\Search as SearchValidate;
use think\db\Query;
use think\Log;
use function app\internal\moneyCalculator;
use function app\internal\moneyCurrency;
use function app\internal\moneyFormatAmounts;

class Search extends Common
{
    /**
     * 会员搜索记录
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function search_record()
    {
        $tokenRes = $this->checkToken((string)input('post.token') ? 1 : 0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data'], false);
        }
        $uid = (int)$tokenRes['user_id'] ?: null;

        /** @var UserSearch[] $userSearches */
        $userSearches = (function () use ($uid): array {
            if (!$uid) {
                return [];
            }

            return UserSearch::fetchRecentListByUid($uid, 10);
        })();

        $hotSearches = SearchHot::fetchHotList(10);

        $data['user'] = array_column($userSearches, 'keyword');
        $data['hot']  = array_map(fn(SearchHot $item) => $item->getLangKeyword($this->langID()), $hotSearches);

        datamsg(200, '成功', $data, false);
    }

    /**
     * 搜索商品
     * @param $keyword，关键字
     * @param $sort_name，排序名称：sale销量，new新品，price价格，recommend推荐，zonghe综合
     * @param $sort_type，排序类型：desc降序，asc升序
     * @param $page，页码数
     * @param $min_price，价格搜索最小价格
     * @param $max_price，价格搜索最大价格
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function searchGoods()
    {
        $tokenRes = $this->checkToken((string)input('post.token') ? 1 : 0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data'], false);
        }

        $uid = (int)$tokenRes['user_id'] ?: null;

        $validate = new SearchValidate();
        if (!$validate->scene(SearchValidate::SCENE_GOODS)->check(input('post.'))) {
            datamsg(400, $validate->getError(), ['status' => 400], false);
        }
        unset($validate);


        $page        = max((int)input('post.page'), 1);
        $pageSize    = min(max((int)input('post.page_size', 10), 1), 100);
        $keywordName = trim(input('post.keyword_name')) ?: null;
        $minPrice    = input('post.min_price') ? (float)input('post.min_price') : null;
        $maxPrice    = input('post.max_price') ? (float)input('post.max_price') : null;
        $sortName    = input('post.sort_name') ?: null;
        $sortType    = input('post.sort_type') ?: null;
        $categoryID  = input('post.cid') ? (int)input('post.cid') : null;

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
            });

        // 关键字搜索
        (function () use ($query, $keywordName) {
            if ($keywordName !== null) {
                $query->whereByGoodsNameMatch(explode(' ', $keywordName));
            }
        })();

        // 分类查询
        (function () use ($query, $categoryID) {
            if ($categoryID) {
                $query->whereByCategory($categoryID);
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
                case 'zonghe':
                    $query->order('zonghe_lv', 'DESC');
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

        $resultData = $paginate->each((function () use ($paginate, $shopGoodsQuery) {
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
                        ['id', 'shop_id', 'search_keywords', 'market_price', 'sale_num', 'hasoption']
                    )->toArray(),
                    [
                        'goods_name'    => $goods->getGoodsLangName($this->langID()),
                        'thumb_url'     => url_format($goods->thumb_url),
                        'currency'      => moneyCurrency()->symbol(),
                        'goodsType'     => 2,
                        'goods_id'      => $goods->id,
                        'star'          => \app\api\model\Comment::avgStarFormat((float)$avgStars[$goods->id]),
                        'price'         => $goods->shop_price,
                        'shop_price'    => count($goodsShops) !== 0
                            ? count($goodsShops) === 1 ? current($goodsShops)->getDisplayPrice() : min(...array_map(fn(GoodsShop $goodsShop) => $goodsShop->getDisplayPrice(), $goodsShops))
                            : $goods->shop_price,
                        'single'        => count($goodsShops) === 1 ? 1 : 0,
                        'goods_shop_id' => count($goodsShops) === 1 ? current($goodsShops)->id : 0,
                        // 最低售价
                        'min_price'    => count($goodsShops) > 1 ? min(...array_map(fn(GoodsShop $goodsShop) => $goodsShop->getDisplayPrice(), $goodsShops)) : $goods->min_price,
                        // 最高售价
                        'max_price'    => count($goodsShops) > 1 ? max(...array_map(fn(GoodsShop $goodsShop) => $goodsShop->getDisplayPrice(), $goodsShops)) : $goods->max_price,
                    ]
                );

                $goods['discount_ratio'] = moneyCalculator()->percentageDifference($goods['shop_price'], $goods['market_price']);

                // 金额格式化
                return array_merge($goods, moneyFormatAmounts(
                    array_intersect_key((array)$goods, array_flip(['price', 'market_price', 'shop_price', 'min_price', 'max_price']))
                ));
            };
        })());

        try {
            if ($paginate->count() > 0 && $keywordName !== null && $uid !== null) {
                UserSearch::addRecord($uid, $keywordName);
            }
        } catch (\Exception $e) {
            // 记录日志
            Log::notice($e);
        }

        datamsg(200, '成功', $resultData, false);
    }

    /**
     * SKU二级列表
     * @param $goods_id，商品ID
     * @param $sort_name，排序名称 ,sale销量,zonghe综合,price价格
     * @param $sort_type，排序类型 ,desc降序,asc升序
     * @return void
     * @throws \think\exception\DbException
     */
    public function shopGoods()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data'], false);
        }

        $validate = new SearchValidate();
        if (!$validate->scene(SearchValidate::SCENE_SHOP_GOODS)->check(input('post.'))) {
            datamsg(400, $validate->getError(), ['status' => 400], false);
        }
        unset($validate);

        $goods_id = (int)input('post.goods_id');
        $page     = max((int)input('post.page'), 1);
        $pageSize = min(max((int)input('post.page_size', 10), 1), 100);
        $minPrice = input('post.min_price') ? (float)input('post.min_price') : null;
        $maxPrice = input('post.max_price') ? (float)input('post.max_price') : null;
        $sortName = input('post.sort_name') ?: null;
        $sortType = input('post.sort_type') ?: null;

        $query = (function () {
            $query = GoodsShop::newModelQuery()
                ->whereByOnSale()
                ->whereByShopOpened();

            // 自营保证金
            if (ApplyConfig::selfDepositRequired()) {
                $query->whereBySelfDepositPaid();
            }

            return $query;
        })()
            ->where('goods_id', $goods_id);

        // 价格
        (function () use ($query, $minPrice, $maxPrice) {
            if ($minPrice !== null || $maxPrice !== null) {
                if ($minPrice !== null && $maxPrice !== null && $minPrice > $maxPrice) {
                    datamsg(400, '最低价格需小于最大价格', ['status' => 400], false);
                }

                $query->whereByDisplayPriceBetween($minPrice, $maxPrice);
            }
        })();

        // 排序
        (function () use ($query, $sortName, $sortType) {
            switch ($sortName) {
                case 'recommend':
                    $query->sortByRecommend();
                    break;
                case 'sale':
                    $query->orderRaw("`sale` DESC");
                    break;
                case 'price':
                    $query->sortByDisplayPrice($sortType === 'asc');
                    break;
                case 'new':
                default:
                    $query->orderRaw("`id` DESC");
                    break;
            }
        })();

        $paginate = $query->orderRaw("`id` DESC")
            ->paginate(['list_rows' => $pageSize, 'page' => $page]);

        $goodsData = $paginate->each((function () use ($paginate) {
            $avgStars         = \app\api\model\Comment::fetchAvgGoodsStarsByGoodsIDS(...array_column($paginate->items(), 'goods_id'));
            $goodsIconFetcher = GoodsIcon::createIDFetcher(...array_reduce(
                $paginate->items(),
                fn(array $carry, GoodsShop $goodsShop) => array_merge($carry, $goodsShop->goods->getIconIDs()),
                []
            ));

            return function (GoodsShop &$goodsShop) use ($avgStars, $goodsIconFetcher) {
                $data = array_merge(
                    array_merge(
                        $goodsShop->visible(['id', 'shop_id', 'goods_id'])->toArray(),
                        [
                            'price'    => $goodsShop->getDisplayPrice(),
                            'sale_num' => $goodsShop->sale,
                        ]
                    ),
                    [
                        'market_price' => $goodsShop->goods->market_price,
                        'shop_price'   => $goodsShop->goods->shop_price,
                        'icon_id'      => $goodsShop->goods->icon_id,
                        'goods_name'   => $goodsShop->goods->getGoodsLangName($this->langID()),
                        'thumb_url'    => url_format($goodsShop->goods->thumb_url),
                        'hasoption'    => $goodsShop->isMultipleOption() ? \app\internal\model\Goods::HAS_OPTION_TRUE : \app\internal\model\Goods::HAS_OPTION_FALSE,
                    ],
                    [
                        'goodsType' => 1,
                        'star'      => \app\api\model\Comment::avgStarFormat((float)$avgStars[$goodsShop->goods_id]),
                        'currency'  => moneyCurrency()->symbol(),
                    ],
                );

                if (!empty($goodsShop->goods->getIconIDs())) {
                    $data['goods_icon'] = array_reduce($goodsShop->goods->getIconIDs(), function (array $carry, int $iconID) use ($goodsIconFetcher) {
                        $icon = $goodsIconFetcher->fetch($iconID);
                        return $icon ? array_merge($carry, [$icon['type'] => $icon['img']]) : $carry;
                    }, []);
                }

                $data['discount_ratio'] = moneyCalculator()->percentageDifference($data['price'], $data['market_price']);

                // 金额格式化
                $goodsShop = array_merge($data, moneyFormatAmounts(
                    array_intersect_key($data, array_flip(['price', 'market_price', 'shop_price']))
                ));
                return $goodsShop;
            };
        })());

        datamsg(200, '成功', $goodsData, false);
    }

    /**
     * 搜索店铺
     * @param $keyword，关键字
     * @param $page，页码数
     * @param $sort_name，排序名称 ,sale销量,evaluate好评
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function searchShop()
    {
        $tokenRes = $this->checkToken((string)input('post.token') ? 1 : 0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data'], false);
        }

        $uid = (int)$tokenRes['user_id'] ?: null;

        $validate = new SearchValidate();
        if (!$validate->scene(SearchValidate::SCENE_SHOP)->check(input('post.'))) {
            datamsg(400, $validate->getError(), ['status' => 400], false);
        }
        unset($validate);

        $page     = max((int)input('post.page'), 1);
        $pageSize = min(max((int)input('post.page_size', 10), 1), 100);
        $keyword  = trim(input('post.keyword')) ?: null;
        $sortName = input('post.sort_name') ?: null;

        $query = (function () {
            $query = Shops::newModelQuery()
                ->whereByOpened();

            // 入驻保证金
            if (ApplyConfig::entryDepositRequired()) {
                $query->whereByEntryDepositPaid();
            }

            return $query;
        })();

        // 关键字
        (function () use ($query, $keyword) {
            if ($keyword !== null) {
                $query->whereByShopNameMatch(explode(' ', $keyword));
            }
        })();

        // 排序
        (function () use ($query, $sortName) {
            switch ($sortName) {
                case 'sale':
                    $query->order('sale_num', 'DESC');
                    break;
                case 'evaluate':
                    $query->order('zonghe_fen', 'DESC');
                    break;
                default:
                    $query->order('sort', 'DESC');
                    $query->order('id', 'DESC');
                    break;
            }
        })();

        $paginate = $query->paginate(['list_rows' => $pageSize, 'page' => $page]);

        $resultDate = $paginate->each((function () use ($paginate, $uid) {
            $userIsFollowShops = $uid ? CollShops::userIsFollowShops($uid, ...array_column($paginate->items(), 'id')) : [];
            $shopTagFetcher    = ShopTag::createIDFetcher(...array_filter(array_column($paginate->items(), 'tag_id')));
            return function (Shops &$shop) use ($userIsFollowShops, $shopTagFetcher) {
                $item                = $shop->visible(['id', 'shop_name', 'zonghe_fen', 'open_status', 'tag_id', 'sale_num'])->toArray();
                $item['open_status'] = $shop->isOpened() ? Shops::OPEN_STATUS_TRUE : Shops::OPEN_STATUS_FALSE;
                $item['logo']        = url_format($shop->logo);
                $item['is_follow']   = $userIsFollowShops[$shop->id] ? 1 : 0;
                $item['is_holiday']  = \app\api\model\ShopVacation::isInVacationByShopID($shop->id) ? 1 : 0;
                $item['shop_icon']   = $shop->tag_id && $shopTagFetcher->fetch($shop->tag_id) ? $shopTagFetcher->fetch($shop->tag_id)->img : '';
                $item['goods']       = (function () use ($shop) {
                    $shopGoodsList = (function () {
                        $query = GoodsShop::newModelQuery()
                            ->with([GoodsShop::RELATION_GOODS => [\app\internal\model\Goods::RELATION_GOODS_LANG_NAMES]])
                            ->whereByOnSale()
                            ->order('id', 'DESC')
                            ->limit(4);

                        // 自营保证金
                        if (ApplyConfig::selfDepositRequired()) {
                            $query->whereBySelfDepositPaid();
                        }

                        return $query;
                    })()
                        ->where('shop_id', $shop->id)
                        ->select();


                    return array_map(function (GoodsShop $goodsShop) {
                        return array_merge(
                            $goodsShop->visible(['id', 'shop_id', 'goods_id'])->toArray(),
                            [
                                'goods_name' => $goodsShop->goods->getGoodsLangName($this->langID()),
                                'thumb_url'  => url_format($goodsShop->goods->thumb_url),
                            ],
                        );
                    }, (array)$shopGoodsList);
                })();

                $shop = $item;
                return $shop;
            };
        })());

        try {
            if ($paginate->count() > 0 && $keyword !== null && $uid !== null) {
                UserSearch::addRecord($uid, $keyword);
            }
        } catch (\Exception $e) {
            // 记录日志
            Log::notice($e);
        }

        datamsg(200, '成功', $resultDate, false);
    }
}
