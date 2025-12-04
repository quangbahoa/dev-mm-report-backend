<?php

namespace app\api\controller;

use app\api\model\ApplyConfig;
use app\api\model\Coupon;
use app\api\model\GoodsShop;
use app\api\model\MemberCoupon;
use app\api\model\ShopAdmin;
use app\api\model\Shops;
use app\api\model\ShopVacation;
use app\api\validate\Cart as CartValidate;
use app\internal\model\GoodsSpecAttr;
use app\internal\model\traits\fetcher\Fetcher;
use think\Db;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\exception\DbException;
use think\Log;
use function app\internal\moneyFormatAmounts;

class Cart extends Common
{
    /**
     * 获取购物车商品列表接口
     *
     * @return void
     * @throws DataNotFoundException
     * @throws ModelNotFoundException
     * @throws DbException
     */
    public function index()
    {

        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }

        $userID = (int)$tokenRes['user_id']?:null;

        // 获取 user 购物车列表
        $carts = \app\api\model\Cart::fetchListByUser($userID);

        // 生成 返回值
        $result = new class($userID, $carts, $this->langID()) {
            private int     $userID;
            private array   $carts;
            private array   $_result;
            private Fetcher $_goodsFetcher;
            private Fetcher $_shopFetcher;
            private ?int    $langID;

            /**
             * @param int $userID
             * @param \app\api\model\Cart[] $carts
             */
            public function __construct(int $userID, array $carts, ?int $langID)
            {
                $this->userID = $userID;
                $this->carts  = $carts;
                $this->langID = $langID;
            }

            public function __invoke(): array
            {
                if (!isset($this->_result)) {
                    $res = ['shop' => [], 'out' => []];

                    // 店铺分组
                    $shopGroups = [];
                    foreach ($this->carts as $cart) {
                        // 步骤1: 过滤无效商品
                        $goods = $this->getGoods($cart->goods_shop_id);
                        if (!$goods) {
                            $res['out'][] = $this->createCartData($cart, GoodsShop::STATUS_OFF_SALE);
                            continue;
                        }

                        // 商品下架 || 商品规格属性不存在
                        if (!$goods->isOnSale() || !$goods->checkSpecAttr($cart->getGoodsSpecAttr())) {
                            $res['out'][] = array_merge(
                                $this->createCartData($cart, $goods->status),
                                $this->createGoodsData($goods, $cart->getGoodsSpecAttr(), true)
                            );
                            continue;
                        }

                        $shop = $this->getShop($goods->shop_id);
                        // 店铺关闭
                        if (!$shop || !$shop->isOpened() || ShopVacation::isInVacationByShopID($shop->id)) {
                            $res['out'][] = array_merge(
                                $this->createCartData($cart, $goods->status),
                                $this->createGoodsData($goods, $cart->getGoodsSpecAttr(), true)
                            );
                            continue;
                        }

                        // 自营商品 自营保证金未支付
                        if ($goods->isOwnedBySelf() && ApplyConfig::selfDepositRequired() && !ShopAdmin::isSelfDepositPaidByShopID($shop->id)) {
                            $res['out'][] = array_merge(
                                $this->createCartData($cart, $goods->status),
                                $this->createGoodsData($goods, $cart->getGoodsSpecAttr(), true)
                            );
                            continue;
                        }

                        // 步骤2: 店铺分组数据
                        if (!isset($shopGroups[$shop->id])) {
                            $shopGroups[$shop->id] = ['shop' => $shop];
                        }

                        $shopGroups[$shop->id]['items'][] = ['cart' => $cart, 'goods' => $goods];
                    }

                    // 步骤3: 生成数据
                    $res['shop'] = array_reduce(
                        $shopGroups,
                        (function () use ($shopGroups) {
                            // 创建店铺优惠券提供器
                            $shopCouponsProvider = $this->createShopCouponsProvider(array_keys($shopGroups));

                            // 步骤4: 生成数据
                            return function (array $carry, array $group) use ($shopCouponsProvider) {
                                // 生成店铺数据
                                $data = $this->createShopData($group['shop']);
                                /** @var array<array{'cart': \app\api\model\Cart, 'goods': GoodsShop}> $items */
                                $items = $group['items'];

                                // 商品排序，按有库存排在前面
                                usort($items, function (array $a, array $b) {
                                    $hasStock = function (\app\api\model\Cart $cart, GoodsShop $goods): bool {
                                        return $goods->isSpecAttrStockSufficient($cart->getGoodsSpecAttr());
                                    };

                                    $hasStock($b['cart'], $b['goods']) <=> $hasStock($a['cart'], $a['goods']);
                                });

                                // 生成商品数据
                                $data['goods'] = array_reduce($items, function (array $carry, array $item) {
                                    /** @var array{'cart': \app\api\model\Cart, 'goods': GoodsShop} $item */
                                    $goods = array_merge(
                                        $this->createCartData($item['cart'], $item['goods']->status),
                                        $this->createGoodsData($item['goods'], $item['cart']->getGoodsSpecAttr())
                                    );
                                    return array_merge($carry, [$goods]);
                                }, []);

                                // 关联 优惠券数据
                                $data['coupon_list'] = $shopCouponsProvider($data['shop_id']);

                                return array_merge($carry, [$data]);
                            };
                        })(),
                        []
                    );

                    $this->_result = $res;
                }

                return $this->_result;
            }

            private function createCartData(\app\api\model\Cart $cart, int $status): array
            {
                $data = array_merge(
                    $cart->visible(['goods_shop_id', 'goods_attr', 'num'])->toArray(),
                    [
                        'car_id' => $cart->id,
                        'goods_id' => 0,
                        'goods_name' => '',
                        'thumb_url' => url_format(''),
                        'price' => 0.00,
                        'status' => $status,
                        'selected' => 0,
                        'selectedEdit' => 0,
                    ]
                );

                // 金额格式化
                return array_merge($data, moneyFormatAmounts(
                    array_intersect_key($data, array_flip(['price']))
                ));
            }

            private function createGoodsData(GoodsShop $shopGoods, ?GoodsSpecAttr $goodsSpecAttr = null, bool $isOut = false): array
            {
                $data = [
                    'goods_shop_id' => $shopGoods->id,
                    'goods_id'      => $shopGoods->goods_id,
                    'goods_name'    => $shopGoods->goods->getGoodsLangName($this->langID),
                    'thumb_url'     => url_format($shopGoods->goods->thumb_url),
                    'price'         => $shopGoods->getDisplayPrice(),
                    'stock'         => $shopGoods->getSpecAttrStock($goodsSpecAttr),
                ];

                if (!$isOut && !empty($goodsSpecAttr)) {
                    $data['thumb_url'] = $shopGoods->getSpecAttrThumbURL($goodsSpecAttr);
                    $data['price']            = $shopGoods->getSpecAttrSalePrice($goodsSpecAttr);
                    $data['goods_attr_label'] = $shopGoods->getSpecAttrSpecItemsTitle($goodsSpecAttr, \app\api\model\Cart::GOODS_ATTR_LABEL_SEPARATOR);
                }

                // 金额格式化
                return array_merge($data, moneyFormatAmounts(
                    array_intersect_key($data, array_flip(['price']))
                ));
            }

            private function createShopData(Shops $shop): array
            {
                return [
                    'shop_id'   => $shop->id,
                    'shop_name' => $shop->shop_name,
                    'shop_logo' => url_format($shop->logo),
                ];
            }

            private function getShop(int $shopID): ?Shops
            {
                if (!isset($this->_shopFetcher)) {
                    $this->_shopFetcher = Shops::createIDFetcher(...array_column($this->getGoodsAll(), 'shop_id'));
                }
                return $this->_shopFetcher->fetch($shopID);
            }

            private function getGoods(int $goodsShopsID): ?GoodsShop
            {
                return $this->goodsFetcher()->fetch($goodsShopsID);
            }

            /**
             * @return GoodsShop[]
             */
            private function getGoodsAll(): array
            {
                return $this->goodsFetcher()->all();
            }

            /**
             * @return Fetcher<GoodsShop>
             */
            private function goodsFetcher(): Fetcher
            {
                if (!isset($this->_goodsFetcher)) {
                    $this->_goodsFetcher = GoodsShop::createIDFetcher(...array_column($this->carts, 'goods_shop_id'))
                        ->with([GoodsShop::RELATION_GOODS => [
                            GoodsShop::RELATION_GOODS_LANG_NAMES,
                            GoodsShop::RELATION_GOODS_SPECS,
                            GoodsShop::RELATION_GOODS_OPTIONS,
                        ]])
                        ->with([
                            GoodsShop::RELATION_GOODS_OPTION_SHOPS,
                            GoodsShop::RELATION_GOODS_SHOP_STOCKS
                        ]);
                }
                return $this->_goodsFetcher;
            }

            private function createShopCouponsProvider(array $shopIDs): \Closure
            {
                $shopGroupCoupons = null;
                $userIsOwnCoupons = null;

                return function (int $shopID) use (&$shopGroupCoupons, &$userIsOwnCoupons, $shopIDs) {
                    if ($shopGroupCoupons === null && $userIsOwnCoupons === null) {
                        // 获取店铺有效优惠券
                        $coupons = Coupon::fetchValidListByShops(...$shopIDs);
                        if (empty($coupons)) {
                            return [];
                        }

                        // 检查用户是否拥有指定的优惠券
                        $userIsOwnCoupons = MemberCoupon::userIsOwnCoupons($this->userID, ...array_column($coupons, 'id'));

                        // 按店铺分组
                        $shopGroupCoupons = array_reduce(
                            $coupons,
                            function (array $carry, Coupon $coupon) use ($userIsOwnCoupons) {
                                $data = array_merge(
                                    $coupon->visible(['id', 'shop_id', 'man_price', 'dec_price', 'num'])->toArray(),
                                    [
                                        'start_time' => $coupon->getStartAt() ? $coupon->getStartAt()->format('Y-m-d') : '',
                                        'end_time'   => $coupon->getExpireAt() ? $coupon->getExpireAt()->format('Y-m-d') : '',
                                        'have' => isset($userIsOwnCoupons[$coupon->id]) && $userIsOwnCoupons[$coupon->id] ? 1 : 0,
                                    ]
                                );

                                // 金额格式化
                                $data = array_merge($data, moneyFormatAmounts(
                                    array_intersect_key($data, array_flip(['man_price', 'dec_price']))
                                ));

                                $carry[$coupon->shop_id][] = $data;
                                return $carry;
                            },
                            []
                        );
                    }
                    return $shopGroupCoupons[$shopID] ?? [];
                };
            }
        };

        datamsg(200, '获取购物车信息成功', $result(), false);
    }

    /**
     * 获取购物车商品数量
     *
     * @return void
     * @throws DbException
     */
    public function getnum()
    {
        $token = (string)input('post.token');
        if ($token === '') {
            datamsg(200, '获取购物车数量信息成功', ['countnum' => 0], false);
        }

        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data'], false);
        }
        $userID = $tokenRes['user_id'];

        // 获取购物车
        $carts = \app\api\model\Cart::all(['user_id' => $userID]);

        $count = array_reduce(
            $carts,
            (function () use ($carts) {
                /** @var Fetcher<GoodsShop> $goodsFetcher */
                $goodsFetcher = GoodsShop::createIDFetcher(...array_column($carts, 'goods_shop_id'))
                    ->with([GoodsShop::RELATION_GOODS => [
                        \app\internal\model\Goods::RELATION_GOODS_OPTIONS,
                    ]])
                    ->with([
                        GoodsShop::RELATION_GOODS_OPTION_SHOPS,
                        GoodsShop::RELATION_GOODS_SHOP_STOCKS
                    ]);


                /** @var Fetcher<Shops> $shopFetcher */
                $shopFetcher = Shops::createIDFetcher(...array_column($goodsFetcher->all(), 'shop_id'));

                return function ($carry, \app\api\model\Cart $cart) use ($goodsFetcher, $shopFetcher) {
                    $goods = $goodsFetcher->fetch($cart->goods_shop_id);
                    // 商品不存在 || 下架 || 检查 商品规格属性
                    if (!$goods || !$goods->isOnSale() || !$goods->checkSpecAttr($cart->getGoodsSpecAttr())) {
                        return $carry;
                    }

                    // 店铺关闭
                    $shop = $shopFetcher->fetch($goods->shop_id);
                    if (!$shop || !$shop->isOpened() || ShopVacation::isInVacationByShopID($goods->shop_id)) {
                        return $carry;
                    }

                    // 自营商品 自营保证金未支付
                    if ($goods->isOwnedBySelf() && ApplyConfig::selfDepositRequired() && !ShopAdmin::isSelfDepositPaidByShopID($shop->id)) {
                        return $carry;
                    }
                    return $carry + 1;
                };
            })(),
            0
        );

        datamsg(200, '获取购物车数量信息成功', ['countnum' => $count], false);
    }

    /**
     * 加入购物车接口
     *
     * input('shop_id') 店铺id
     * input('goods_id') 商品id
     * input('goods_attr') 商品规格：多个规格用'_'隔开。
     * input('num') 商品数量
     *
     * @return void
     * @throws DataNotFoundException
     * @throws ModelNotFoundException
     * @throws DbException
     * @throws \Exception
     */
    public function addcart()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data'], false);
        }
        $userID = $tokenRes['user_id'];

        $validate = new CartValidate();
        if (!$validate->scene(CartValidate::SCENE_ADD)->check(input('post.'))) {
            // 原来提示：datamsg(400, '缺少参数，加入购物车失败', ['status' => 400]);
            datamsg(400, $validate->getError(), ['status' => 400], false);
        }
        unset($validate);

        $shopID    = (int)input('post.shop_id');
        $goodsID   = (int)input('post.goods_id');
        $goodsAttr = trim((string)input('post.goods_attr'));
        $num       = max((int)input('post.num'), 1);

        $shop = (function () use ($shopID): Shops {
            $shop = Shops::fetchByID($shopID);
            if (!$shop || !$shop->isOpened()) {
                datamsg(400, '店铺已关闭或不存在', ['status' => 400], false);
            }

            return $shop;
        })();

        $goods = (function () use ($shop, $goodsID): GoodsShop {
            $goods = GoodsShop::fetchShopByGoods($shop->id, $goodsID);
            if (!$goods || !$goods->isOnSale() || ShopVacation::isInVacationByShopID($shop->id)) {
                datamsg(400, '商品已下架或不存在', ['status' => 400], false);
            }

            return $goods;
        })();

        $goodsSpecAttr = (function () use ($goodsAttr, $goods): ?GoodsSpecAttr {
            $goodsSpecAttr = GoodsSpecAttr::fromSpecItemIDsStr($goodsAttr);
            // 检查商品规格属性
            if (!$goods->checkSpecAttr($goodsSpecAttr)) {
                datamsg(400, '商品已下架或不存在', ['status' => 400], false);
            }

            return $goodsSpecAttr;
        })();

        // 自营商品 自营保证金未支付
        if ($goods->isOwnedBySelf() && $goods->isOwnedBySelf() && ApplyConfig::selfDepositRequired() && !ShopAdmin::isSelfDepositPaidByShopID($shop->id)) {
            datamsg(400, '商品已下架或不存在', ['status' => 400], false);
        }

        // 检查库存
        if (!$goods->isSpecAttrStockSufficient($goodsSpecAttr, $num)) {
            datamsg(400, '商品库存不足', ['status' => 400], false);
        }

        $modelQuery = \app\api\model\Cart::newModelQuery();
        $modelQuery->startTrans();
        try {
            $carts = \app\api\model\Cart::fetchUserListByShopGoodsSpecAttr($userID, $shop->id, $goods->goods_id, $goodsSpecAttr, true);
            // 合并购物车
            if (!empty($carts)) {
                $cart = array_reduce($carts, function ($carry, \app\api\model\Cart $cart) {
                    if ($carry === null) {
                        return $cart;
                    }

                    $carry->incrQuantity($cart->num);
                    // 删除已经合并的购物车
                    $cart->delete();

                    return $carry;
                }, null);

                $cart->incrQuantity($num);

                // 检查更新后库存
                if (!$goods->isSpecAttrStockSufficient($goodsSpecAttr, $cart->getQuantity())) {
                    $modelQuery->rollback();
                    datamsg(400, '商品库存不足', ['status' => 400], false);
                }
            } else {
                // 检查购物车是否超出最大限制
                if (\app\api\model\Cart::checkCartGoodsCountExceeded($userID)) {
                    $modelQuery->rollback();
                    datamsg(400, '购物车商品数量已达上限', ['status' => 400], false);
                }

                $cart = new \app\api\model\Cart([
                    'user_id'       => $userID,
                    'goods_shop_id' => $goods->id,
                    'shop_id'       => $shop->id,
                    'goods_id'      => $goods->goods_id,
                ]);
                $cart->setGoodsSpecAttr($goodsSpecAttr);
                $cart->setQuantity($num);
            }
            $cart->save();

            $modelQuery->commit();
        } catch (\Exception $e) {
            Log::notice($e);
            $modelQuery->rollback();
            throw $e;
        }

        datamsg(200, '加入购物车成功', ['status' => 200], false);
    }

    /**
     * 修改购物车商品信息
     *
     * input('cart_id') 购物车id
     * input('num') 商品数量
     * input('goods_attr') 商品规格：多个规格用'_'隔开。 不传为不修改 goods_attr
     *
     * @return void
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function editcart()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data'], false);
        }
        $userID = $tokenRes['user_id'];

        $validate = new CartValidate();
        if (!$validate->scene(CartValidate::SCENE_EDIT)->check(input('post.'))) {
            datamsg(400, $validate->getError(), ['status' => 400], false);
        }
        unset($validate);

        $cartID    = (int)input('post.cart_id');
        $num       = (int)input('post.num');
        $goodsAttr = input('?post.goods_attr') ? trim((string)input('post.goods_attr')) : null;

        $cart = (function () use ($userID, $cartID): \app\api\model\Cart {
            $cart = \app\api\model\Cart::fetchUserByID($userID, $cartID);
            if (!$cart) {
                datamsg(400, '找不到相关购物车信息', ['status' => 400], false);
            }

            return $cart;
        })();

        $shop = (function () use ($cart): Shops {
            $shop = Shops::fetchByID($cart->shop_id);
            if (!$shop || !$shop->isOpened()) {
                datamsg(400, '商品已下架或不存在', ['status' => 400], false);
            }

            return $shop;
        })();

        $goods = (function () use ($cart): GoodsShop {
            $goods = GoodsShop::fetchShopByGoods($cart->shop_id, $cart->goods_id);
            if (!$goods || !$goods->isOnSale()) {
                datamsg(400, '商品已下架或不存在', ['status' => 400], false);
            }

            return $goods;
        })();

        $goodsSpecAttr = (function () use ($goodsAttr, $goods, $cart): ?GoodsSpecAttr {
            $goodsSpecAttr = $goodsAttr ? GoodsSpecAttr::fromSpecItemIDsStr($goodsAttr) : $cart->getGoodsSpecAttr();
            // 检查商品规格属性
            if (!$goods->checkSpecAttr($goodsSpecAttr)) {
                datamsg(400, '商品已下架或不存在', ['status' => 400], false);
            }

            return $goodsSpecAttr;
        })();

        // 自营商品 自营保证金未支付
        if ($goods->isOwnedBySelf() && $goods->isOwnedBySelf() && ApplyConfig::selfDepositRequired() && !ShopAdmin::isSelfDepositPaidByShopID($shop->id)) {
            datamsg(400, '商品已下架或不存在', ['status' => 400], false);
        }

        // 检查库存
        if (!$goods->isSpecAttrStockSufficient($cart->getGoodsSpecAttr(), $num)) {
            datamsg(400, '商品库存不足', ['status' => 400], false);
        }

        $modelQuery = \app\api\model\Cart::newModelQuery();
        $modelQuery->startTrans();
        try {
            $cart->setQuantity($num);
            $cart->setGoodsSpecAttr($goodsSpecAttr);

            // 合并有同商品规格属性的购物车
            $sameCarts = \app\api\model\Cart::fetchUserListByShopGoodsSpecAttr($cart->user_id, $cart->shop_id, $cart->goods_id, $goodsSpecAttr, true);
            array_walk($sameCarts, function ($sameCart) use ($cart) {
                if ($sameCart->id === $cart->id) {
                    return;
                }
                $cart->incrQuantity($sameCart->getQuantity());
                $sameCart->delete();
            });

            // 检查更新后库存
            if (!$goods->isSpecAttrStockSufficient($goodsSpecAttr, $num)) {
                Db::rollback();
                datamsg(400, '商品库存不足', ['status' => 400], false);
            }

            $cart->save();

            Db::commit();
        } catch (\Exception $e) {
            Log::notice($e);
            Db::rollback();
            throw $e;
        }

        // 获取 商品 规格项 名称
        datamsg(200, '操作成功', [
            'goods_attr_label' => $goods->getSpecAttrSpecItemsTitle($cart->getGoodsSpecAttr()),
        ], false);
    }

    /**
     * 删除购物车信息
     *
     * input('cart_id') $cart_id 购物车ID：多个ID以逗号隔开
     *
     * @return void
     * @throws DbException
     * @throws \Exception
     */
    public function delcart()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data'], false);
        }
        $userID = $tokenRes['user_id'];

        $validate = new CartValidate();
        if (!$validate->scene(CartValidate::SCENE_DEL)->check(input('post.'))) {
            datamsg(400, $validate->getError(), ['status' => 400], false);
        }
        unset($validate);

        /** @var \app\api\model\Cart[] $carts */
        $carts = (function() use($userID):array
        {
            $cartID  = trim((string)input('post.cart_id'));
            $cartIDs = array_map('intval', explode(',', $cartID));
            if (empty($cartIDs)) {
                datamsg(400, '购物车参数错误', ['status' => 400], false);
            }

            return \app\api\model\Cart::fetchUserListByIDs($userID, ...$cartIDs);
        })();


        $db = \app\api\model\Cart::newModelQuery();
        $db->startTrans();
        try {
            foreach ($carts as $cart) {
                $cart->delete();
            }
            $db->commit();
        } catch (\Exception $e) {
            Log::notice($e);
            $db->rollback();
            throw $e;
        }

        datamsg(200, '删除成功', ['status' => 200], false);
    }

    /**
     * @param $shop_id，店铺id
     * @param $page，页码
     * @return void
     * @throws DataNotFoundException
     * @throws ModelNotFoundException
     * @throws DbException
     * @deprecated  todo 等有直播间的时候再调试
     *
     * 直播间获取购物车商品列表接口
     */
    // public function roomCartGoods()
    // {
    //     $tokenRes = $this->checkToken();
    //     if ($tokenRes['status'] == 400) {
    //         datamsg(400, $tokenRes['mess'], $tokenRes['data']);
    //     } else {
    //         $userId = $tokenRes['user_id'];
    //     }
    //     $shop_id = input('post.shop_id');
    //     if (empty($shop_id)) {
    //         datamsg(400, '缺少店铺id参数');
    //     }
    //     if (!input('post.page') && !preg_match("/^\\+?[1-9][0-9]*$/", input('post.page'))) {
    //         datamsg(400, '缺少参数，加入购物车失败', array('status' => 400));
    //     }
    //     $webconfig = $this->webconfig;
    //     $perpage   = 20;
    //     $offset    = (input('post.page') - 1) * $perpage;
    //
    //     $cartres = Db::name('cart')->alias('a')->field('a.id,a.goods_id,a.goods_attr,a.num,a.shop_id,b.goods_name,b.shop_price,b.thumb_url,c.shop_name')->join('sp_goods b', 'a.goods_id = b.id', 'INNER')->join('sp_shops c', 'a.shop_id = c.id', 'INNER')->where('a.user_id', $userId)->where('b.onsale', 1)->where('c.open_status', 1)->where('a.shop_id', $shop_id)->order('a.add_time desc')->limit($offset, $perpage)->select();
    //
    //     $cartinfores = array();
    //
    //     $orderService = new OrderService();
    //     if ($cartres) {
    //         foreach ($cartres as $k => $v) {
    //             $cartres[$k]['icon'] = 0;
    //
    //             $cartres[$k]['thumb_url'] = url_format($v['thumb_url'], $webconfig['weburl']);
    //
    //             $cartres[$k]['goods_attr_id'] = $cartres[$k]['goods_attr'];
    //             $cartres[$k]                  = $orderService->thumbUrlRow($cartres[$k]);
    //
    //
    //             $ruinfo  = array('id' => $v['goods_id'], 'shop_id' => $v['shop_id']);
    //             $ru_attr = $v['goods_attr'];
    //
    //             $commonModel = new CommonModel();
    //             $activitys   = $commonModel->getActivityInfo($ruinfo, $ru_attr);
    //
    //             if ($activitys) {
    //                 if ($activitys['ac_type'] == 3) {
    //                     unset($cartres[$k]);
    //                     continue;
    //                 }
    //
    //                 $cartres[$k]['is_activity'] = $activitys['ac_type'];
    //
    //                 if ($activitys['ac_type'] == 1) {
    //                     $cartres[$k]['xznum'] = $activitys['xznum'];
    //                 }
    //
    //                 $cartres[$k]['sytime'] = time2string($activitys['end_time'] - time());
    //
    //                 if ($v['goods_attr']) {
    //                     $cartres[$k]['goods_attr_str'] = '';
    //                     $specItemInfo                  = Db::name('goods_attr')->alias('a')->field('a.attr_value,b.attr_name')->join('sp_attr b', 'a.attr_id = b.id', 'INNER')->where('a.id', 'in', $v['goods_attr'])->where('a.goods_id', $v['goods_id'])->where('b.attr_type', 1)->select();
    //                     if ($specItemInfo) {
    //                         foreach ($specItemInfo as $key => $val) {
    //                             if ($key == 0) {
    //                                 $cartres[$k]['goods_attr_str'] = $val['attr_name'] . ':' . $val['attr_value'];
    //                             } else {
    //                                 $cartres[$k]['goods_attr_str'] = $cartres[$k]['goods_attr_str'] . ' ' . $val['attr_name'] . ':' . $val['attr_value'];
    //                             }
    //                         }
    //                     }
    //                 } else {
    //                     $specItemInfo                  = array();
    //                     $cartres[$k]['goods_attr_str'] = '';
    //                 }
    //
    //                 $cartres[$k]['shop_price'] = $activitys['price'];
    //             } else {
    //                 $cartres[$k]['is_activity'] = 0;
    //
    //                 if ($v['goods_attr']) {
    //                     $cartres[$k]['goods_attr_str'] = '';
    //                     $specItemInfo                  = Db::name('goods_attr')->alias('a')->field('a.*,b.attr_name')->join('sp_attr b', 'a.attr_id = b.id', 'INNER')->where('a.id', 'in', $v['goods_attr'])->where('a.goods_id', $v['goods_id'])->where('b.attr_type', 1)->select();
    //                     if ($specItemInfo) {
    //                         foreach ($specItemInfo as $key => $val) {
    //                             $cartres[$k]['shop_price'] += $val['attr_price'];
    //                             if ($key == 0) {
    //                                 $cartres[$k]['goods_attr_str'] = $val['attr_name'] . ':' . $val['attr_value'];
    //                             } else {
    //                                 $cartres[$k]['goods_attr_str'] = $cartres[$k]['goods_attr_str'] . ' ' . $val['attr_name'] . ':' . $val['attr_value'];
    //                             }
    //                         }
    //                         $cartres[$k]['shop_price'] = sprintf("%.2f", $cartres[$k]['shop_price']);
    //                     }
    //                 } else {
    //                     $specItemInfo                  = array();
    //                     $cartres[$k]['goods_attr_str'] = '';
    //                 }
    //             }
    //         }
    //
    //         foreach ($cartres as $cr) {
    //             $cartinfores[$cr['shop_id']]['goodres'][] = $cr;
    //         }
    //
    //         foreach ($cartinfores as $kc => $vc) {
    //             $cartinfores[$kc]['couponinfos'] = array('is_show' => 0, 'infos' => '');
    //             $cartinfores[$kc]['promotions']  = array('is_show' => 0, 'infos' => '');
    //             $cartinfores[$kc]['icon']        = 0;
    //
    //             $coupons = Db::name('coupon')->where('shop_id', $kc)->where('start_time', 'elt', time())->where('end_time', 'gt', time() - 3600 * 24)->where('onsale', 1)->field('id,man_price,dec_price')->order('man_price asc')->find();
    //             if ($coupons) {
    //                 $cartinfores[$kc]['couponinfos'] = array('is_show' => 1, 'infos' => '用优惠券可享满' . $coupons['man_price'] . '减' . $coupons['dec_price']);
    //             }
    //
    //             $proarr = array();
    //
    //             foreach ($vc['goodres'] as $vp) {
    //                 $promotions = Db::name('promotion')->where("find_in_set('" . $vp['goods_id'] . "',info_id)")->where('shop_id', $vp['shop_id'])->where('is_show', 1)->where('start_time', 'elt', time())->where('end_time', 'gt', time())->field('id,start_time,end_time')->find();
    //                 if ($promotions) {
    //                     $prom_typeres = Db::name('prom_type')->where('prom_id', $promotions['id'])->select();
    //                     if ($prom_typeres) {
    //                         foreach ($prom_typeres as $kcp => $vcp) {
    //                             $zhekou = $vcp['discount'] / 10;
    //                             if ($kcp == 0) {
    //                                 $proarr[$promotions['id']] = '部分商品满 ' . $vcp['man_num'] . '件 享' . $zhekou . '折';
    //                             } else {
    //                                 $proarr[$promotions['id']] = $proarr[$promotions['id']] . '  满 ' . $vcp['man_num'] . '件 享' . $zhekou . '折';
    //                             }
    //                         }
    //                     }
    //                 }
    //             }
    //
    //             if ($proarr) {
    //                 $proarr                         = array_values($proarr);
    //                 $cartinfores[$kc]['promotions'] = array('is_show' => 1, 'infos' => $proarr);
    //             }
    //         }
    //
    //         $cartinfores = array_values($cartinfores);
    //
    //         /*foreach ($cartinfores as $kc => $vc){
    //             $coupons = Db::name('coupon')->where('shop_id',$kc)->where('start_time','elt',time())->where('end_time','gt',time()-3600*24)->where('onsale',1)->field('id,man_price,dec_price')->order('man_price asc')->find();
    //             if($coupons){
    //                 $shprice = 0;
    //                 foreach ($vc as $vp){
    //                     $shprice+=$vp['shop_price'];
    //                 }
    //
    //                 $couinfos = Db::name('coupon')->where('shop_id',$kc)->where('start_time','elt',time())->where('end_time','gt',time()-3600*24)->where('onsale',1)->where('man_price','elt',$shprice)->field('id,man_price,dec_price')->order('man_price desc')->find();
    //                 if($couinfos){
    //                     $cartinfores[$kc]['couponinfos'] = array('show'=>1,'infos'=>$couinfos['dec_price'].'元店铺优惠券 （满'.$couinfos['man_price'].'元）','dec_price'=>$couinfos['dec_price']);
    //                 }else{
    //                     $cartinfores[$kc]['couponinfos'] = array('show'=>1,'infos'=>'','dec_price'=>0);
    //                 }
    //             }else{
    //                 $cartinfores[$kc]['couponinfos'] = array('show'=>0,'infos'=>'','dec_price'=>0);
    //             }
    //         }*/
    //     }
    //     datamsg(200, '获取购物车信息成功', $cartinfores);
    // }

    /**
     * 客服加入购物车
     *
     * @return void
     * @throws Exception
     * @throws DataNotFoundException
     * @throws ModelNotFoundException
     * @throws DbException
     * @throws \think\exception\PDOException
     * @deprecated 前端不再使用，已弃用
     *
     */
    // public function addCartByService()
    // {
    //     $tokenRes = $this->checkToken();
    //     if ($tokenRes['status'] == 400) {
    //         datamsg(400, $tokenRes['mess'], $tokenRes['data']);
    //     } else {
    //         $userId = $tokenRes['user_id'];
    //     }
    //     $data = input('post.');
    //     if (empty($data['goods_id']) || empty($data['num'])) {
    //         datamsg(400, '缺少参数，加入购物车失败', array('status' => 400));
    //     }
    //     $goodsId = $data['goods_id'];
    //     $num     = $data['num'];
    //
    //     if (!preg_match("/^\\+?[1-9][0-9]*$/", $num)) {
    //         datamsg(400, '商品数量参数格式错误，加入购物车失败', array('status' => 400));
    //     }
    //     $goods = Db::name('goods')->alias('a')->field('a.id,a.shop_price,a.shop_id')->join('sp_shops b', 'a.shop_id = b.id', 'INNER')->where('a.id', $goodsId)->where('a.onsale', 1)->where('b.open_status', 1)->find();
    //     if (!$goods) {
    //         datamsg(400, '商品已下架或不存在', array('status' => 400));
    //     }
    //
    //     $radiores = Db::name('goods_attr')->alias('a')->field('a.id,a.attr_id')->join('sp_attr b', 'a.attr_id = b.id', 'INNER')->where('a.goods_id', $goodsId)->where('b.attr_type', 1)->select();
    //
    //     if ($radiores) {
    //         if (empty($data['goods_attr']) && is_array($data['goods_attr'])) {
    //             datamsg(400, '请选择商品属性', array('status' => 400));
    //         }
    //
    //         $data['goods_attr'] = trim($data['goods_attr']);
    //         $data['goods_attr'] = str_replace('，', ',', $data['goods_attr']);
    //         $data['goods_attr'] = rtrim($data['goods_attr'], ',');
    //
    //         if (!$data['goods_attr']) {
    //             datamsg(400, '商品属性参数错误', array('status' => 400));
    //         }
    //
    //         $gattr = explode(',', $data['goods_attr']);
    //         $gattr = array_unique($gattr);
    //
    //         if (!$gattr && !is_array($gattr)) {
    //             datamsg(400, '商品属性参数错误', array('status' => 400));
    //         }
    //
    //         $radioattr = array();
    //         foreach ($radiores as $va) {
    //             $radioattr[$va['attr_id']][] = $va['id'];
    //         }
    //
    //         $gattres = array();
    //
    //         foreach ($gattr as $ga) {
    //             if (empty($ga)) {
    //                 datamsg(400, '商品属性参数错误', array('status' => 400));
    //             }
    //             $goodsxs = Db::name('goods_attr')->alias('a')->field('a.id,a.attr_id')->join('sp_attr b', 'a.attr_id = b.id', 'INNER')->where('a.id', $ga)->where('a.goods_id', $goodsId)->where('b.attr_type', 1)->find();
    //             if ($goodsxs) {
    //                 $gattres[$goodsxs['attr_id']] = $goodsxs['id'];
    //             } else {
    //                 datamsg(400, '商品属性参数错误', array('status' => 400));
    //             }
    //
    //         }
    //
    //         foreach ($radioattr as $key => $val) {
    //             if (empty($gattres[$key]) || !in_array($gattres[$key], $val)) {
    //                 datamsg(400, '请选择商品属性', array('status' => 400));
    //             }
    //         }
    //
    //         foreach ($gattres as $key2 => $val2) {
    //             if (empty($radioattr[$key2]) || !in_array($val2, $radioattr[$key2])) {
    //                 datamsg(400, '商品属性参数错误', array('status' => 400));
    //             }
    //         }
    //         $goods_attr = implode(',', $gattr);
    //     } else {
    //         if (empty($data['goods_attr'])) {
    //             $goods_attr = '';
    //         } else {
    //             datamsg(400, '参数错误', array('status' => 400));
    //         }
    //     }
    //
    //     $ruinfo  = array('id' => $goodsId, 'shop_id' => $goods['shop_id']);
    //     $ru_attr = $goods_attr;
    //
    //     $commonModel = new CommonModel();
    //     $activitys   = $commonModel->getActivityInfo($ruinfo, $ru_attr);
    //
    //     if ($activitys) {
    //         if ($activitys['ac_type'] == 1) {
    //             $goods_number = $activitys['stock'];
    //         } else {
    //             if ($activitys['ac_type'] == 2) {
    //                 datamsg(400, '积分换购商品不允许加入购物车', array('status' => 400));
    //             }
    //             if ($activitys['ac_type'] == 3) {
    //                 datamsg(400, '拼团活动商品不允许加入购物车', array('status' => 400));
    //             }
    //
    //             $prores = Db::name('product')->where('goods_id', $goodsId)->where('goods_attr', $goods_attr)->field('goods_number')->find();
    //
    //             if ($prores) {
    //                 $goods_number = $prores['goods_number'];
    //             } else {
    //                 $goods_number = 0;
    //             }
    //         }
    //     } else {
    //         $prores = Db::name('product')->where('goods_id', $goodsId)->where('goods_attr', $goods_attr)->field('goods_number')->find();
    //
    //         if ($prores) {
    //             $goods_number = $prores['goods_number'];
    //         } else {
    //             $goods_number = 0;
    //         }
    //     }
    //     if ($goods_number <= 0) {
    //         datamsg(400, '商品库存不足', array('status' => 400));
    //     }
    //
    //     if ($num > 0 && $num > $goods_number) {
    //         datamsg(400, '商品库存不足', array('status' => 400));
    //     }
    //
    //     $cgoods   = Db::name('cart')->where('user_id', $userId)->where('goods_id', $goodsId)->where('goods_attr', $goods_attr)->where('shop_id', $goods['shop_id'])->find();
    //     $datainfo = array();
    //
    //     if (!$cgoods) {
    //         if ($activitys && $activitys['ac_type'] == 1) {
    //             if ($num > $activitys['xznum']) {
    //                 datamsg(400, '该秒杀商品限购', array('status' => 400));
    //             }
    //         }
    //
    //         $datainfo['goods_id']   = $goodsId;
    //         $datainfo['goods_attr'] = $goods_attr;
    //         $datainfo['num']        = $num;
    //         $datainfo['shop_id']    = $goods['shop_id'];
    //         $datainfo['user_id']    = $userId;
    //         $datainfo['add_time']   = time();
    //         $lastId                 = Db::name('cart')->insert($datainfo);
    //         if ($lastId) {
    //             datamsg(200, '加入购物车成功', array('status' => 200));
    //         } else {
    //             datamsg(400, '操作失败，请重试', array('status' => 400));
    //         }
    //     } else {
    //         if ($cgoods['num'] + $num > $goods_number) {
    //             datamsg(400, '商品库存不足', array('status' => 400));
    //         }
    //
    //         if ($activitys && $activitys['ac_type'] == 1) {
    //             if ($cgoods['num'] + $num > $activitys['xznum']) {
    //                 datamsg(400, lang('该秒杀商品限购') . $activitys['xznum'] . lang('件'), array('status' => 400));
    //             }
    //         }
    //
    //
    //         $datainfo['num'] = $cgoods['num'] + $num;
    //         $datainfo['id']  = $cgoods['id'];
    //         $count           = Db::name('cart')->update($datainfo);
    //         if ($count > 0) {
    //             datamsg(200, '加入购物车成功', array('status' => 200));
    //         } else {
    //             datamsg(400, '操作失败，请重试', array('status' => 400));
    //         }
    //     }
    // }
}
