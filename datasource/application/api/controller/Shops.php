<?php

namespace app\api\controller;

use app\api\model\ApplyConfig;
use app\api\model\CollShops;
use app\api\model\Coupon;
use app\api\model\GoodsIcon;
use app\api\model\GoodsShop;
use app\api\model\GoodsShopSearch;
use app\api\model\MemberCoupon;
use app\api\model\ShopAdmin;
use app\api\model\ShopBanner;
use app\api\model\ShopCate;
use app\api\model\ShopContent;
use app\api\model\ShopTag;
use app\api\validate\ShopsGoods as ShopsGoodsValidate;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\Exception;
use think\exception\DbException;
use function app\internal\moneyCalculator;
use function app\internal\moneyFormatAmounts;

class Shops extends Common
{
    /**
     * 店铺详情
     *
     * input('shop_id') 店铺id
     *
     * @return void
     * @throws DbException
     * @throws Exception
     */
    public function info()
    {
        $tokenRes = $this->checkToken((string)input('post.token') ? 1 : 0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data'], false);
        }
        $uid = (int)$tokenRes['user_id'] ?: null;

        $id = (int)input('post.id') ?: null;

        $shop = (function () use ($id): \app\api\model\Shops {
            if (empty($id)) {
                datamsg(400, '请输入店铺id', ['status' => 400], false);
            }

            $shop = \app\api\model\Shops::fetchByID($id);
            if (!$shop) {
                datamsg(400, '店铺不存在', ['status' => 400], false);
            }

            return $shop;
        })();

        $shopData = array_merge(
            $shop->visible(['id', 'shop_name', 'open_status', 'zonghe_fen', 'goods_fen', 'fw_fen', 'wuliu_fen', 'tag_id', 'sale_num'])->toArray(),
            [
                'logo'        => url_format($shop->logo),
                'content'     => (function () use ($shop): string {
                    $shopContent = ShopContent::FetchByShopId($shop->id);
                    return $shopContent ? $shopContent->content : '';
                })(),
                'shop_icon'   => $shop->tag_id ? ShopTag::fetchTagIconURLByID($shop->tag_id) : '',
                'is_holiday'  => \app\api\model\ShopVacation::isInVacationByShopID($shop->id),
                'banner_list' => array_map(
                    fn(ShopBanner $banner) => array_merge(
                        $banner->visible(['id', 'shop_id', 'title', 'type', 'sort'])->toArray(),
                        ['img' => url_format($banner->img)]
                    ),
                    ShopBanner::fetchListByShopId($shop->id, $this->client()->isMobile() ? ShopBanner::TYPE_APP : ShopBanner::TYPE_WEB),
                ),
                'is_follow'   => $uid && CollShops::userIsFollowShop($uid, $shop->id),
            ]
        );

        // 优惠券
        $couponData = (function () use ($shop, $uid) {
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
                        $coupon->visible(['id', 'shop_id', 'man_price', 'dec_price', 'start_time', 'end_time', 'num'])->toArray(),
                        [
                            'name'            => lang(lang(Coupon::COUPON_TYPE_NAME)),
                            'start_time_date' => $coupon->getStartAt() ? $coupon->getStartAt()->format('Y-m-d') : '',
                            'end_time_date'   => $coupon->getExpireAt() ? $coupon->getExpireAt()->format('Y-m-d') : '',
                            'is_collect'      => isset($userIsOwnCoupons[$coupon->id]) && $userIsOwnCoupons[$coupon->id] ? 1 : 0,
                        ]
                    );

                    // 金额格式化
                    return array_merge($data, moneyFormatAmounts(
                        array_intersect_key($data, array_flip(['man_price', 'dec_price']))
                    ));
                },
                $coupons
            );
        })();

        datamsg(200, '获取成功', ['info' => $shopData, 'coupon' => $couponData], false);
    }

    /**
     * 店铺商品列表
     *
     * input('id') 店铺id
     * input('page') 页码
     * input('page_size') 每页显示条数
     * input('keyword') 搜索关键字
     * input('cid') 店铺分类id
     * input('min_price') 最低价格
     * input('max_price') 最高价格
     * input('sort_name') 排序名称,recommend推荐 sale销量,new时间,price价格
     * input('sort_type') 排序类型,desc降序,asc升序
     *
     */
    public function goods()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data'], false);
        }

        $shop = (function (): \app\api\model\Shops {
            $id = (int)input('post.id');
            if (empty($id)) {
                datamsg(400, '请输入店铺id', ['status' => 400], false);
            }

            $shop = \app\api\model\Shops::fetchByID($id);
            if (!$shop) {
                datamsg(400, '店铺不存在', ['status' => 400], false);
            }

            return $shop;
        })();

        $validate = new ShopsGoodsValidate();
        if (!$validate->check(input('post.'))) {
            datamsg(400, $validate->getError(), ['status' => 400], false);
        }
        unset($validate);

        $page     = max((int)input('post.page'), 1);
        $pageSize = input('?post.page_size') ? min((int)input('post.page_size'), 100) : 10;

        // 清理 emoji
        // $keyword        = Emoji::cleanEmoji(trim((string)input('post.keyword')));
        $keyword        = trim((string)input('post.keyword')) ?: null;
        $shopCategoryID = input('post.cid') ? (int)input('post.cid') : null;
        $minPrice       = input('post.min_price') ? (float)input('post.min_price') : null;
        $maxPrice       = input('post.max_price') ? (float)input('post.max_price') : null;
        $sortName       = input('post.sort_name') ? trim(input('post.sort_name')) : null;
        $sortType       = input('post.sort_type') ? trim(input('post.sort_type')) : null;

        $query = (function () use ($shop) {
            $query = GoodsShop::newModelQuery()
                ->whereByOnSale()
                ->where('shop_id', $shop->id);
            // 自营保证金
            if (ApplyConfig::selfDepositRequired() && !ShopAdmin::isSelfDepositPaidByShopID($shop->id)) {
                $query->whereByOwnedBySelf(false);
            }

            return $query;
        })();

        // 店铺分类
        (function () use ($query, $shopCategoryID) {
            if ($shopCategoryID) {
                $query->whereByShopCategory($shopCategoryID);
            }
        })();

        // 关键字
        (function () use ($query, $keyword) {
            if ($keyword) {
                /** @use GoodsShopSearch::scopeByKeywordsMatch() */
                $query->whereByGoodsNameMatch(explode(' ', $keyword));
            }
        })();

        // 价格
        (function () use ($query, $minPrice, $maxPrice) {
            if ($minPrice !== null || $maxPrice !== null) {
                if ($minPrice !== null && $maxPrice !== null && $minPrice > $maxPrice) {
                    datamsg(400, '最低价格需小于最大价格', ['status' => 400], false);
                }

                /** @use GoodsShopSearch::scopeByPriceBetween() */
                $query->whereByDisplayPriceBetween($minPrice, $maxPrice);
            }
        })();

        // 字段 排序
        (function () use ($query, $sortName, $sortType) {
            if ($sortName !== null) {
                switch ($sortName) {
                    case 'recommend':
                        $query->order('rec_sort', 'DESC');
                        break;
                    case 'sale':
                        $query->order('sale', 'DESC');
                        break;
                    case 'new':
                        $query->order('id', 'DESC');
                        break;
                    case 'price':
                        $query->sortByDisplayPrice($sortType === 'asc');
                }
            }
        })();

        $query->order('id', 'desc');

        $paginate  = $query->with([
            GoodsShop::RELATION_GOODS => [
                \app\api\model\Goods::RELATION_GOODS_LANG_NAMES,
                \app\api\model\Goods::RELATION_GOODS_OPTIONS,
            ],
            GoodsShop::RELATION_GOODS_OPTION_SHOPS
        ])
            ->paginate(['list_rows' => $pageSize, 'page' => $page]);
        $goodsData = $paginate->each((function () use ($paginate) {
            $goodsIconFetcher = GoodsIcon::createIDFetcher(...array_reduce(
                $paginate->items(),
                fn(array $carry, GoodsShop $goodsShop) => array_merge($carry, $goodsShop->goods->getIconIDs()),
                []
            ));
            $avgStars         = \app\api\model\Comment::fetchAvgGoodsStarsByGoodsIDS(...array_column($paginate->items(), 'goods_id'));
            return function (GoodsShop &$goodsShop) use ($goodsIconFetcher, $avgStars) {
                $goodsShop = array_merge(
                    $goodsShop->visible(['id', 'shop_id', 'goods_id'])->toArray(),
                    $goodsShop->goods->visible(['search_keywords', 'market_price', 'shop_price', 'icon_id', 'hasoption'])->toArray(),
                    [
                        'goods_name' => $goodsShop->goods->getGoodsLangName($this->langID()),
                        'thumb_url'  => url_format($goodsShop->goods->thumb_url),
                        'price'      => $goodsShop->getDisplayPrice(),
                        'sale_num'   => $goodsShop->sale,
                        'goods_icon' => array_reduce($goodsShop->goods->getIconIDs(), function (array $carry, int $iconID) use ($goodsIconFetcher) {
                            $icon = $goodsIconFetcher->fetch($iconID);
                            return $icon ? array_merge($carry, [$icon['type'] => $icon['img']]) : $carry;
                        }, []),
                        'star'       => \app\api\model\Comment::avgStarFormat((float)$avgStars[$goodsShop->goods_id]),
                    ],
                );

                // 计算折扣百分比
                $goodsShop['discount_ratio'] = moneyCalculator()->percentageDifference($goodsShop['price'], $goodsShop['market_price']);

                // 金额格式化
                return array_merge($goodsShop, moneyFormatAmounts(
                    array_intersect_key((array)$goodsShop, array_flip(['market_price', 'shop_price', 'price']))
                ));

            };
        })());

        datamsg(200, '获取成功', $goodsData, false);
    }

    /**
     * 店铺分类
     *
     * input('id') 店铺id
     *
     * @return void
     * @throws DataNotFoundException
     * @throws ModelNotFoundException
     * @throws DbException
     */
    public function category()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data'], false);
        }

        $id = (int)input('post.id');
        if (empty($id)) {
            datamsg(400, '请输入店铺id', ['status' => 400], false);
        }
        $shop = (function () use ($id) {
            $shop = \app\api\model\Shops::fetchByID($id);
            if (!$shop) {
                datamsg(400, '店铺不存在', ['status' => 400], false);
            }

            return $shop;
        })();

        $data = (function () use ($shop) {
            $categoryTree = ShopCate::fetchTreeByShopID($shop->id);
            if (!$categoryTree) {
                return [];
            }

            return $categoryTree->toArray(fn(ShopCate $category) => [
                'id'        => $category->id,
                'cate_name' => $category->cate_name,
                'cate_pic'  => url_format($category->cate_pic),
                'child'     => [],
            ], 'child');
        })();

        datamsg(200, '获取成功', $data, false);
    }

    /**
     * 首页 店铺街
     *
     * @return void
     * @throws DbException
     * @throws DataNotFoundException
     * @throws ModelNotFoundException
     */
    public function getRecommendShops()
    {
        // 验证api_token
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess'], $tokenRes['data'], false);
        }

        $shops = \app\api\model\Shops::fetchListByRecommend(10);

        $shopsData = array_map(function (\app\api\model\Shops $shop) {
            return array_merge(
                $shop->visible(['id', 'shop_name', 'contacts', 'telephone', 'zalo', 'sale_num'])->toArray(),
                [
                    'logo' => url_format($shop->logo),
                    // TODO 前端没有使用，而且影响性能
                    // 'goods_list' => array_map(
                    //     function(GoodsShop $goods) {
                    //         return [
                    //             'id' => $goods->id,
                    //             'goods_name' => $goods->getGoodsName(),
                    //             'thumb_url' => url_format($goods->getThumbURL(), \app\api\model\Config::getValue('weburl')),
                    //             'shop_price' => $goods->getDisplayPrice(),
                    //             'min_price' => $goods->getLowestSalePrice(),
                    //         ];
                    //     },
                    //     (array)GoodsShop::shopRecommend($shop->id)->limit(3)->select(),
                    // ),
                ]
            );
        }, $shops);

        datamsg(200, '获取成功', $shopsData);
    }
}
