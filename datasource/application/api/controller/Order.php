<?php

namespace app\api\controller;

use app\api\model\Address;
use app\api\model\ApplyConfig;
use app\api\model\Cart;
use app\api\model\Coupon;
use app\api\model\GoodsShop;
use app\api\model\Member;
use app\api\model\MemberCoupon;
use app\api\model\OrderGoods;
use app\api\model\OrderTimeout;
use app\api\model\OrderZong;
use app\api\model\PayType;
use app\api\model\Purch;
use app\api\model\ShopAdmin;
use app\api\model\ShopFreeDelivery;
use app\api\model\Shops;
use app\api\model\ShopVacation;
use app\api\validate\OrderCart as OrderCartValidate;
use app\api\validate\OrderPurAddOrder as ValidateOrderPurAddOrder;
use app\api\validate\OrderPurBuy as OrderPurBuyValidate;
use app\api\validate\OrderPurSure as OrderPurSureValidate;
use app\internal\model\Exceptions\InsufficientStockException;
use app\internal\model\GoodsSpecAttr;
use app\Service\BranchService;
use app\Service\FlashSaleService;
use app\Service\GoodsInventoryService;
use app\Service\LockService;
use app\Service\OrderService;
use think\Db;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\Exception;
use think\exception\DbException;
use think\exception\PDOException;
use think\Log;
use function app\internal\moneyCalculator;
use function app\internal\moneyConvertPrecision;
use function app\internal\moneyFormatAmounts;
use function app\internal\moneyIsAmountExceedsMax;

class Order extends Common
{
    /**
     * 购买商品确认订单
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
     * @throws PDOException
     */
    public function purbuy()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data'], false);
        }
        $userID = $tokenRes['user_id'];

        $validate = new OrderPurBuyValidate();
        if (!$validate->check(input('post.'))) {
            datamsg(400, $validate->getError(), ['status' => 400], false);
        }
        unset($validate);

        $lock_key = 'order:purbuy:' . $userID;
        LockService::checkLock($lock_key, 2);

        $shopID       = (int)input('post.shop_id');
        $goodsID      = (int)input('post.goods_id');
        $goodsAttr    = trim((string)input('post.goods_attr'));
        $num          = max((int)input('post.num'), 1);
        $goodsType    = (int)input('post.goods_type') ?: 1;
        $placeGoodsID = (int)input('post.place_goods_id') ?: null;
        $inviteCode   = trim((string)input('post.invite_code'));
        $place_id     = (int)input('post.place_id');
        // 判断是否秒杀商品
        $isPlaceGoods = $goodsType === 2;

        $goodsSpecAttr = GoodsSpecAttr::fromSpecItemIDsStr($goodsAttr);

        $shop = (function () use ($shopID): Shops {
            $shop = Shops::fetchByID($shopID);
            if (!$shop || !$shop->isOpened()) {
                if ($shop && ShopVacation::isInVacationByShopID($shop->id)) {
                    datamsg(400, '店铺休假中', ['status' => 400], false);
                }
                datamsg(400, '店铺已关闭或不存在', ['status' => 400], false);
            }
            return $shop;
        })();

        $goodsShop = (function () use ($shop, $goodsID, $goodsSpecAttr): GoodsShop {
            $goodsShop = GoodsShop::fetchShopByGoods($shop->id, $goodsID);
            if (!$goodsShop || !$goodsShop->isOnSale()) {
                datamsg(400, '商品已下架或不存在', ['status' => 400], false);
            }

            // 商品规格属性
            if (!$goodsShop->checkSpecAttr($goodsSpecAttr)) {
                datamsg(400, '商品已下架或不存在', ['status' => 400], false);
            }

            return $goodsShop;
        })();

        // 自营商品 自营保证金未支付
        if ($goodsShop->isOwnedBySelf() && ApplyConfig::selfDepositRequired() && !ShopAdmin::isSelfDepositPaidByShopID($shop->id)) {
            datamsg(400, '商品已下架或不存在', ['status' => 400], false);
        }

        // 检查是否超过最大购买数量
        if (Purch::isQuantityExceeded($num)) {
            datamsg(400, '商品数量超过最大购买数量', ['status' => 400], false);
        }

        // 检查库存
        if (!$goodsShop->isSpecAttrStockSufficient($goodsSpecAttr, $num)) {
            datamsg(400, '商品库存不足', ['status' => 400], false);
        }

        //判断秒杀商品是否能购买
        if ($isPlaceGoods){
            try {
                FlashSaleService::checkGoodsCanBuy($place_id, $goodsShop->goods_id, $userID, $num);
            }catch (\Exception $e){
                datamsg(400, $e->getMessage(), ['status' => 400], false);
            }
        }

        $modelQuery = Purch::newModelQuery();
        $modelQuery->startTrans();
        try {
            $purch = Purch::fetchLockByUser($userID);

            if (!$purch) {
                $purch          = new Purch();
                $purch->user_id = $userID;
            }

            $purch->goods_shop_id = $goodsShop->id;
            $purch->shop_id       = $shop->id;
            $purch->goods_id      = $goodsShop->goods_id;
            $purch->goods_type    = $goodsType;
            $purch->setGoodsSpecAttr($goodsSpecAttr);
            $purch->setQuantity($num);
            if ($isPlaceGoods) {
                $purch->setPlaceGoods($placeGoodsID);
            }
            $purch->setInviteCode($inviteCode);

            $purch->save();

            $modelQuery->commit();
        } catch (Exception $e) {
            Log::notice($e);
            $modelQuery->rollback();
            datamsg(400, '操作失败，请重试', ['status' => 400], false);
        }

        datamsg(200, '操作成功', ['pur_id' => $purch->id], false);
    }

    /**
     * 立即购买确认订单详情接口
     *
     * input('pur_id') 商品确认订单ID
     * input('?address_id') 地址ID
     *
     * @return void
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function pursure()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $userID = $tokenRes['user_id'];

        $validate = new OrderPurSureValidate();
        if (!$validate->check(input('post.'))) {
            datamsg(400, $validate->getError(), ['status' => 400], false);
        }
        unset($validate);

        $purID     = (int)input('post.pur_id');
        $addressID = (int)input('post.address_id') ?: null;

        $purch = (function () use ($userID, $purID): Purch {
            $purch = Purch::fetchUserByID($userID, $purID);
            if (!$purch) {
                datamsg(400, '订单不存在', ['status' => 400], false);
            }

            return $purch;
        })();

        // 获取商品信息
        $goodsShop = (function () use ($purch): GoodsShop {
            $goods = GoodsShop::fetchByID($purch->goods_shop_id);
            if (!$goods || !$goods->isOnSale()) {
                datamsg(400, '商品已下架或不存在', ['status' => 400], false);
            }

            // 商品规格属性
            if (!$goods->checkSpecAttr($purch->getGoodsSpecAttr())) {
                datamsg(400, '商品已下架或不存在', ['status' => 400], false);
            }

            return $goods;
        })();

        // 获取店铺信息
        $shop = (function () use ($goodsShop): Shops {
            $shop = Shops::fetchByID($goodsShop->shop_id);
            if (!$shop || !$shop->isOpened()) {
                if ($shop && ShopVacation::isInVacationByShopID($shop->id)) {
                    datamsg(400, '店铺休假中', ['status' => 400], false);
                }
                datamsg(400, '店铺已关闭或不存在', ['status' => 400], false);
            }
            return $shop;
        })();

        // 自营商品 自营需要缴纳自营保证金
        if ($goodsShop->isOwnedBySelf() && ApplyConfig::selfDepositRequired() && !ShopAdmin::isSelfDepositPaidByShopID($shop->id)) {
            datamsg(400, '商品已下架或不存在', ['status' => 400], false);
        }

        // 检查库存
        if (!$goodsShop->isSpecAttrStockSufficient($purch->getGoodsSpecAttr(), $purch->getQuantity())) {
            datamsg(400, "{$goodsShop->goods->getGoodsLangName($this->langID())} " . lang('库存不足'), ['status' => 400], false);
        }

        // 获取收获地址
        $shippingAddress = (function() use ($userID, $addressID): ?Address {
            if ($addressID) {
                return Address::fetchUserByID($userID, $addressID);
            } else {
                return Address::fetchUserDefault($userID);
            }
        })();

        // 店铺数据
        $shopData[] = (function () use ($userID, $shop, $goodsShop, $purch, $shippingAddress): array {
            // 商品单价
            $goodsUnitPrice = (function () use ($goodsShop, $purch): float {
                // 判断是否是秒杀商品
                if ($purch->isPlaceGoods() && $purch->hasPlaceGoodsID()) {
                    $placeGoodsInfo = Db::connect(BranchService::getsaleDatabaseconfig())
                        ->name('place_goods')
                        ->where('id', $purch->getPlaceGoodsID())
                        ->find();
                    if ($placeGoodsInfo) {
                        return $placeGoodsInfo['instant_price'];
                    }
                }
                return moneyConvertPrecision($goodsShop->getSpecAttrSalePrice($purch->getGoodsSpecAttr()));
            })();

            // 计算商品总价
            $totalGoodsPrice = moneyCalculator()->mulByFactor($goodsUnitPrice, $purch->getQuantity());

            // 计算商品税价
            $totalTaxPrice = moneyCalculator()->mulByFactor($goodsShop->calculateTaxFee($goodsUnitPrice), $purch->getQuantity());

            // 当存在地址时 计算商品运费
            $shippingFee = moneyConvertPrecision((function () use ($shop, $goodsShop, $purch, $totalGoodsPrice, $shippingAddress): float {
                $shoppingFee = 0.00;
                // 当地址不存在时 默认为0
                if ($shippingAddress) {
                    $shopFreeDelivery = ShopFreeDelivery::fetchByShopID($shop->id);
                    switch (true) {
                        // 店铺 免运费 || 商品 免运费
                        case $shopFreeDelivery && $shopFreeDelivery->isFreeCost($totalGoodsPrice):
                        case $goodsShop->isFreeShippingFee($totalGoodsPrice):
                            break;
                        // 计算运费
                        default:
                            $shoppingFee = computeShippingFee(
                                $goodsShop->goods->shop_id, // 店铺ID 自营、采购
                                $shippingAddress->cty_id,
                                $shippingAddress->pro_id,
                                $goodsShop->goods->cate_id,
                                $goodsShop->getSpecAttrWeight($purch->getGoodsSpecAttr()),
                                $purch->getQuantity()
                            );
                    }
                }

                return moneyConvertPrecision($shoppingFee);
            })());

            // 计算总价
            $totalPrice = moneyCalculator()->sum($totalGoodsPrice, $totalTaxPrice, $shippingFee);

            // TODO 是否需要 判断商品数量超过限制，判断最大金额
            $data = [
                'shop_id'           => $shop->id,
                'shop_name'         => $shop->shop_name,
                'shop_logo'         => url_format($shop->logo),
                'goods'             => [
                    // 获取商品信息
                    (function () use ($purch, $goodsShop, $goodsUnitPrice, $totalGoodsPrice, $totalTaxPrice, $shippingFee) {
                        $data = [
                            'pur_id'          => $purch->id,
                            'goods_type'      => $purch->getGoodsType(),
                            'place_goods_id'  => $purch->getPlaceGoodsID(),
                            'goods_shop_id'   => $goodsShop->id,
                            'shop_id'         => $goodsShop->shop_id,
                            'goods_id'        => $goodsShop->goods_id,
                            'goods_attr_id'   => $purch->getGoodsAttr(),
                            'num'             => $purch->getQuantity(),
                            'goods_name'      => $goodsShop->goods->getGoodsLangName($this->langID()),
                            'thumb_url'       => url_format($goodsShop->getSpecAttrThumbURL($purch->getGoodsSpecAttr())),
                            'goods_attr'      => $goodsShop->getSpecAttrSpecItemsTitle($purch->getGoodsSpecAttr(), ','),
                            'cate_id'         => $goodsShop->goods->cate_id,
                            'owner_id'        => $goodsShop->goods->shop_id,
                            'price'           => $goodsUnitPrice,
                            'tax_rate'        => $goodsShop->goods->tax_rate,
                            'stock'           => $goodsShop->getSpecAttrStock($purch->getGoodsSpecAttr()),
                            'total_price'     => $totalGoodsPrice,
                            'tax_price'       => $totalTaxPrice,
                            'transport_price' => $shippingFee,
                        ];

                        // 金额格式化
                        return array_merge($data, moneyFormatAmounts(
                            array_intersect_key($data, array_flip(['price', 'total_price', 'tax_price', 'transport_price']))
                        ));
                    })()
                ],
                'goods_price_total' => $totalGoodsPrice,
                'tax_price'         => $totalTaxPrice,
                'transport_price'   => $shippingFee,
                'total_price'       => $totalPrice,
                'coupon'            => (function () use ($userID, $shop, $totalGoodsPrice, $purch) {
                    // 非正常商品不显示优惠券
                    if (!$purch->isNormalGoods()) {
                        return [];
                    }

                    // 获取用户已领取的店铺优惠券
                    $memberCoupons = MemberCoupon::fetchUserListByShop($userID, $shop->id, true, false);

                    $couponFetcher = Coupon::createIDFetcher(...array_column($memberCoupons, 'coupon_id'));

                    $currentDate = new \DateTimeImmutable();
                    return array_reduce($memberCoupons, function (array $carry, MemberCoupon $memberCoupon) use ($couponFetcher, $totalGoodsPrice, $currentDate) {
                        $coupon = $couponFetcher->fetch($memberCoupon->coupon_id);
                        if (!$coupon) {
                            return $carry;
                        }

                        $data = array_merge(
                            $coupon->visible(['shop_id', 'man_price', 'dec_price', 'start_time', 'end_time'])->toArray(),
                            [
                                'id'              => $memberCoupon->id,
                                'coupon_id'       => $coupon->id,
                                'name'            => lang(Coupon::COUPON_TYPE_NAME),
                                'start_time_date' => $coupon->getStartAt() ? $coupon->getStartAt()->format('Y-m-d') : '',
                                'end_time_date'   => $coupon->getExpireAt() ? $coupon->getExpireAt()->format('Y-m-d') : '',
                            ]
                        );

                        $data = array_merge($data, moneyFormatAmounts(
                            array_intersect_key($data, array_flip(['man_price', 'dec_price']))
                        ));

                        if ($coupon->isAvailable($totalGoodsPrice, $currentDate)) {
                            $carry['usable'][] = $data;
                            return $carry;
                        }

                        switch (true) {
                            case !$coupon->isEligibleForAmount($totalGoodsPrice):
                                $data['explain'] = lang('不满足满减金额');
                                break;
                            case !$coupon->isWithinValidityPeriod($currentDate):
                                $data['explain'] = lang('优惠券过期');
                                break;
                            default:
                                $data['explain'] = lang('优惠券不可用');
                        }

                        $carry['unusable'][] = $data;
                        return $carry;
                    }, ['usable' => [], 'unusable' => []]);
                })(),
            ];

            // 金额格式化
            return array_merge($data, moneyFormatAmounts(
                array_intersect_key($data, array_flip(['goods_price_total', 'tax_price', 'transport_price', 'total_price']))
            ));
        })();

        $addressData = $shippingAddress
            ? $shippingAddress->visible(['id', 'contacts', 'phone', 'cty_id', 'country', 'pro_id', 'province', 'address'])->toArray()
            : '';

        datamsg(200, '获取商品信息成功', [
            'shop'    => $shopData,
            'address' => $addressData
        ], false);
    }

    /**
     * 立即购买创建订单接口
     *
     * input('pur_id') 商品确认订单ID
     * input('dz_id') 地址ID
     * input('coupon_id') 优惠券ID
     *
     * @return void
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function puraddorder()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data'], false);
        }
        $userID = $tokenRes['user_id'];

        $validate = new ValidateOrderPurAddOrder();
        if (!$validate->check(input('post.'))) {
            datamsg(400, $validate->getError(), ['status' => 400], false);
        }
        unset($validate);


        $purID     = (int)input('post.pur_id');
        $addressID = (int)input('post.dz_id');
        $couponID  = (int)input('post.coupon_id') ?: null;

        $purch = (function () use ($userID, $purID): Purch {
            $purch = Purch::fetchUserByID($userID, $purID);
            if (!$purch) {
                datamsg(400, '订单不存在', ['status' => 400], false);
            }

            return $purch;
        })();

        // 获取收获地址
        $shippingAddress = (function () use ($userID, $addressID): Address {
            $address = Address::fetchUserByID($userID, $addressID, true);
            if (!$address) {
                datamsg(400, '地址信息错误', ['status' => 400], false);
            }

            return $address;
        })();

        // 获取优惠券信息
        $memberCoupon = (function () use ($userID, $couponID, $purch): ?MemberCoupon {
            if (!$couponID) {
                return null;
            }

            // 正常商品 才能使用优惠券
            if (!$purch->isNormalGoods()) {
                datamsg(400, '优惠券数据错误', ['status' => 400], false);
            }

            $memberCoupon = MemberCoupon::fetchByUser($userID, $couponID);
            if (!$memberCoupon) {
                datamsg(400, '优惠券数据错误', ['status' => 400], false);
            }

            if ($memberCoupon->isUsed()) {
                datamsg(400, '优惠券已使用', ['status' => 400], false);
            }

            return $memberCoupon;
        })();

        // 获取商品信息
        $goodsShop = (function () use ($purch): GoodsShop {
            $goods = GoodsShop::fetchByID($purch->goods_shop_id);
            if (!$goods || !$goods->isOnSale()) {
                datamsg(400, '商品已下架或不存在', ['status' => 400], false);
            }

            // 商品规格属性
            if (!$goods->checkSpecAttr($purch->getGoodsSpecAttr())) {
                datamsg(400, '商品已下架或不存在', ['status' => 400], false);
            }

            return $goods;
        })();

        // 获取店铺信息
        $shop = (function () use ($goodsShop): Shops {
            $shop = Shops::fetchByID($goodsShop->shop_id);
            if (!$shop || !$shop->isOpened()) {
                if ($shop && ShopVacation::isInVacationByShopID($shop->id)) {
                    datamsg(400, '店铺休假中', ['status' => 400], false);
                }
                datamsg(400, '店铺已关闭或不存在', ['status' => 400], false);
            }
            return $shop;
        })();

        // 自营商品 自营需要缴纳自营保证金
        if ($goodsShop->isOwnedBySelf() && ApplyConfig::selfDepositRequired() && !ShopAdmin::isSelfDepositPaidByShopID($shop->id)) {
            datamsg(400, '商品已下架或不存在', ['status' => 400], false);
        }

        // 检查库存
        if (!$goodsShop->isSpecAttrStockSufficient($purch->getGoodsSpecAttr(), $purch->getQuantity())) {
            datamsg(400, "{$goodsShop->goods->getGoodsLangName($this->langID())} " . lang('库存不足'), ['status' => 400], false);
        }

        // 获取优惠券
        $coupon = (function () use ($memberCoupon): ?Coupon {
            if (!$memberCoupon) {
                return null;
            }

            $coupon = Coupon::fetchByID($memberCoupon->coupon_id);
            if (!$coupon) {
                datamsg(400, '优惠券数据错误', ['status' => 400], false);
            }

            if (!$coupon->isValid()) {
                datamsg(400, '优惠券不可用', ['status' => 400], false);
            }

            return $coupon;
        })();

        // 获取商品单价
        $goodsUnitPrice = (function () use ($goodsShop, $purch, $userID): float {
            // 判断是否是秒杀商品 todo 秒杀外包的 先这样处理
            if ($purch->isPlaceGoods() && $purch->hasPlaceGoodsID()) {
                $placeGoodsInfo = Db::connect(BranchService::getsaleDatabaseconfig())
                    ->name('place_goods')
                    ->where('id', $purch->getPlaceGoodsID())
                    ->find();
                if ($placeGoodsInfo) {
                    return $placeGoodsInfo['instant_price'];
                }
            }
            return moneyConvertPrecision($goodsShop->getSpecAttrSalePrice($purch->getGoodsSpecAttr()));
        })();

        // 计算商品总价
        $goodsTotalPrice = moneyCalculator()->mulByFactor($goodsUnitPrice, $purch->getQuantity());
        // 税费
        $taxFee = moneyCalculator()->mulByFactor($goodsShop->calculateTaxFee($goodsUnitPrice), $purch->getQuantity());
        // 运费
        $shoppingFee = (function () use ($shop, $goodsShop, $purch, $goodsTotalPrice, $shippingAddress): float {
            $shoppingFee      = 0.00;
            $shopFreeDelivery = ShopFreeDelivery::fetchByShopID($shop->id);
            switch (true) {
                // 店铺 免运费、商品 免运费
                case $shopFreeDelivery && $shopFreeDelivery->isFreeCost($goodsTotalPrice):
                case $goodsShop->isFreeShippingFee($goodsTotalPrice):

                    break;
                // 计算运费
                default:
                    $shoppingFee = computeShippingFee($goodsShop->goods->shop_id, $shippingAddress->cty_id, $shippingAddress->pro_id, $goodsShop->goods->cate_id, $goodsShop->getSpecAttrWeight($purch->getGoodsSpecAttr()), $purch->getQuantity());
            }

            return moneyConvertPrecision($shoppingFee);
        })();

        // 计算折扣金额——优惠金额
        $discountAmount = (function () use ($coupon, $goodsTotalPrice) {
            if (!$coupon) {
                return moneyConvertPrecision(0.00);
            }

            if (!$coupon->isEligibleForAmount($goodsTotalPrice)) {
                datamsg(400, '优惠券不可用', ['status' => 400], false);
            }

            return moneyConvertPrecision($coupon->dec_price);
        })();

        // 计算总价 商品总价 + 总税价 + 总运费 - 优惠金额
        $totalPrice = moneyCalculator()->sub(
            moneyCalculator()->sum($goodsTotalPrice, $taxFee, $shoppingFee),
            $discountAmount
        );

        // 判断 商品总价是否超过最大金额
        if (moneyIsAmountExceedsMax($totalPrice)) {
            datamsg(400, '商品总价超过最大金额', ['status' => 400], false);
        }

        //秒杀商品库存判断及处理 TODO 原来秒杀逻辑
        if (!empty($purch->isPlaceGoods())) {
            try {
                Db::connect(BranchService::getsaleDatabaseconfig())->startTrans();

                $place_goods_info = Db::connect(BranchService::getsaleDatabaseconfig())->name('place_goods')
                    ->lock(true)
                    ->where('id', $purch->getPlaceGoodsID())->find();

                FlashSaleService::checkGoodsCanBuy($place_goods_info['place_id'], $place_goods_info['goods_id'], $userID, $purch->getQuantity());

                //添加库存记录
                $create_data = [
                    'place_goods_id' => $purch->getPlaceGoodsID(),
                    'user_id'        => $userID,
                    'place_id'       => $place_goods_info['place_id'],
                    'goods_id'       => $place_goods_info['goods_id'],
                    'num'            => $purch->getQuantity(),
                    'created_at'     => date('Y-m-d H:i:s'),
                    'updated_at'     => date('Y-m-d H:i:s'),
                ];
                $r_stock     = $place_goods_info['r_stock'] - $purch->getQuantity();
                Db::connect(BranchService::getsaleDatabaseconfig())->name('place_goods')
                    ->where('id', $purch->getPlaceGoodsID())->update(['r_stock' => $r_stock]);
                $user_impose_id = Db::connect(BranchService::getsaleDatabaseconfig())->name('user_impose')->insertGetId($create_data);

                Db::connect(BranchService::getsaleDatabaseconfig())->commit();
            }catch (\RuntimeException $e){
                Db::connect(BranchService::getsaleDatabaseconfig())->rollback();
                datamsg(400, $e->getMessage(), ['status' => 400], false);
            }catch (\Exception $e){
                Db::connect(BranchService::getsaleDatabaseconfig())->rollback();
                datamsg(400, '订单创建失败', ['status' => 400], false);
            }
        }

        // 启动事务
        Db::startTrans();
        try {
            // 删除立即购买
            if (!(bool)$purch->delete()) {
                Db::rollback();
                throw new \Exception('删除立即购买失败');
            }

            // 核销优惠券
            if ($memberCoupon) {
                MemberCoupon::usageCoupon($memberCoupon->id);
            }

            // 消耗库存
            GoodsInventoryService::decrInventory($goodsShop->id, $purch->getGoodsSpecAttr(), $purch->getQuantity());

            // 总订单
            $orderZong = (function () use ($userID, $totalPrice): OrderZong {
                $orderZong = new OrderZong(['user_id' => $userID]);
                $orderZong->setTotalPrice($totalPrice);
                $orderZong->setPayTimeoutSeconds(OrderTimeout::normalPayTimeoutSeconds());
                $orderZong->save();
                return $orderZong;
            })();

            // 订单
            (function () use ($orderZong, $shop, $goodsShop, $purch, $shippingAddress, $totalPrice, $goodsTotalPrice, $taxFee, $shoppingFee, $discountAmount, $goodsUnitPrice, $memberCoupon, $coupon) {
                $order = new \app\api\model\Order([
                    'zong_id' => $orderZong->id,
                    'user_id' => $orderZong->user_id,
                    'shop_id' => $shop->id
                ]);

                $order->setTotalPrice($orderZong->total_price);
                $order->setPayTimeout($orderZong->time_out);

                $order->setShippingAddress($shippingAddress->contacts, $shippingAddress->phone, $shippingAddress->country, $shippingAddress->province, $shippingAddress->city, $shippingAddress->area, $shippingAddress->address);

                $order->setGoodsTotalPrice($goodsTotalPrice);
                $order->setTaxFee($taxFee);
                $order->setShippingFee($shoppingFee);
                $order->setDiscountAmount($discountAmount);

                if ($memberCoupon) {
                    $order->setCoupon($memberCoupon->id, $coupon->dec_price, $coupon->man_price);
                }

                $order->setGoodsSupplierID($goodsShop->goods->shop_id);

                // 设置采购运费
                if ($goodsShop->isBelongsToSupplier()) {
                    $order->setPurchaseShippingFee(
                        computePurchaseShippingFee($shippingAddress->cty_id, $shippingAddress->pro_id, $goodsShop->goods->cate_id, $goodsShop->getSpecAttrWeight($purch->getGoodsSpecAttr()), $purch->getQuantity())
                    );
                }

                $order->setInviteCode($purch->getInviteCode());

                // 创建商品订单详情
                $orderGoods = (function () use ($goodsShop, $purch, $goodsUnitPrice): OrderGoods {
                    $orderGoods = new OrderGoods([
                        'goods_shop_id' => $goodsShop->id,
                        'goods_attr_id' => $purch->getGoodsSpecAttr(),
                        'shop_id'       => $goodsShop->shop_id,
                        'goods_id'      => $goodsShop->goods_id,
                    ]);
                    $orderGoods->setGoodsInfo(
                        $purch->getGoodsSpecAttr(),
                        $goodsShop->getSpecAttrTitle($purch->getGoodsSpecAttr()),
                        $goodsShop->goods->goods_name,
                        $goodsShop->getSpecAttrThumbURL($purch->getGoodsSpecAttr()),
                        $goodsShop->goods->shop_id,
                        $goodsUnitPrice,
                        $purch->getQuantity()
                    );

                    return $orderGoods;
                })();

                $order->setOrderGoods($orderGoods);

                $order->together(\app\api\model\Order::RELATION_ORDER_GOODS)->save();
            })();

            Db::commit();
        } catch (\Exception $e) {
            Log::notice($e);
            Db::rollback();
            datamsg(400, '订单创建失败', ['status' => 400], false);
        }

        // 添加销量
        try {
            GoodsShop::incrSalesVolume($goodsShop->id, $purch->getGoodsSpecAttr(), $purch->getQuantity());
        } catch (\Exception $e) {
            Log::notice($e);
        }

        // 秒杀
        try {
            if (isset($user_impose_id)) {
                Db::connect(BranchService::getsaleDatabaseconfig())->name('user_impose')
                    ->where('id', $user_impose_id)->update(['zong_id' => $orderZong->id]);
            }
        } catch (\Exception $e) {
            Log::notice($e);
        }

        datamsg(200, '订单创建成功', ['order_number' => $orderZong->order_number], false);
    }

    /**
     * 购物车购买确认订单接口
     *
     * input('cart_idres') $cart_id 购物车ID：多个ID以逗号隔开
     *
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function cartbuy()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data'], false);
        }

        $userID = $tokenRes['user_id'];

        $validate = new OrderCartValidate();
        if (!$validate->scene(OrderCartValidate::SCENE_BUY)->check(input('post.'))) {
            datamsg(400, $validate->getError());
        }
        unset($validate);

        /** @var Cart[] $carts */
        $carts = (function () use ($userID): array {
            $cartIDRes = trim((string)input('post.cart_idres'));
            $cartIDs   = array_map('intval', explode(',', $cartIDRes));
            if (empty($cartIDs)) {
                datamsg(400, '购物车信息参数错误', ['status' => 400], false);
            }

            $carts = Cart::fetchUserListByIDs($userID, ...$cartIDs);
            if (empty($carts)) {
                datamsg(400, '购物车信息参数错误', ['status' => 400], false);
            }

            if (count($cartIDs) !== count($carts)) {
                datamsg(400, '购物车信息参数错误', ['status' => 400], false);
            }

            return $carts;
        })();

        // 检查商品状态
        (function () use ($carts) {
            $goodsshopFetcher = GoodsShop::createIDFetcher(...array_column($carts, 'goods_shop_id'))
                ->with([GoodsShop::RELATION_GOODS => [
                    GoodsShop::RELATION_GOODS_LANG_NAMES,
                    GoodsShop::RELATION_GOODS_OPTIONS,
                ]])
                ->with([
                    GoodsShop::RELATION_GOODS_OPTION_SHOPS,
                    GoodsShop::RELATION_GOODS_SHOP_STOCKS,
                ]);
            $shopFetcher      = Shops::createIDFetcher(...array_column($goodsshopFetcher->all(), 'shop_id'));

            foreach ($carts as $cart) {
                $goodsShop = (function () use ($cart, $goodsshopFetcher): GoodsShop {
                    $goodsShop = $goodsshopFetcher->fetch($cart->goods_shop_id);
                    if (!$goodsShop || !$goodsShop->isOnSale()) {
                        datamsg(400, '商品已下架或不存在', ['status' => 400], false);
                    }

                    // 商品规格属性
                    if (!$goodsShop->checkSpecAttr($cart->getGoodsSpecAttr())) {
                        datamsg(400, '商品已下架或不存在', ['status' => 400], false);
                    }

                    return $goodsShop;
                })();

                $shop = (function () use ($goodsShop, $shopFetcher): Shops {
                    $shop = $shopFetcher->fetch($goodsShop->shop_id);
                    if (!$shop || !$shop->isOpened()) {
                        if ($shop && ShopVacation::isInVacationByShopID($shop->id)) {
                            datamsg(400, '店铺休假中', ['status' => 400], false);
                        }
                        datamsg(400, '店铺已关闭或不存在', ['status' => 400], false);
                    }

                    return $shop;
                })();

                // 自营商品 自营保证金未支付
                if ($goodsShop->isOwnedBySelf() && ApplyConfig::selfDepositRequired() && !ShopAdmin::isSelfDepositPaidByShopID($shop->id)) {
                    datamsg(400, '商品已下架或不存在', ['status' => 400], false);
                }

                // 检查库存
                if ($cart->getQuantity() <= 0 || !$goodsShop->isSpecAttrStockSufficient($cart->getGoodsSpecAttr(), $cart->getQuantity())) {
                    datamsg(400, "{$goodsShop->goods->getGoodsLangName($this->langID())}库存不足", ['status' => 400], false);
                }
            }
        })();

        $cartIDsStr = implode(',', array_map(fn(Cart $cart) => $cart->id, $carts));
        datamsg(200, '操作成功', ['cart_idres' => $cartIDsStr]);
    }

    /**
     * 购物车购买确认订单详情接口
     *
     * input('cart_idres') 购物车id字符串
     * input('?$address_id') 收货地址id
     *
     * @return void
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function cartsure()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data'], false);
        }

        $userID = $tokenRes['user_id'];

        $validate = new OrderCartValidate();
        if (!$validate->scene(OrderCartValidate::SCENE_SURE)->check(input('post.'))) {
            datamsg(400, $validate->getError(), false);
        }
        unset($validate);

        $cartIDRes = trim((string)input('post.cart_idres'));
        $addressID = (int)input('post.address_id') ?: null;

        /** @var Cart[] $carts */
        $carts = (function () use ($userID, $cartIDRes): array {
            $cartIDs = array_map('intval', explode(',', $cartIDRes));
            if (empty($cartIDs)) {
                datamsg(400, '购物车信息参数错误', ['status' => 400], false);
            }

            $carts = Cart::fetchUserListByIDs($userID, ...$cartIDs);
            if (empty($carts)) {
                datamsg(400, '购物车信息参数错误', ['status' => 400], false);
            }

            if (count($cartIDs) !== count($carts)) {
                datamsg(400, '购物车信息参数错误', ['status' => 400], false);
            }

            return $carts;
        })();

        $goodsShopFetcher = GoodsShop::createIDFetcher(...array_column($carts, 'goods_shop_id'))
            ->with([GoodsShop::RELATION_GOODS => [
                GoodsShop::RELATION_GOODS_LANG_NAMES,
                GoodsShop::RELATION_GOODS_OPTIONS,
                GoodsShop::RELATION_GOODS_SPECS,
            ]])
            ->with([
                GoodsShop::RELATION_GOODS_OPTION_SHOPS,
                GoodsShop::RELATION_GOODS_SHOP_STOCKS,
            ]);
        $shopFetcher      = Shops::createIDFetcher(...array_column($goodsShopFetcher->all(), 'shop_id'));

        (function () use ($carts, $goodsShopFetcher, $shopFetcher) {
            foreach ($carts as $cart) {
                $goodsShop = (function () use ($cart, $goodsShopFetcher): GoodsShop {
                    $goods = $goodsShopFetcher->fetch($cart->goods_shop_id);
                    if (!$goods || !$goods->isOnSale()) {
                        datamsg(400, '商品已下架或不存在', ['status' => 400], false);
                    }

                    // 商品规格属性
                    if (!$goods->checkSpecAttr($cart->getGoodsSpecAttr())) {
                        datamsg(400, '商品已下架或不存在', ['status' => 400], false);
                    }

                    return $goods;
                })();

                $shop = (function () use ($goodsShop, $shopFetcher): Shops {
                    $shop = $shopFetcher->fetch($goodsShop->shop_id);
                    if (!$shop || !$shop->isOpened()) {
                        if ($shop && ShopVacation::isInVacationByShopID($shop->id)) {
                            datamsg(400, '店铺休假中', ['status' => 400], false);
                        }
                        datamsg(400, '店铺已关闭或不存在', ['status' => 400], false);
                    }

                    return $shop;
                })();

                // 自营商品 自营保证金未支付
                if ($goodsShop->isOwnedBySelf() && ApplyConfig::selfDepositRequired() && !ShopAdmin::isSelfDepositPaidByShopID($shop->id)) {
                    datamsg(400, '商品已下架或不存在', ['status' => 400], false);
                }

                // 检查库存
                if ($cart->getQuantity() <= 0 || !$goodsShop->isSpecAttrStockSufficient($cart->getGoodsSpecAttr(), $cart->getQuantity())) {
                    datamsg(400, "{$goodsShop->goods->getGoodsLangName($this->langID())}库存不足", ['status' => 400], false);
                }
            }
        })();

        // 获取收获地址
        $shippingAddress = $addressID ? Address::fetchUserByID($userID, $addressID, true) : null;

        // 按店铺分组
        $shopData = (function () use ($carts, $goodsShopFetcher, $shopFetcher, $shippingAddress, $userID): array {
            // 店铺分组
            $cartsShopGroup = array_reduce($carts, function ($carry, Cart $cart) {
                $carry[$cart->shop_id][] = $cart;
                return $carry;
            }, []);

            // 店铺优惠券提供器
            $shopCouponsProvider = (function () use ($userID, $cartsShopGroup, $goodsShopFetcher) {
                $memberCoupons = MemberCoupon::fetchUserListByShops($userID, array_keys($cartsShopGroup), true, false);
                $couponFetcher = Coupon::createIDFetcher(...array_column($memberCoupons, 'coupon_id'));

                // 按店铺分组
                $memberCouponsShopGroup = array_reduce($memberCoupons, function (array $carry, MemberCoupon $memberCoupon) {
                    $carry[$memberCoupon->shop_id][] = $memberCoupon;
                    return $carry;
                }, []);

                $currentDate = new \DateTimeImmutable();
                return function (int $shopID, float $totalGoodsPrice) use ($memberCouponsShopGroup, $couponFetcher, $currentDate) {
                    $data = ['usable' => [], 'unusable' => []];
                    if (!isset($memberCouponsShopGroup[$shopID])) {
                        return $data;
                    }

                    return array_reduce($memberCouponsShopGroup[$shopID], function (array $carry, MemberCoupon $memberCoupon) use ($couponFetcher, $totalGoodsPrice, $currentDate) {
                        $coupon = $couponFetcher->fetch($memberCoupon->coupon_id);
                        if (!$coupon) {
                            return $carry;
                        }

                        $data = array_merge(
                            $coupon->visible(['shop_id', 'man_price', 'dec_price', 'start_time', 'end_time'])->toArray(),
                            [
                                'id'              => $memberCoupon->id,
                                'coupon_id'       => $coupon->id,
                                'name'            => lang(Coupon::COUPON_TYPE_NAME),
                                'start_time_date' => $coupon->getStartAt() ? $coupon->getStartAt()->format('Y-m-d') : '',
                                'end_time_date'   => $coupon->getExpireAt() ? $coupon->getExpireAt()->format('Y-m-d') : '',
                            ]
                        );

                        $data = array_merge($data, moneyFormatAmounts(
                            array_intersect_key($data, array_flip(['man_price', 'dec_price']))
                        ));

                        if ($coupon->isAvailable($totalGoodsPrice, $currentDate)) {
                            $carry['usable'][] = $data;
                            return $carry;
                        }

                        switch (true) {
                            case !$coupon->isEligibleForAmount($totalGoodsPrice):
                                $data['explain'] = lang('不满足满减金额');
                                break;
                            case !$coupon->isWithinValidityPeriod($currentDate):
                                $data['explain'] = lang('优惠券过期');
                                break;
                            default:
                                $data['explain'] = lang('优惠券不可用');
                        }

                        $carry['unusable'][] = $data;
                        return $carry;
                    }, $data);
                };
            })();

            return array_map(function (array $carts, int $shopID) use ($shopFetcher, $goodsShopFetcher, $shippingAddress, $shopCouponsProvider) {
                $shop = $shopFetcher->fetch($shopID);

                // 运费计算器
                $shippingFeeComputer = (function () use ($shop, $carts, $goodsShopFetcher, $shippingAddress) {
                    // 当地址不存在时 默认为0
                    if (!$shippingAddress) {
                        return fn(Cart $cart) => moneyConvertPrecision(0);
                    }

                    // 店铺免运费
                    $isShopFreeShippingFee = (function () use ($shop, $carts, $goodsShopFetcher): bool {
                        $shopFreeDelivery = ShopFreeDelivery::fetchByShopID($shop->id);
                        if (!$shopFreeDelivery) {
                            return false;
                        }
                        // 计算店铺商品总价
                        $totalShopGoodsPrice = moneyCalculator()->sum(...array_map(
                            fn(Cart $cart) => moneyCalculator()->mulByFactor(
                                $goodsShopFetcher->fetch($cart->goods_shop_id)->getSpecAttrSalePrice($cart->getGoodsSpecAttr()),
                                $cart->getQuantity()
                            ),
                            $carts
                        ));

                        return $shopFreeDelivery->isFreeCost($totalShopGoodsPrice);
                    })();

                    return function (Cart $cart) use ($shop, $isShopFreeShippingFee, $goodsShopFetcher, $shippingAddress) {
                        if ($isShopFreeShippingFee) {
                            return 0;
                        }

                        $goodsShop = $goodsShopFetcher->fetch($cart->goods_shop_id);

                        $totalGoodsPrice = moneyCalculator()->mulByFactor(
                            $goodsShop->getSpecAttrSalePrice($cart->getGoodsSpecAttr()),
                            $cart->getQuantity()
                        );
                        if ($goodsShop->isFreeShippingFee($totalGoodsPrice)) {
                            return 0;
                        }

                        return computeShippingFee(
                            $goodsShop->goods->shop_id,
                            $shippingAddress->cty_id,
                            $shippingAddress->pro_id,
                            $goodsShop->goods->cate_id,
                            $goodsShop->getSpecAttrWeight($cart->getGoodsSpecAttr()),
                            $cart->getQuantity()
                        );
                    };
                })();

                $data = [
                    'shop_id'   => $shop->id,
                    'shop_name' => $shop->shop_name,
                    'shop_logo' => url_format($shop->logo),
                    'goods'     => array_map(function (Cart $cart) use ($shop, $goodsShopFetcher, $shippingFeeComputer) {
                        $goodsShop = $goodsShopFetcher->fetch($cart->goods_shop_id);

                        // 商品单价
                        $goodsUnitPrice = moneyConvertPrecision($goodsShop->getSpecAttrSalePrice($cart->getGoodsSpecAttr()));
                        // 计算商品总价
                        $totalGoodsPrice = moneyCalculator()->mulByFactor($goodsUnitPrice, $cart->getQuantity());
                        // 计算商品税价
                        $totalTaxPrice = moneyCalculator()->mulByFactor($goodsShop->calculateTaxFee($goodsUnitPrice), $cart->getQuantity());

                        // 当存在地址时 计算商品运费
                        $shippingFee = moneyConvertPrecision($shippingFeeComputer($cart));

                        $data = [
                            'cart_id'         => $cart->id,
                            'goods_shop_id'   => $goodsShop->id,
                            'shop_id'         => $goodsShop->shop_id,
                            'goods_id'        => $goodsShop->goods_id,
                            'goods_attr_id'   => $cart->getGoodsAttr(),
                            'num'             => $cart->getQuantity(),
                            'goods_name'      => $goodsShop->goods->getGoodsLangName($this->langID()),
                            'thumb_url'       => url_format($goodsShop->getSpecAttrThumbURL($cart->getGoodsSpecAttr())),
                            'status'          => $goodsShop->status,
                            'hasoption'       => $goodsShop->isMultipleOption(),
                            'goods_attr'      => $goodsShop->getSpecAttrSpecItemsTitle($cart->getGoodsSpecAttr(), ','),
                            'cate_id'         => $goodsShop->goods->cate_id,
                            'owner_id'        => $goodsShop->goods->shop_id,
                            'price'           => $goodsUnitPrice,
                            'tax_rate'        => $goodsShop->goods->tax_rate,
                            'stock'           => $goodsShop->getSpecAttrStock($cart->getGoodsSpecAttr()),
                            'total_price'     => $totalGoodsPrice,
                            'tax_price'       => $totalTaxPrice,
                            'transport_price' => $shippingFee,
                        ];

                        // 金额格式化
                        return array_merge($data, moneyFormatAmounts(
                            array_intersect_key($data, array_flip(['price', 'total_price', 'tax_price', 'transport_price']))
                        ));
                    }, $carts),
                ];

                $data['goods_price_total'] = moneyCalculator()->sum(...array_map(fn(array $goods) => $goods['total_price'], $data['goods']));
                $data['tax_price']         = moneyCalculator()->sum(...array_map(fn(array $goods) => $goods['tax_price'], $data['goods']));
                $data['transport_price']   = moneyCalculator()->sum(...array_map(fn(array $goods) => $goods['transport_price'], $data['goods']));
                $data['total_price']       = moneyCalculator()->sum($data['goods_price_total'], $data['tax_price'], $data['transport_price']);

                $data['coupon'] = $shopCouponsProvider($shop->id, $data['goods_price_total']);

                // 金额格式化
                return array_merge($data, moneyFormatAmounts(
                    array_intersect_key($data, array_flip(['goods_price_total', 'tax_price', 'transport_price', 'total_price']))
                ));
            }, $cartsShopGroup, array_keys($cartsShopGroup));
        })();

        $addressData = (function () use ($shippingAddress) {
            if (!$shippingAddress) {
                return '';
            }

            $addressData = $shippingAddress
                ? $shippingAddress->visible(['id', 'contacts', 'phone', 'cty_id', 'country', 'pro_id', 'province', 'address'])->toArray()
                : '';
        })();

        datamsg(200, '获取商品信息成功', [
            'address' => $addressData,
            'shop'    => $shopData,
        ]);
    }

    /**
     *  购物车购买创建订单接口
     *
     * input('cart_idres') 购物车id字符串
     * input('dz_id') 地址ID
     * input('coupon_id') 优惠券ID
     *
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function addorder()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }

        $userID = $tokenRes['user_id'];

        $validate = new OrderCartValidate();
        if (!$validate->scene(OrderCartValidate::SCENE_ADD_ORDER)->check(input('post.'))) {
            datamsg(400, $validate->getError(), ['status' => 400]);
        }
        unset($validate);

        $cartIDRes = trim((string)input('post.cart_idres'));
        $addressID = (int)input('post.dz_id');
        $couponID  = trim((string)input('post.coupon_id'));

        /** @var Cart[] $carts */
        $carts = (function () use ($userID, $cartIDRes): array {
            $cartIDs = array_map('intval', explode(',', $cartIDRes));
            if (empty($cartIDs)) {
                datamsg(400, '购物车信息参数错误', ['status' => 400]);
            }

            $carts = Cart::fetchUserListByIDs($userID, ...$cartIDs);
            if (empty($carts)) {
                datamsg(400, '购物车信息参数错误', ['status' => 400]);
            }

            if (count($cartIDs) !== count($carts)) {
                datamsg(400, '购物车信息参数错误', ['status' => 400]);
            }

            return $carts;
        })();

        // 获取收获地址
        $shippingAddress = (function () use ($userID, $addressID): Address {
            $address = Address::fetchUserByID($userID, $addressID, true);
            if (!$address) {
                datamsg(400, '地址信息错误', ['status' => 400]);
            }

            return $address;
        })();

        // 获取优惠券信息
        $memberCoupons = (function () use ($userID, $couponID): array {
            $memberCouponIDs = array_unique(array_filter(array_map('intval', explode(',', $couponID))));
            if (empty($memberCouponIDs)) {
                return [];
            }

            $memberCoupons = MemberCoupon::fetchUserListByIDs($userID, ...$memberCouponIDs);
            if (count($memberCoupons) !== count($memberCouponIDs)) {
                datamsg(400, '优惠券数据错误', ['status' => 400]);
            }

            foreach ($memberCoupons as $memberCoupon) {
                if ($memberCoupon->isUsed()) {
                    datamsg(400, '优惠券已使用', ['status' => 400]);
                }
            }

            return $memberCoupons;
        })();

        $goodsShopFetcher = GoodsShop::createIDFetcher(...array_column($carts, 'goods_shop_id'))
            ->with([GoodsShop::RELATION_GOODS => [
                GoodsShop::RELATION_GOODS_LANG_NAMES,
                GoodsShop::RELATION_GOODS_OPTIONS,
                GoodsShop::RELATION_GOODS_SPECS,
            ]])
            ->with([
                GoodsShop::RELATION_GOODS_OPTION_SHOPS,
                GoodsShop::RELATION_GOODS_SHOP_STOCKS,
            ]);
        $shopFetcher      = Shops::createIDFetcher(...array_column($goodsShopFetcher->all(), 'shop_id'));

        (function () use ($carts, $goodsShopFetcher, $shopFetcher) {
            foreach ($carts as $cart) {
                $goodsShop = (function () use ($cart, $goodsShopFetcher): GoodsShop {
                    $goodsShop = $goodsShopFetcher->fetch($cart->goods_shop_id);
                    if (!$goodsShop || !$goodsShop->isOnSale()) {
                        datamsg(400, '找不到相关商品信息', ['status' => 400]);
                    }

                    // 商品规格属性
                    if (!$goodsShop->checkSpecAttr($cart->getGoodsSpecAttr())) {
                        datamsg(400, '找不到相关商品信息', ['status' => 400]);
                    }

                    return $goodsShop;
                })();

                $shop = (function () use ($goodsShop, $shopFetcher): Shops {
                    $shop = $shopFetcher->fetch($goodsShop->shop_id);
                    if (!$shop || !$shop->isOpened()) {
                        if ($shop && ShopVacation::isInVacationByShopID($shop->id)) {
                            datamsg(400, '店铺休假中', ['status' => 400]);
                        }
                        datamsg(400, '店铺已关闭或不存在', ['status' => 400]);
                    }

                    return $shop;
                })();

                // 自营商品 自营保证金未支付
                if ($goodsShop->isOwnedBySelf() && ApplyConfig::selfDepositRequired() && !ShopAdmin::isSelfDepositPaidByShopID($shop->id)) {
                    datamsg(400, '商品已下架或不存在', ['status' => 400], false);
                }

                // 检查库存
                if ($cart->getQuantity() <= 0 || !$goodsShop->isSpecAttrStockSufficient($cart->getGoodsSpecAttr(), $cart->getQuantity())) {
                    datamsg(400, "{$goodsShop->goods->getGoodsLangName($this->langID())}库存不足", ['status' => 400]);
                }
            }
        })();

        $shopCouponProvider = (function () use ($memberCoupons, $shopFetcher) {
            if (empty($memberCoupons)) {
                return fn(int $shopID) => null;
            }

            $coupons      = Coupon::fetchListByIDs(...array_column($memberCoupons, 'coupon_id'));
            $couponsCount = count($coupons);
            // 优惠券数量与用户优惠券数量不一致
            if (count($memberCoupons) !== $couponsCount) {
                datamsg(400, '优惠券数据错误', ['status' => 400]);
            }

            // 判断 是否有无关店铺的优惠券
            if (array_filter($coupons, fn(Coupon $coupon) => !$shopFetcher->exists($coupon->shop_id))) {
                datamsg(400, '优惠券数据错误', ['status' => 400]);
            }

            // 一家店铺只能使用一张优惠券
            if ($couponsCount > 1) {
                $couponShopIDs = array_unique(array_map(fn(Coupon $coupon) => $coupon->shop_id, $coupons));
                if ($couponsCount != count($couponShopIDs)) {
                    datamsg(400, '优惠券数据错误', ['status' => 400]);
                }
            }

            // 优惠券是否有效
            foreach ($coupons as $coupon) {
                if (!$coupon->isValid()) {
                    datamsg(400, '优惠券数据错误', ['status' => 400]);
                }
            }

            $shopCoupon = array_combine(array_column($coupons, 'shop_id'), $coupons);

            return function (int $shopID) use ($shopCoupon): ?Coupon {
                return $shopCoupon[$shopID] ?? null;
            };
        })();

        // 生成订单信息
        /** @var \app\api\model\Order[] $orders */
        $orders = (function () use ($userID, $carts, $goodsShopFetcher, $shopFetcher, $shippingAddress, $memberCoupons, $shopCouponProvider): array {
            // 店铺分组
            $shopCarts = array_reduce($carts, function ($carry, Cart $cart) use ($goodsShopFetcher) {
                $carry[$cart->shop_id]['carts'][]           = $cart;
                $carry[$cart->shop_id]['goods_total_price'] = moneyCalculator()->add(
                    moneyCalculator()->mulByFactor($goodsShopFetcher->fetch($cart->goods_shop_id)->getSpecAttrSalePrice($cart->getGoodsSpecAttr()), $cart->getQuantity()),
                    $carry[$cart->shop_id]['goods_total_price'] ?? 0.00
                );
                return $carry;
            }, []);

            // 运费计算器
            $shippingFeeComputer = (function () use ($shopCarts, $shippingAddress, $shopFetcher, $goodsShopFetcher) {
                $cartShippingFees = [];

                foreach ($shopCarts as $shopID => $item) {
                    $shop = $shopFetcher->fetch($shopID);
                    // 店铺免运费
                    $shopFreeDelivery = ShopFreeDelivery::fetchByShopID($shop->id);
                    if ($shopFreeDelivery && $shopFreeDelivery->isFreeCost($item['goods_total_price'])) {
                        continue;
                    }
                    foreach ($item['carts'] as $cart) {
                        // 商品免运费
                        $goodsShop = $goodsShopFetcher->fetch($cart->goods_shop_id);
                        if ($goodsShop->isFreeShippingFee(moneyCalculator()->mulByFactor($goodsShop->getSpecAttrSalePrice($cart->getGoodsSpecAttr()), $cart->getQuantity()))) {
                            continue;
                        }
                        // 计算运费
                        $shippingFee = computeShippingFee(
                            $goodsShop->goods->shop_id,
                            $shippingAddress->cty_id,
                            $shippingAddress->pro_id,
                            $goodsShop->goods->cate_id,
                            $goodsShop->getSpecAttrWeight($cart->getGoodsSpecAttr()),
                            $cart->getQuantity()
                        );
                        if ($shippingFee > 0) {
                            $cartShippingFees[$cart->id] = moneyConvertPrecision($shippingFee);
                        }
                    }
                }

                return fn(int $cartID) => $cartShippingFees[$cartID] ?? 0.00;
            })();

            // 店铺优惠券
            $shopCouponComputer = (function () use ($shopCarts, $shopCouponProvider, $goodsShopFetcher) {
                /** @var array<int, float> $cartDiscountAmounts */
                $cartDiscountAmounts = [];

                $createCouponDiscountAmount = function (array $carts, Coupon $coupon, float $goodsTotalPrice) use (&$cartDiscountAmounts, $goodsShopFetcher) {
                    if (count($carts) === 1) {
                        $cartDiscountAmounts[$carts[0]->id] = moneyConvertPrecision($coupon->dec_price);
                    }

                    // 按价格排序 大的排前
                    usort(
                        $carts,
                        function (Cart $a, Cart $b) use ($goodsShopFetcher) {
                            $aTotalPrice = moneyCalculator()->mulByFactor($goodsShopFetcher->fetch($a->goods_shop_id)->getSpecAttrSalePrice($a->getGoodsSpecAttr()), $a->getQuantity());
                            $bTotalPrice = moneyCalculator()->mulByFactor($goodsShopFetcher->fetch($b->goods_shop_id)->getSpecAttrSalePrice($b->getGoodsSpecAttr()), $b->getQuantity());
                            return $bTotalPrice <=> $aTotalPrice;
                        }
                    );

                    $allocator = moneyCalculator()->allocate(
                        $coupon->dec_price,
                        $goodsTotalPrice,
                        count($carts)
                    );

                    foreach ($carts as $cart) {
                        $cartDiscountAmounts[$cart->id] = $allocator->allocate(
                            moneyCalculator()->mulByFactor(
                                $goodsShopFetcher->fetch($cart->goods_shop_id)->getSpecAttrSalePrice($cart->getGoodsSpecAttr()),
                                $cart->getQuantity()
                            )
                        );
                    }
                };

                foreach ($shopCarts as $shopID => $item) {
                    $coupon = $shopCouponProvider($shopID);
                    if (!$coupon) {
                        continue;
                    }
                    if (!$coupon->isEligibleForAmount($item['goods_total_price'])) {
                        datamsg(400, '优惠券数据错误', ['status' => 400]);
                    }

                    $createCouponDiscountAmount($item['carts'], $coupon, $item['goods_total_price']);
                }

                return fn(int $cartID) => $cartDiscountAmounts[$cartID] ?? 0.00;
            })();

            $memberCouponProvider = (function () use ($memberCoupons) {
                $data = array_reduce($memberCoupons, function (array $carry, MemberCoupon $memberCoupon) {
                    $carry[$memberCoupon->coupon_id] = $memberCoupon;
                    return $carry;
                }, []);

                return fn(int $couponID): MemberCoupon => $data[$couponID] ?? null;
            })();

            // 生成订单
            return array_map(function (Cart $cart) use ($goodsShopFetcher, $userID, $shippingAddress, $shippingFeeComputer, $shopCouponComputer, $shopCouponProvider, $memberCouponProvider): \app\api\model\Order {
                $goodsShop = $goodsShopFetcher->fetch($cart->goods_shop_id);

                // 获取商品单价
                $goodsUnitPrice = moneyConvertPrecision($goodsShop->getSpecAttrSalePrice($cart->getGoodsSpecAttr()));
                // 计算商品总价
                $goodsTotalPrice = moneyCalculator()->mulByFactor($goodsUnitPrice, $cart->getQuantity());
                // 税费
                $taxFee = moneyCalculator()->mulByFactor($goodsShop->calculateTaxFee($goodsUnitPrice), $cart->getQuantity());
                // 运费
                $shoppingFee = $shippingFeeComputer($cart->id);
                // 折扣金额——优惠金额
                $discountAmount = $shopCouponComputer($cart->id);

                // 计算订单总价 商品总价 + 总税价 + 总运费 - 优惠金额
                $totalPrice = moneyCalculator()->sub(
                    moneyCalculator()->sum($goodsTotalPrice, $taxFee, $shoppingFee),
                    $discountAmount
                );

                $order = new \app\api\model\Order([
                    'user_id' => $userID,
                    'shop_id' => $cart->shop_id,
                ]);
                $order->setTotalPrice($totalPrice);

                $order->setShippingAddress($shippingAddress->contacts, $shippingAddress->phone, $shippingAddress->country, $shippingAddress->province, $shippingAddress->city, $shippingAddress->area, $shippingAddress->address);

                $order->setGoodsTotalPrice($goodsTotalPrice);
                $order->setTaxFee($taxFee);
                $order->setShippingFee($shoppingFee);
                $order->setDiscountAmount($discountAmount);

                $coupon = $shopCouponProvider($cart->shop_id);
                if ($coupon) {
                    $order->setCoupon($memberCouponProvider($coupon->id)->id, $coupon->dec_price, $coupon->man_price);
                }

                $order->setGoodsSupplierID($goodsShop->goods->shop_id);
                // 设置采购运费
                if ($goodsShop->isBelongsToSupplier()) {
                    $order->setPurchaseShippingFee(
                        computePurchaseShippingFee(
                            $shippingAddress->cty_id,
                            $shippingAddress->pro_id,
                            $goodsShop->goods->cate_id,
                            $goodsShop->getSpecAttrWeight($cart->getGoodsSpecAttr()),
                            $cart->getQuantity()
                        )
                    );
                }

                // 创建商品订单详情
                $orderGoods = (function () use ($goodsShop, $cart, $goodsUnitPrice): OrderGoods {
                    $orderGoods = new OrderGoods([
                        'goods_shop_id' => $goodsShop->id,
                        'goods_attr_id' => $cart->getGoodsSpecAttr(),
                        'shop_id'       => $goodsShop->shop_id,
                        'goods_id'      => $goodsShop->goods_id,
                    ]);
                    $orderGoods->setGoodsInfo(
                        $cart->getGoodsSpecAttr(),
                        $goodsShop->getSpecAttrTitle($cart->getGoodsSpecAttr()),
                        $goodsShop->goods->getGoodsLangName($this->langID()),
                        $goodsShop->getSpecAttrThumbURL($cart->getGoodsSpecAttr()),
                        $goodsShop->goods->shop_id,
                        $goodsUnitPrice,
                        $cart->getQuantity()
                    );

                    return $orderGoods;
                })();

                $order->setOrderGoods($orderGoods);

                return $order;
            }, $carts);
        })();

        // 计算总价
        $totalPrice = moneyCalculator()->sum(...array_map(fn(\app\api\model\Order $order) => $order->total_price, $orders));

        // 判断 商品总价是否超过最大金额
        if (moneyIsAmountExceedsMax($totalPrice)) {
            datamsg(400, '商品总价超过最大金额', ['status' => 400]);
        }

        // 启动事务
        Db::startTrans();
        try {
            (function () use ($carts, $memberCoupons, $orders) {
                // 删除购物车
                foreach ($carts as $cart) {
                    $cart->delete();
                }

                // 核销优惠券
                if (!empty($memberCoupons)) {
                    foreach ($memberCoupons as $memberCoupon) {
                        MemberCoupon::usageCoupon($memberCoupon->id);
                    }
                }

                // 消耗库存
                foreach ($orders as $order) {
                    $orderGoods = $order->getOrderGoods();
                    GoodsInventoryService::decrInventory($orderGoods->goods_shop_id, $orderGoods->getGoodsSpecAttr(), $orderGoods->goods_num);
                }
            })();

            // 总订单
            $orderZong = (function () use ($userID, $totalPrice): OrderZong {
                $orderZong = new OrderZong(['user_id' => $userID]);
                $orderZong->setTotalPrice($totalPrice);
                $orderZong->setPayTimeoutSeconds(OrderTimeout::normalPayTimeoutSeconds());
                $orderZong->save();
                return $orderZong;
            })();

            // 订单
            foreach ($orders as $order) {
                $order->setZongID($orderZong->id);
                $order->setPayTimeout($orderZong->time_out);
                $order->together(\app\api\model\Order::RELATION_ORDER_GOODS)->save();
            }

            Db::commit();
        } catch (InsufficientStockException $e) {
            datamsg(400, '商品库存不足');
        }
        catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '创建订单失败' . $e->getMessage());
        }

        // 添加销量
        try {
            foreach ($orders as $order) {
                $orderGoods = $order->getOrderGoods();
                GoodsShop::incrSalesVolume($orderGoods->goods_shop_id, $orderGoods->getGoodsSpecAttr(), $orderGoods->goods_num);
            }
        } catch (\Exception $e) {
            Log::notice($e);
        }

        $data = [
            'order_number' => $orderZong->order_number,
            'balance'      => Member::fetchByID($userID)->getBalance(),
        ];

        // 金额格式化
        $data = array_merge($data, moneyFormatAmounts(
            array_intersect_key($data, array_flip(['balance']))
        ));

        datamsg(200, '创建订单成功', $data);
    }

    //    /**
    //     * 判断支付密码设置与否
    //     */
    // public function pdpaypwd()
    // {
    //     $tokenRes = $this->checkToken();
    //     if ($tokenRes['status'] == 400) {
    //         datamsg(400, $tokenRes['mess'], $tokenRes['data']);
    //     } else {
    //         $userId = $tokenRes['user_id'];
    //     }
    //
    //     $zhifupwd = Db::name('member')->where('id', $userId)->value('paypwd');
    //     if ($zhifupwd) {
    //         $zhifupwd = 1;
    //     } else {
    //         $zhifupwd = 0;
    //     }
    //     datamsg(200, '获取支付密码设置与否状态信息成功', ['zhifupwd' => $zhifupwd]);
    // }

    /**
     * 获取订单信息
     *
     * input('order_number') 订单编号
     *
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function getOrderInfo()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }

        $userID = $tokenRes['user_id'];
        if (!input('post.order_number')) {
            datamsg(400, '缺少订单号', ['status' => 400]);
        }

        $orderNumber = trim(input('post.order_number'));

        $orderZong = (function () use ($orderNumber, $userID): OrderZong {
            $orderZong = OrderZong::fetchUserByOrderNumber($userID, $orderNumber);
            if (!$orderZong) {
                datamsg(400, '找不到相关订单', ['status' => 400]);
            }
            return $orderZong;
        })();

        $orderInfoData = (function () use ($orderZong) {
            $data = $orderZong->toArray();

            // 金额格式化
            return array_merge($data, moneyFormatAmounts(
                array_intersect_key($data, array_flip(['total_price']))
            ));
        })();

        $shopData = (function () use ($orderZong): array {
            /** @var \app\api\model\Order[] $orders */
            $orders = (function () use ($orderZong): array {
                $orders = \app\api\model\Order::fetchListByZongID($orderZong->id);
                if (empty($orders)) {
                    datamsg(400, '找不到相关订单', ['status' => 400]);
                }
                $orders = load_relation($orders, \app\api\model\Order::RELATION_ORDER_GOODS);
                return $orders;
            })();

            // 店铺分组
            $shopOrders = array_reduce($orders, function ($carry, \app\api\model\Order $order) {
                $carry[$order->shop_id][] = $order;
                return $carry;
            }, []);

            $shopFetcher         = Shops::createIDFetcher(...array_keys($shopOrders));
            $memberCouponFetcher = MemberCoupon::createIDFetcher(...array_column($orders, 'coupon_id'));
            $couponFetcher       = Coupon::createIDFetcher(...array_column($memberCouponFetcher->all(), 'coupon_id'));

            $data = array_map(function (int $shopID, array $orders) use ($shopFetcher, $memberCouponFetcher, $couponFetcher) {
                $shop = $shopFetcher->fetch($shopID);
                if (!$shop) {
                    datamsg(400, '找不到相关订单', ['status' => 400]);
                }

                $data = [
                    'shop_id'    => $shop->id,
                    'shop_name'  => $shop->shop_name,
                    'shop_logo'  => url_format($shop->logo),
                    'order_list' => array_map(function (\app\api\model\Order $order) {
                        $data = $order->hidden([\app\api\model\Order::RELATION_ORDER_GOODS])->toArray();

                        $orderGoods             = $order->getOrderGoods();
                        $data['goods_shop_id']  = $orderGoods->goods_shop_id;
                        $data['goods_id']       = $orderGoods->goods_id;
                        $data['goods_name']     = $orderGoods->goods_name;
                        $data['thumb_url']      = url_format($orderGoods->getSpecAttrThumbURL());
                        $data['goods_attr_str'] = $orderGoods->getSpecAttrTitle();
                        $data['price']          = $orderGoods->price;
                        $data['goods_num']      = $orderGoods->goods_num;
                        $data['goods_attr_id']  = $orderGoods->getGoodsSpecAttr() ? $orderGoods->getGoodsSpecAttr()->toString() : '';

                        // 金额格式化
                        return array_merge($data, moneyFormatAmounts(
                            array_intersect_key($data, array_flip(['total_price', 'freight', 'tax_price', 'youhui_price', 'coupon_price', 'goods_price', 'price']))
                        ));
                    }, $orders),
                ];

                $data['tax_price']    = moneyCalculator()->sum(...array_map(fn(array $order) => $order['tax_price'], $data['order_list']));
                $data['freight']      = moneyCalculator()->sum(...array_map(fn(array $order) => $order['freight'], $data['order_list']));
                $data['youhui_price'] = moneyCalculator()->sum(...array_map(fn(array $order) => $order['youhui_price'], $data['order_list']));
                $data['total_price']  = moneyCalculator()->sum(...array_map(fn(array $order) => $order['total_price'], $data['order_list']));

                // 优惠券
                (function () use (&$data, $orders, $memberCouponFetcher, $couponFetcher) {
                    /** @var \app\api\model\Order $order */
                    $order = current($orders);
                    if (!$order->isUsedCoupon()) {
                        return;
                    }
                    $memberCoupon = $memberCouponFetcher->fetch($order->coupon_id);
                    if (!$memberCoupon) {
                        return;
                    }
                    $coupon = $couponFetcher->fetch($memberCoupon->coupon_id);
                    if (!$coupon) {
                        return;
                    }
                    $couponData = $coupon->toArray();

                    // 金额格式化
                    $data['coupon'] = array_merge($couponData, moneyFormatAmounts(
                        array_intersect_key($couponData, array_flip(['man_price', 'dec_price']))
                    ));
                })();

                return array_merge($data, moneyFormatAmounts(
                    array_intersect_key($data, array_flip(['tax_price', 'freight', 'youhui_price', 'total_price']))
                ));
            }, array_keys($shopOrders), $shopOrders);

            return $data;
        })();

        $payTypeData = (function () {
            $payTypes = PayType::fetchList();
            return array_map(function (PayType $payType) {
                $data             = $payType->toArray();
                $data['pay_name'] = lang($payType->getPayName());
                return $data;
            }, $payTypes);
        })();

        $data = [
            'orderInfo'   => $orderInfoData,
            'shop'        => $shopData,
            'payType'     => $payTypeData,
            'userBalance' => Member::fetchByID($userID)->getBalance(),
        ];

        // 金额格式化
        $data = array_merge($data, moneyFormatAmounts(
            array_intersect_key($data, array_flip(['userBalance']))
        ));

        datamsg(200, '操作成功', $data);
    }

    /**
     * 支付成功获取订单信息
     *
     * input('order_number') 订单编号
     *
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function getSuccessInfo()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $userID = (int)$tokenRes['user_id'];

        $orderNumber = trim(input('post.order_number'));
        if (!$orderNumber) {
            datamsg(400, '缺少订单号', ['status' => 400]);
        }

        $orderZong = (function () use ($userID, $orderNumber): OrderZong {
            $orderZong = OrderZong::fetchUserByOrderNumber($userID, $orderNumber);
            if (!$orderZong) {
                datamsg(400, '找不到相关订单', ['status' => 400]);
            }
            return $orderZong;
        })();

        $resultData = (function () use ($orderZong) {
            $orders               = \app\api\model\Order::fetchListByZongID($orderZong->id);
            $data                 = $orderZong->toArray();
            $data['total_price']  = $orderZong->getActualPrice();
            $data['coupon_price'] = moneyCalculator()->sum(...array_map(fn(\app\api\model\Order $order) => $order->youhui_price, $orders));

            // 金额格式化
            return array_merge($data, moneyFormatAmounts(
                array_intersect_key($data, array_flip(['total_price', 'coupon_price']))
            ));
        })();

        datamsg(200, '操作成功', $resultData);
    }


    public function unpaidOrderCancellation()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $userId = $tokenRes['user_id'];
        if (!input('post.order_id')) {
            datamsg(400, '缺少订单号', ['status' => 400]);
        }
        $order_id = input('post.order_id');
        OrderService::unpaidOrderCancellation($order_id, $userId);
        datamsg(200, '操作成功');
    }
}
