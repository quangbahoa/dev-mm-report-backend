<?php
declare(strict_types=1);

namespace app\Service;

use app\internal\model\Order;
use app\internal\model\OrderGoods;
use app\internal\model\OrderZong;
use think\Db;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\exception\DbException;

final class OrderZongService
{
    private function __construct() {}

    private static function instance(): self
    {
        static $instance = null;
        if ($instance === null) {
            $instance = new self();
        }
        return $instance;
    }

    /**
     * 支付订单组
     * @param int $orderZongID
     * @param int $payWay
     * @return void
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     * @throws \app\internal\model\Exceptions\OrderCanceledException
     * @throws \app\internal\model\Exceptions\OrderDeletedException
     * @throws \app\internal\model\Exceptions\OrderInvalidStateException
     * @throws \app\internal\model\Exceptions\OrderPaidException
     * @throws \app\internal\model\Exceptions\OrderTimeoutException
     * @throws \app\internal\model\Exceptions\OrderZongInvalidStateException
     * @throws \app\internal\model\Exceptions\OrderZongPaidException
     * @throws \app\internal\model\Exceptions\OrderZongTimeoutException
     */
    public static function pay(int $orderZongID, int $payWay)
    {
        Db::startTrans();
        try {
            $orderZong = self::instance()->getOrderZong($orderZongID);
            $orderZong->pay($payWay);
            $orderZong->save();

            $orders = self::instance()->getOrdersByZongID($orderZongID);
            foreach ($orders as $order) {
                $order->pay($payWay);
                $order->save();
            }
            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            throw $e;
        }
    }

    /**
     * 取消订单组
     * @param int $orderZongID
     * @return void
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     * @throws \app\internal\model\Exceptions\OrderDeletedException
     * @throws \app\internal\model\Exceptions\OrderInvalidStateException
     * @throws \app\internal\model\Exceptions\OrderZongCanceledException
     * @throws \app\internal\model\Exceptions\OrderZongInvalidStateException
     */
    public static function cancel(int $orderZongID): void
    {
        Db::startTrans();
        try {
            $orderZong = self::instance()->getOrderZong($orderZongID);
            $orderZong->cancel();
            $orderZong->save();

            $orders = self::instance()->getOrdersByZongID($orderZongID);
            foreach ($orders as $order) {
                $order->cancel();
                $order->save();
            }

            $orderGoodsList = self::instance()->getOrderGoodsListByOrderIDs(...array_column($orders, 'id'));
            foreach ($orderGoodsList as $orderGoods) {
                $orderGoods->orderCancel();
                $orderGoods->save();
            }

            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            throw $e;
        }
    }

    /**
     * 删除订单组
     * @param int $orderZongID
     * @return void
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     * @throws \app\internal\model\Exceptions\OrderDeletedException
     * @throws \app\internal\model\Exceptions\OrderInvalidStateException
     */
    public static function delete(int $orderZongID)
    {
        Db::startTrans();
        try {
            $orderZong = self::instance()->getOrderZong($orderZongID);
            if (!$orderZong->isCanceled()) {
                throw new \Exception('order zong not canceled');
            }
            $orders = self::instance()->getOrdersByZongID($orderZongID);
            foreach ($orders as $order) {
                $order->del();
                $order->save();
            }
        } catch (\Exception $e) {
            Db::rollback();
            throw $e;
        }
    }

    /**
     * 根据订单组ID获取订单组
     * @param int $id
     * @return OrderZong
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    private function getOrderZong(int $id): OrderZong
    {
        $orderZong = OrderZong::newModelQuery()
            ->where('id', $id)
            ->lock(true)
            ->find();
        if (!$orderZong) {
            throw new \Exception('order zong not exists');
        }
        return $orderZong;
    }

    /**
     * 根据订单组ID获取订单列表
     * @param int $zongID
     * @return Order[]
     * @throws DataNotFoundException
     * @throws ModelNotFoundException
     * @throws DbException
     */
    private function getOrdersByZongID(int $zongID): array
    {
        return Order::newModelQuery()
            ->where('zong_id', $zongID)
            ->lock(true)
            ->select();
    }

    /**
     * 根据订单ID获取订单商品列表
     *
     * @param int ...$orderIDs
     * @return OrderGoods[]
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    private function getOrderGoodsListByOrderIDs(int ...$orderIDs): array
    {
        return OrderGoods::newModelQuery()
            ->whereIn('order_id', $orderIDs)
            ->lock(true)
            ->select();
    }
}