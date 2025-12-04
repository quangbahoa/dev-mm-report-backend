<?php

namespace app\api\controller;

use app\api\model\MemberCoupon;
use app\api\model\Order;
use app\api\model\OrderZong;
use app\api\validate\MemberOrderGetOrderInfo as GetOrderInfoValidate;
use app\api\validate\MemberOrderIndex as IndexValidate;
use app\internal\model\OrderTimeout;
use app\internal\model\ThApply;
use app\Service\FlashSaleService;
use app\Service\GoodsInventoryService;
use app\Service\LogisticsTracking;
use app\Service\OrderZongService;
use app\Service\GoodsService;
use app\Service\Notification\NotificationService;
use app\Service\OrderService;
use app\Service\ThApplyService;
use think\Db;
use think\db\Query;
use think\Log;
use function app\internal\moneyCalculator;
use function app\internal\moneyFormatAmounts;

class MemberOrder extends Common
{
    /**
     * @param Order $order
     * @return array array{order_zt: string, filter: int}
     */
    private static function orderFilter(Order $order): array
    {
        $data = [];
        switch (true) {
            case $order->isWaitPay():
                $data['order_zt'] = lang('待付款');
                $data['filter']   = 2;
                break;
            case $order->isWaitShopShipping():
                $data['order_zt'] = lang('待发货');
                $data['filter']   = 3;
                break;
            case $order->isWaitReceived():
                $data['order_zt'] = lang('待收货');
                $data['filter']   = 4;
                break;
            case $order->isCompleted():
                $data['order_zt'] = lang('已完成');
                $data['filter']   = 5;
                break;
            case $order->isCanceled():
                $data['order_zt'] = lang('已取消');
                $data['filter']   = 6;
                break;
        }
        return $data;
    }

    /**
     * 我的订单列表
     * @param $page，页码
     * @param $filter，类型：1全部，2待付款，3待发货，4待收货，5待评价，6已取消
     * @return void
     * @throws \think\exception\DbException
     */
    public function index()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $userID = $tokenRes['user_id'];

        $validate = new IndexValidate();
        if (!$validate->scene('index')->check(input('post.'))) {
            datamsg(400, $validate->getError());
        }
        unset($validate);

        $page     = (int)input('param.page') ?: 1;
        $pageSize = min((int)input('post.rows'), 100) ?: 10;
        $search   = trim(input('param.search')) ?: null;
        $filter   = (int)input('post.filter') ?: 1;

        // 处理 总，待付款，已取消
        if (in_array($filter, [1, 2, 6])) {
            $condition = function (Query $query) use ($search, $filter): Query {
                /** @var Query|Order $query */
                if ($search) {
                    $query->whereByKeywordsMatch(explode(' ', $search));
                }

                switch ($filter) {
                    case 2:
                        $query->whereByWaitPay();
                        break;
                    case 6:
                        $query->whereByCanceled();
                        break;
                }

                return $query;
            };

            $paginate = (function () use ($userID, $condition): Query {
                $orderAlias = Order::modelName();

                /** @var Query|Order $paidQuery */
                $paidQuery = $condition(Order::newModelQuery()->whereByHasShop()->whereByHasOrderGoods()->whereByHasOrderZong())
                    ->field('zong_id, id as order_id, 1 as paid, addtime')
                    ->where('user_id', $userID)
                    ->whereByShow()
                    ->whereExists(
                        OrderZong::newModelQuery()->fetchSql()->byPaid()->whereExp('id', "= `{$orderAlias}`.`zong_id`")->column('1')
                    );

                $unpaidQuery = $condition(Order::newModelQuery()->whereByHasShop()->whereByHasOrderGoods()->whereByHasOrderZong())
                    ->field('zong_id, 0 as order_id, 0 as paid, addtime')
                    ->where('user_id', $userID)
                    ->whereByShow()
                    ->whereNotExists(
                        OrderZong::newModelQuery()->fetchSql()->byPaid()->whereExp('id', "= `{$orderAlias}`.`zong_id`")->column('1')
                    )
                    ->group('zong_id');

                return Db::table($paidQuery->union($unpaidQuery->buildSql())->buildSql())->alias('all')->order('addtime desc');
            })()
                ->paginate(['page' => $page, 'list_rows' => $pageSize]);

            $resultData = (function () use ($paginate) {
                // 获取订单信息
                $orderFetcher = Order::createIDFetcher(...array_column(
                    array_filter($paginate->items(), fn($item) => (int)$item['paid'] === 1),
                    'order_id'
                ))->with([
                    Order::RELATION_ORDER_ZONG,
                    Order::RELATION_ORDER_GOODS,
                    Order::RELATION_SHOP,
                    Order::RELATION_ORDER_WULIU,
                    Order::RELATION_COMMENT
                ]);

                // 获取未支付总订单
                $unpaidOrderZongFetcher = OrderZong::createIDFetcher(...array_column(
                    array_filter($paginate->items(), fn($item) => (int)$item['paid'] === 0),
                    'zong_id'
                ))->with([
                    OrderZong::RELATION_ORDERS => [Order::RELATION_ORDER_GOODS]
                ]);

                return $paginate->each(function (array $item) use ($orderFetcher, $unpaidOrderZongFetcher) {
                    if ((int)$item['paid'] === 1) { // 已支付订单
                        $order = $orderFetcher->fetch($item['order_id']);

                        $data = array_merge(
                            ['order_number_zong' => $order->order_zong->order_number, 'zong_state' => $order->order_zong->state],
                            array_merge(
                                $order->visible([
                                    'id', 'zong_id', 'ordernumber', 'shop_id',
                                    'total_price', 'tax_price', 'freight', 'youhui_price', 'addtime', 'time_out',
                                    'state', 'zf_type', 'pay_time', 'fh_status', 'order_status', 'finish_time', 'zdsh_time', 'shouhou', 'ping',
                                ])->toArray(),
                                ['addtime_date' => date('Y-m-d H:i:s', $order->addtime)]
                            ),
                            ['shop_name' => $order->shop->shop_name, 'shop_logo' => $order->shop->logo],
                            array_merge($order->order_goods->visible(['goods_shop_id', 'goods_id', 'goods_attr_id', 'goods_attr_str', 'goods_name', 'thumb_url', 'goods_num', 'price'])
                                ->toArray(), ['goods_status' => $order->order_goods->status]),
                            $order->order_wuliu ? $order->order_wuliu->visible(['ps_name', 'ps_num'])->toArray() : ['ps_name' => null, 'ps_num' => null],
                            ['is_comment' => $order->comment ? 1 : 0]
                        );

                        $data = array_merge($data, self::orderFilter($order));

                        if ($data['state'] == 0) {
                            $data['time_out_label'] = getFormDate($data['time_out'] - time());
                            $data['timeout']        = max(0, $data['time_out'] - time());
                        }
                        $data['is_after_sale'] = $data['finish_time'] >= time() ? 1 : 0;

                        // 金额格式化
                        return array_merge($data, moneyFormatAmounts(
                            array_intersect_key($data, array_flip(['total_price', 'tax_price', 'freight', 'youhui_price', 'price']))
                        ));
                    } else { // 未支付订单
                        $orderZong            = $unpaidOrderZongFetcher->fetch($item['zong_id']);
                        $data                 = [
                            'zong_id'           => $orderZong->id,
                            'order_number_zong' => $orderZong->order_number,
                            'zong_state'        => $orderZong->state,
                            'addtime'           => $orderZong->addtime,
                            'total_price'       => $orderZong->total_price,
                            'goods_num'         => 0,
                            'price'             => 0,
                            'ordernumber'       => '',
                            'goods_name'        => '',
                            'thumb_url'         => '',
                            'goods_attr_str'    => '',
                        ];
                        $data['addtime_date'] = date('Y-m-d H:i:s', $data['addtime']);

                        $data['shouhou'] = count(array_filter($orderZong->orders, fn(Order $order) => $order->isAfterSale())) ? Order::SHOU_HOU_TRUE : Order::SHOU_HOU_FALSE;

                        $data = array_merge( // 关联商品信息
                            $data,
                            (function () use ($orderZong) {
                                /** @var Order $order */
                                $order = current($orderZong->orders);
                                return [
                                    'shop_id'       => $order->shop_id,
                                    'shop_name'     => $order->shop->shop_name,
                                    'shop_logo'     => $order->shop->logo,
                                    'goods_shop_id' => $order->order_goods->goods_shop_id,
                                    'goods_id'      => $order->order_goods->goods_id,
                                    'goods_attr_id' => $order->order_goods->goods_attr_id,
                                    'goods_status'  => $order->order_goods->status,
                                    'thumb_url'     => $order->order_goods->thumb_url,
                                ];
                            })(),
                        );

                        $data['order_list'] = array_map(function (Order $order) {
                            $data = array_merge(
                            // order 信息
                                array_merge(
                                    $order->visible([
                                        'id', 'zong_id', 'ordernumber', 'shop_id', 'total_price', 'tax_price', 'freight', 'youhui_price', 'addtime', 'time_out',
                                        'state', 'zf_type', 'pay_time', 'fh_status', 'order_status', 'finish_time', 'zdsh_time', 'shouhou', 'ping'])->toArray(),
                                    ['addtime_date' => date('Y-m-d H:i:s', $order->addtime)]
                                ),
                                // order_goods 信息
                                array_merge(
                                    $order->order_goods->visible([
                                        'goods_shop_id', 'goods_id', 'goods_attr_id', 'goods_name', 'thumb_url', 'goods_attr_str', 'goods_num', 'price'
                                    ])->toArray(),
                                    ['goods_status' => $order->order_goods->status]),
                            );

                            // 金额格式化
                            return array_merge($data, moneyFormatAmounts(
                                array_intersect_key($data, array_flip(['total_price', 'tax_price', 'freight', 'youhui_price', 'price']))
                            ));
                        }, $orderZong->orders);

                        if ($orderZong->isUnPayed()) {
                            $data['state']          = Order::STATE_UNPAID;
                            $data['fh_status']      = Order::FH_STATUS_UNSHIPPED;
                            $data['order_status']   = Order::ORDER_STATUS_NOT_RECEIVED;
                            $data['ping']           = Order::PING_PENDING;
                            $data['is_after_sale']  = 0;
                            $data['time_out_label'] = getFormDate(current($data['order_list'])['time_out'] - time());
                            $data['timeout']        = max(0, current($data['order_list'])['time_out'] - time());
                            $data['order_zt']       = lang("待付款");
                            $data['filter']         = 2;
                        } else {
                            $data['state']         = Order::STATE_UNPAID;
                            $data['fh_status']     = Order::FH_STATUS_UNSHIPPED;
                            $data['order_status']  = Order::ORDER_STATUS_CANCELED;
                            $data['ping']          = Order::PING_PENDING;
                            $data['is_after_sale'] = 0;
                            $data['order_zt']      = lang("已取消");
                            $data['filter']        = 6;
                        }

                        // 金额格式化
                        return array_merge($data, moneyFormatAmounts(
                            array_intersect_key($data, array_flip(['total_price', 'price']))
                        ));
                    }
                });
            })();
            datamsg(200, '获取订单信息成功', $resultData);
        }

        $paginate = (function () use ($userID, $search, $filter): Query {
            $query = Order::newModelQuery()
                ->with([
                    Order::RELATION_ORDER_ZONG,
                    Order::RELATION_ORDER_GOODS,
                    Order::RELATION_SHOP,
                    Order::RELATION_ORDER_WULIU,
                    Order::RELATION_COMMENT,
                    Order::RELATION_TH_APPLY,
                ])
                ->whereByHasShop()
                ->whereByHasOrderGoods()
                ->whereByHasOrderZong();

            $query->where('user_id', $userID)
                ->whereByShow();

            if ($search) {
                $query->whereByKeywordsMatch(explode(' ', $search));
            }

            switch ($filter) {
                case 3: // 待发货
                    $query->whereByWaitShipping()
                        ->sortByPayTime();
                    break;
                case 4: // 待收货
                    $query->whereByWaitReceived()
                        ->sortByShippingTime();
                    break;
                case 5: // 已完成
                    $query->whereByCompleted()
                        ->sortByReceivedTime();
                    break;
                case 9: // 售后
                    $query->whereByAfterSales()
                        ->sortByAddTime();
                    break;
            }
            return $query;
        })()
            ->paginate(['page' => $page, 'list_rows' => $pageSize]);

        $resultData = (function () use ($filter, $paginate) {
            return $paginate->each(function (Order &$item) use ($filter) {
                $item = (function () use ($filter, $item) {
                    $data = array_merge(
                        ['order_number_zong' => $item->order_zong->order_number, 'zong_state' => $item->order_zong->state],
                        array_merge(
                            $item->visible([
                                'id', 'ordernumber', 'shop_id', 'total_price', 'tax_price', 'freight', 'youhui_price', 'addtime', 'time_out',
                                'state', 'zf_type', 'pay_time', 'fh_status', 'order_status', 'finish_time', 'zdsh_time', 'shouhou', 'ping'
                            ])->toArray(),
                            ['addtime_date' => date('Y-m-d H:i:s', $item->addtime)]
                        ),
                        ['shop_name' => $item->shop->shop_name, 'shop_logo' => $item->shop->logo],
                        array_merge($item->order_goods->visible(['goods_shop_id', 'goods_id', 'goods_attr_id', 'goods_attr_str', 'goods_name', 'thumb_url', 'goods_num', 'price'])
                            ->toArray(), ['goods_status' => $item->order_goods->status]),
                        $item->order_wuliu ? $item->order_wuliu->visible(['ps_name', 'ps_num'])->toArray() : ['ps_name' => null, 'ps_num' => null],
                        ['is_comment' => $item->comment ? 1 : 0]
                    );

                    if ($filter !== 9) {
                        $data = array_merge($data, self::orderFilter($item));
                    } else {
                        $thApply = $item->th_apply;
                        if ($thApply) {
                            $data['th_apply_data']                    = $thApply->toArray();
                            $data['th_apply_data']['apply_time_date'] = date('Y-m-d H:i:s', $thApply->apply_time);
                            switch ($thApply->apply_status) {
                                case ThApply::APPLY_STATUS_PENDING:
                                    $data['order_zt'] = lang('售后处理中');
                                    break;
                                case ThApply::APPLY_STATUS_PENDING_REFUND:
                                    $data['order_zt'] = lang('退款处理中');
                                    break;
                                case ThApply::APPLY_STATUS_PENDING_RETURN:
                                    $data['order_zt'] = lang('待寄回商品');
                                    break;
                                case ThApply::APPLY_STATUS_REJECTED_BY_SHOP:
                                    $data['order_zt'] = lang('商家拒绝退款');
                                    break;
                                case ThApply::APPLY_STATUS_COMPLETED:
                                    $data['order_zt'] = lang('售后已完成');
                                    break;
                                case ThApply::APPLY_STATUS_CANCELLED_BY_USER:
                                    $data['order_zt'] = lang('用户撤销');
                                    break;
                                case ThApply::APPLY_STATUS_PENDING_PLATFORM_ACTION:
                                    $data['order_zt'] = lang('待平台处理');
                                    break;

                            }
                            $data['filter'] = 9;
                        }
                    }

                    // 金额格式化
                    return array_merge($data, moneyFormatAmounts(
                        array_intersect_key($data, array_flip(['total_price', 'tax_price', 'freight', 'youhui_price', 'price']))
                    ));
                })();
                return $item;
            });
        })();

        datamsg(200, '获取订单信息成功', $resultData);
    }

    /**
     * 订单详情
     * @param $order_number，订单编号：当type =1时为订单编号，为type=2时为总订单号
     * @param $type，类型：1为订单，2为总订单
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

        $validate = new GetOrderInfoValidate();
        if (!$validate->check(input('post.'))) {
            datamsg(400, $validate->getError());
        }
        unset($validate);

        $orderID     = (int)input('post.id') ?: null;
        $orderNumber = trim(input('post.order_number'));
        $type        = (int)input('post.type') ?: 0;

        if ($type === 1) {
            $order = (function () use ($userID, $orderID, $orderNumber): Order {
                if (!$orderID && !$orderNumber) {
                    datamsg(400, '缺少订单号');
                }
                $query = Order::newModelQuery()
                    ->whereByHasOrderGoods()
                    ->where('user_id', $userID);
                $orderID ? $query->where('id', $orderID) : $query->where('ordernumber', $orderNumber);

                $order = $query->find();
                if (!$order) {
                    datamsg(400, '找不到相关订单');
                }
                return $order;
            })();

            $orderZong = $order->order_zong;
            $orders    = [$order];
            unset($order);
        } else {
            $orderZong = (function () use ($userID, $orderNumber): OrderZong {
                if (!$orderNumber) {
                    datamsg(400, '缺少订单号');
                }
                $orderZong = OrderZong::newModelQuery()
                    ->where('user_id', $userID)
                    ->where('order_number', $orderNumber)
                    ->find();
                if (!$orderZong) {
                    datamsg(400, '找不到相关订单');
                }
                return $orderZong;
            })();

            $orders = (function () use ($userID, $orderZong) {
                $orders = Order::newModelQuery()
                    ->with([
                        Order::RELATION_SHOP,
                        Order::RELATION_ORDER_GOODS,
                        Order::RELATION_MEMBER_COUPON => [MemberCoupon::RELATION_COUPON],
                        Order::RELATION_ORDER_WULIU,
                        Order::RELATION_COMMENT,
                    ])
                    ->whereByHasOrderGoods()
                    ->where('user_id', $userID)
                    ->where('zong_id', $orderZong->id)
                    ->select();
                if (!$orders) {
                    datamsg(400, '找不到相关订单');
                }

                return $orders;
            })();
        }

        $resultData = (function () use ($orderZong, $orders) {
            $data = [
                'order_zong_number' => $orderZong->order_number ?? '',
                'ordernumber'       => implode(',', array_column($orders, 'ordernumber')),
                'total_price'       => moneyCalculator()->sum(...array_column($orders, 'total_price')),
                'shouhou'           => count(array_filter($orderZong->orders, fn(Order $order) => $order->isAfterSale())) ? Order::SHOU_HOU_TRUE : Order::SHOU_HOU_FALSE,
            ];
            /** @var Order $order */
            $order                  = current($orders);
            $data['contacts']       = $order->contacts;
            $data['telephone']      = $order->telephone;
            $data['address']        = "{$order->country} , {$order->province} , {$order->city} , {$order->area} , {$order->address}";
            $data['addtime_date']   = date('Y-m-d H:i:s', $order->addtime);
            $data['state']          = $order->state;
            $data['pay_time_date']  = $order->pay_time ? date('Y-m-d H:i:s', $order->pay_time) : '';
            $data['fh_status']      = $order->fh_status;
            $data['fh_time_date']   = $order->fh_time ? date('Y-m-d H:i:s', $order->fh_time) : '';
            $data['order_status']   = $order->order_status;
            $data['coll_time_date'] = $order->coll_time ? date('Y-m-d H:i:s', $order->coll_time) : '';
            $data['is_comment']     = $order->comment ? 1 : 0;

            $data = array_merge($data, self::orderFilter($order));

            if ($order->isWaitPay()) {
                $data['time_out_label'] = getFormDate($order->time_out - time(), false);
                $data['timeout']        = max(0, $order->time_out - time() - time());
            }

            if ($order->order_wuliu) {
                $data['ps_name']     = $order->order_wuliu->ps_name;
                $data['ps_num']     = $order->order_wuliu->ps_num;
                $data['expressList'] = LogisticsTracking::tracking($order->order_wuliu->ps_num, $order->order_wuliu->ps_name, $order->order_wuliu->telephone);
            } else if ($order->fh_status === Order::FH_STATUS_SHIPPED){
                $data['expressList'] = LogisticsTracking::getLogisticsPendingInfo($order->fh_time);
            }

            $data['shop'] = (function () use ($orderZong, $orders) {
                // 按店铺分组
                $data = [];
                foreach ($orders as $order) {
                    if (!isset($data[$order->shop_id])) {
                        $data[$order->shop_id] = [
                            'shop_id'           => $order->shop_id,
                            'shop_name'         => $order->shop->shop_name ?? '',
                            'shop_logo'         => $order->shop->logo ?? '',
                            'order_zong_number' => $orderZong->order_number ?? '',
                            'coupon'            => (function () use ($order) {
                                $memberCoupon = $order->member_coupon;
                                if (!$memberCoupon || !$memberCoupon->coupon) {
                                    return null;
                                }
                                $data = [
                                    'id'        => $memberCoupon->id,
                                    'coupon_id' => $memberCoupon->coupon_id,
                                    'man_price' => $memberCoupon->coupon->man_price,
                                    'dec_price' => $memberCoupon->coupon->dec_price,
                                ];
                                return $data;
                            })()
                        ];
                    }

                    $data[$order->shop_id]['order_list'][] = (function () use ($order, $orderZong) {
                        $data = $order->hidden([
                            Order::RELATION_SHOP,
                            Order::RELATION_ORDER_GOODS,
                            Order::RELATION_MEMBER_COUPON,
                            Order::RELATION_ORDER_WULIU,
                            Order::RELATION_COMMENT,
                        ])
                            ->toArray();

                        $data['order_zong_number'] = $orderZong->order_number ?? '';
                        $data['goodsinfo']         = (function () use ($order) {
                            $data              = $order->order_goods->visible([
                                'id', 'goods_shop_id', 'goods_id', 'goods_attr_id', 'goods_attr_str', 'goods_name', 'thumb_url', 'goods_num', 'price'
                            ])->toArray();
                            $data['shop_id']   = $order->shop_id;
                            $data['shop_name'] = $order->shop->shop_name ?? '';
                            $data['shop_logo'] = $order->shop->logo ?? '';

                            // 金额格式化
                            return array_merge($data, moneyFormatAmounts(
                                array_intersect_key($data, array_flip(['price']))
                            ));
                        })();

                        // 金额格式化
                        return array_merge($data, moneyFormatAmounts(
                            array_intersect_key($data, array_flip(['total_price', 'goods_price', 'tax_price', 'freight', 'youhui_price', 'coupon_price']))
                        ));
                    })();
                }

                foreach ($data as $key => $value) {
                    $data[$key]['total_price']  = moneyCalculator()->sum(...array_column($orders, 'total_price'));
                    $data[$key]['goods_price']  = moneyCalculator()->sum(...array_column($orders, 'goods_price'));
                    $data[$key]['tax_price']    = moneyCalculator()->sum(...array_column($orders, 'tax_price'));
                    $data[$key]['freight']      = moneyCalculator()->sum(...array_column($orders, 'freight'));
                    $data[$key]['youhui_price'] = moneyCalculator()->sum(...array_column($orders, 'youhui_price'));

                    // 金额格式化
                    $data[$key] = array_merge($data[$key], moneyFormatAmounts(
                        array_intersect_key($data[$key], array_flip(['total_price', 'goods_price', 'tax_price', 'freight', 'youhui_price']))
                    ));
                }

                return array_values($data);
            })();

            // 金额格式化
            return array_merge($data, moneyFormatAmounts(
                array_intersect_key($data, array_flip(['total_price']))
            ));
        })();

        datamsg(200, '获取订单详情成功', $resultData);
    }

    /**
     * 确认收货
     * @param $order_number，订单编号
     * @return void
     * @throws \think\Exception
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     * @throws \think\exception\PDOException
     */
    public function confirm()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $userId = $tokenRes['user_id'];

        $order_number = trim(input('post.order_number'));

        if (!$order_number) {
            datamsg(400, '缺少订单号', ['status' => 400]);
        }

        db()->startTrans();
        try {
            /** @var Order|null $order */
            $order = Order::newModelQuery()
                ->where('ordernumber', $order_number)
                ->lock(true)
                ->find();

            if (!$order || $order->user_id != $userId) {
                db()->rollback();
                datamsg(400, '找不到相关类型订单', ['status' => 400], false);
            }

            $thApply = \app\api\model\ThApply::fetchByOrderId($order->id);
            if ($thApply && !$thApply->isDone()) {
                db()->rollback();
                datamsg(400, '请先完成退货申请');
            }
            try {
                // 收货
                $order->receive();
            } catch (\Exception $e) {
                db()->rollback();
                datamsg(400, '操作失败', ['status' => 400], false);
            }
            $orderFinishTime =  time() + OrderTimeout::orderFinishSeconds();
            $order->setFinishTime($orderFinishTime);
            $order->save();

            db()->commit();
        } catch (\Exception $e) {
            db()->rollback();
            datamsg(400, '操作失败', ['status' => 400], false);
        }

        //订单完成app推送
        try {
            NotificationService::sendAppNotificationByUserId([
                'user_id' => $userId,
                'title' => 'Đơn hàng đã hoàn thành',
                'body' => 'Đơn hàng của bạn đã hoàn thành! Cảm ơn bạn đã ủng hộ, rất mong được phục vụ bạn lần sau!'
            ]);
        } catch (\Exception $e) {
            Log::info($e);
        }

        Log::info("订单id:{$order->id}确认收货");
        datamsg(200, '成功', ['status' => 200], false);
    }

    /**
     * 取消订单
     * @param $order_number，订单编号
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function cancel()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $userID = $tokenRes['user_id'];

        $orderNumber = trim(input('post.order_number'));

        $orderZong = (function () use ($userID, $orderNumber): OrderZong {
            if (empty($orderNumber)) {
                datamsg(400, '缺少订单号', ['status' => 400]);
            }
            $orderZong = OrderZong::newModelQuery()
                ->with([OrderZong::RELATION_ORDERS => [Order::RELATION_ORDER_GOODS]])
                ->where('user_id', $userID)
                ->where('order_number', $orderNumber)
                ->find();
            if (!$orderZong) {
                datamsg(400, '找不到相关类型订单', ['status' => 400]);
            }

            return $orderZong;
        })();

        try {
            OrderZongService::cancel($orderZong->id);
            FlashSaleService::orderCancel($orderZong->id);
        } catch (\Exception $e) {
            datamsg(400, '取消订单失败', ['status' => 400]);
        }

        // 退回库存
        (function () use ($orderZong) {
            foreach ($orderZong->orders as $order) {
                $orderGoods = $order->order_goods;
                try {
                    if ($orderGoods) {
                        GoodsInventoryService::returnInventory($orderGoods->goods_shop_id, $orderGoods->goods_spec_attr, $orderGoods->goods_num);
                    }
                } catch (\Exception $e) {
                    Log::notice($e);
                }
            }
        })();

        datamsg(200, '取消订单成功', ['status' => 200]);
    }

    /**
     * 删除订单
     * @param $order_number，订单编号：当type =1时为订单编号，为type=2时为总订单号
     * @param $type，类型：1为订单，2为总订单
     * @return void
     * @throws \think\Exception
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     * @throws \think\exception\PDOException
     */
    public function delorder()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }

        $userId = $tokenRes['user_id'];

        $type        = (int)input('post.type') ?: 1;
        $orderNumber = trim(input('post.order_number'));

        $orders = (function() use($type, $orderNumber, $userId) {
            if ($type == 1) {
                $order = Order::fetchByOrderNumber($orderNumber);
                // 只有取消的订单才可以删除
                if (!$order || $order->user_id != $userId ||!$order->isCanceled()) {
                    datamsg(400, '找不到相关类型订单', ['status' => 400]);
                }
                return [$order];
            }
            $orderZong = OrderZong::fetchUserByOrderNumber($userId, $orderNumber);
            if (!$orderZong || !$orderZong->isCanceled()) {
                datamsg(400, '找不到相关类型订单', ['status' => 400]);
            }
            return $orderZong->orders;
        })();

        db()->startTrans();
        try {
            foreach ($orders as $order) {
                $order->del();
                $order->save();
            }
            db()->commit();
        } catch (\Exception $e) {
            Log::notice($e);
            db()->rollback();
            datamsg(400, '删除订单失败', ['status' => 400]);
        }
        datamsg(200, '删除订单成功', ['status' => 200]);
    }

    public function getExpressList()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $userId    = $tokenRes['user_id'];
        $ps_name   = input('post.ps_name');
        $ps_num    = input('post.ps_num');
        $logistics = Db::name('logistics')->where(['log_name' => $ps_name])->find();
        $order     = Db::name('order')->alias('a')
            ->join('sp_order_wuliu b', 'a.id = b.order_id')
            ->where(['a.user_id' => $userId, 'b.ps_num' => $ps_num])
            ->field('a.telephone')
            ->find();
        $phone     = substr($order['telephone'], -4);
        if (!$ps_name || !$ps_num) {
            datamsg(400, '参数错误');
        }
        $res = getExpressList($ps_num, $logistics['kdniao_code'], $phone);
        datamsg(200, '成功', $res);
    }

    public function orderReturnInfo()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }
        $userId       = $tokenRes['user_id'];
        $order_number = input('post.order_number');
        $order        = Db::name('order')->where(['ordernumber' => $order_number, 'user_id' => $userId])->find();
        if (!$order) {
            datamsg(400, '未找到相关订单信息');
        }
        $th_apply = Db::name('th_apply')->where(['order_id' => $order['id']])->find();
        if ($th_apply != null) {
            //退货寄回显示单号
            if ($th_apply['dcfh_status'] == 1) {
                $tui_wuliu          = Db::name('tui_wuliu')->where(['th_id' => $th_apply['id']])->field('ps_name,ps_num,logistics_id')->find();
                $th_apply['return'] = $tui_wuliu;
            }

            $th_apply['shop_shdz'] = ThApplyService::getAfterSalesAddress($th_apply['order_id'], $th_apply['shop_id']);
        }

        api_return(compact('order', 'th_apply'));
    }

    /**
     * 获取是否仅支付一个订单
     *
     * @return void
     * @throws \think\Exception
     */
    public function onlyOnePaid()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }

        $userId = $tokenRes['user_id'];

        $isOnlyOnePaid = OrderZong::memberOnlyOnePaid($userId);

        datamsg(200, '成功', [
            'is_only_one_paid' => $isOnlyOnePaid,
        ]);
    }
}
