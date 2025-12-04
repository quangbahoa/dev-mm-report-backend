<?php
declare(strict_types=1);

namespace app\internal\model;

use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\exception\DbException;
use think\Model;

/**
 * 订单超时信息配置 基础模型
 */
class OrderTimeout extends Model
{
    const RECORD_ID = 1;

    const DEFAULT_NORMAL_PAY_TIMEOUT_HOURS = 24;
    const DEFAULT_SHOP_SEND_TIMEOUT_HOURS  = 72;
    const DEFAULT_AFTER_SALE_TIMEOUT_HOURS = 24;
    const DEFAULT_ORDER_FINISH_TIME_DAY = 5;


    // 只读字段
    protected $readonly = ['id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'                    => 'integer', // ID
        'normal_out_order'      => 'float',   // 普通订单待支付关闭时间(小时)
        'shop_send_timeout'     => 'integer', // 商家最晚发货时间(小时)
        'order_confirm'         => 'integer', // 订单自动确认收货时间(天)
        'after_sale'            => 'integer', // 售后订单商家处理时间(小时)
        'order_finish_time'     => 'integer', // 订单完成结算时间(天)
        'purchase_send_timeout' => 'integer', // 采购订单平台最晚发货时间(小时)
        'send_back_time'        => 'integer', // 退货售后订单用户最晚寄回时间(天)
        'send_timeout'          => 'float',   // 订单发货超时商家罚款比例
        'send_timeout_max'      => 'float',   // 订单发货超时商家罚款最大值
        'send_timeout_min'      => 'float',   // 订单发货超时商家罚款最小值
        'shoptui_timeout'       => 'integer', // 商家退款过期时间
    ];

    /**
     * 获取单例
     *
     * @return static
     * @throws DataNotFoundException
     * @throws ModelNotFoundException
     * @throws DbException
     */
    protected static function instance(): self
    {
        static $instance = null;
        if ($instance === null) {
            $instance = static::find(self::RECORD_ID);
        }

        return $instance;
    }

    /**
     * 获取普通订单超时时间 (秒)
     *
     * @return int
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function normalPayTimeoutSeconds(): int
    {
        $hours = self::instance()
            ? self::instance()->getAttr('normal_out_order')
            : self::DEFAULT_NORMAL_PAY_TIMEOUT_HOURS;

        return (int)($hours * 60 * 60);
    }

    /**
     * 获取商家最晚发货时间 (秒)
     *
     * @return int
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function shopSendTimeoutSeconds(): int
    {
        $hours = self::instance()
            ? self::instance()->getAttr('shop_send_timeout')
            : self::DEFAULT_SHOP_SEND_TIMEOUT_HOURS;

        return (int)($hours * 60 * 60);
    }

    /**
     * 获取售后订单商家处理时间 (秒)
     * @return int
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function afterSaleSeconds(): int
    {
        $hours = self::instance()
            ? self::instance()->getAttr('after_sale')
            : self::DEFAULT_AFTER_SALE_TIMEOUT_HOURS;

        return (int)($hours * 60 * 60);
    }

    /**
     * @throws DataNotFoundException
     * @throws ModelNotFoundException
     * @throws DbException
     */
    public static function orderFinishSeconds(): int
    {
        $hours = self::instance()
            ? self::instance()->getAttr('order_finish_time')
            : self::DEFAULT_ORDER_FINISH_TIME_DAY;

        return (int)($hours * 60 * 60 * 24);
    }
}