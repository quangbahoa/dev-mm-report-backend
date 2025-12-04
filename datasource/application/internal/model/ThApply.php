<?php
declare(strict_types=1);

namespace app\internal\model;

use think\Model;

/**
 * 退换申请 基础模型
 * @property-read int $id
 * @property-read int $apply_status 退换申请状态 0：待处理  1：待退款 2：待寄回 3：商家拒绝  4：已完成  5：用户撤销 6：待平台处理
 * @property-read int $apply_time 退换申请时间
 */
class ThApply extends Model
{
    // 退换申请状态常量
    public const APPLY_STATUS_PENDING                 = 0; // 待处理
    public const APPLY_STATUS_PENDING_REFUND          = 1; // 待退款
    public const APPLY_STATUS_PENDING_RETURN          = 2; // 待寄回
    public const APPLY_STATUS_REJECTED_BY_SHOP        = 3; // 商家拒绝
    public const APPLY_STATUS_COMPLETED               = 4; // 已完成
    public const APPLY_STATUS_CANCELLED_BY_USER       = 5; // 用户撤销
    public const APPLY_STATUS_PENDING_PLATFORM_ACTION = 6; // 待平台处理


// `id` int unsigned NOT NULL AUTO_INCREMENT,
// `th_number` varchar(100) NOT NULL DEFAULT '' COMMENT '退换订单号',
// `order_id` int unsigned NOT NULL DEFAULT '0' COMMENT '订单id',
// `user_id` int unsigned NOT NULL DEFAULT '0' COMMENT '用户id',
// `shop_id` int unsigned NOT NULL DEFAULT '0' COMMENT '商铺id',
// `orgoods_id` int unsigned NOT NULL DEFAULT '0' COMMENT '订单商品id',
// `sh_type` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '收货：0:未收货 1:已收货',
// `th_reason` varchar(255) NOT NULL DEFAULT '' COMMENT '退换原因',
// `th_content` varchar(255) NOT NULL DEFAULT '' COMMENT '退换说明',
// `tui_num` int unsigned NOT NULL DEFAULT '0' COMMENT '退换数量',
// `refund_price` decimal(15,2) NOT NULL COMMENT '退款金额',
// `contacts` varchar(50) NOT NULL DEFAULT '' COMMENT '收货人姓名',
// `telephone` varchar(50) NOT NULL DEFAULT '' COMMENT '联系电话',
// `province` varchar(255) NOT NULL DEFAULT '' COMMENT '省份',
// `city` varchar(255) NOT NULL DEFAULT '' COMMENT '城市',
// `area` varchar(255) NOT NULL DEFAULT '' COMMENT '区县',
// `country` varchar(255) NOT NULL DEFAULT '' COMMENT '国家',
// `address` varchar(1000) NOT NULL DEFAULT '' COMMENT '详细地址',
// `status` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '1：仅退款  2：退货退款 ',
// `apply_status` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '0：待处理  1：待退款 2：待寄回 3：商家拒绝  4：已完成  5：用户撤销 6：待平台处理',
// `apply_time` int unsigned NOT NULL DEFAULT '0' COMMENT '申请时间',
// `agree_time` int unsigned NOT NULL DEFAULT '0' COMMENT '同意时间',
// `refuse_time` int unsigned NOT NULL DEFAULT '0' COMMENT '商家拒绝时间',
// `refuse_reason` varchar(1000) NOT NULL DEFAULT '' COMMENT '商家拒绝原因',
// `dcfh_status` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '用户寄回发货状态 0：未发货  1：已发货',
// `dcfh_time` int unsigned NOT NULL DEFAULT '0' COMMENT '用户寄回发货时间',
// `sh_status` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '商家收货状态 0：未收货  1：已收货',
// `sh_time` int unsigned NOT NULL DEFAULT '0' COMMENT '商家收货时间',
// `fh_status` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '商家发货状态 0：未发货  1：已发货',
// `fh_time` int unsigned NOT NULL DEFAULT '0' COMMENT '商家发货时间',
// `shou_status` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '用户收货状态 0：未收货  1：已收货',
// `shou_time` int unsigned NOT NULL DEFAULT '0' COMMENT '用户收货时间',
// `che_time` int unsigned NOT NULL DEFAULT '0' COMMENT '用户撤销时间',
// `com_time` int unsigned NOT NULL DEFAULT '0' COMMENT '完成时间',
// `check_timeout` int unsigned NOT NULL DEFAULT '0' COMMENT '商家审核过期时间',
// `shoptui_timeout` int unsigned NOT NULL DEFAULT '0' COMMENT '商家退款过期时间',
// `yhfh_timeout` int unsigned NOT NULL DEFAULT '0' COMMENT '用户发货过期时间',
// `yhshou_timeout` int unsigned NOT NULL DEFAULT '0' COMMENT '用户确认收货过期时间',
// `dakuan_status` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '0:未向用户钱包打款1：已向用户钱包打款',
// `dakuan_time` int unsigned NOT NULL DEFAULT '0' COMMENT '打款时间',
// `supplier_id` int unsigned NOT NULL DEFAULT '0' COMMENT '供货商id',
// `refuse_image` varchar(255) DEFAULT '' COMMENT '商家拒绝图片',
// `is_to_admin` tinyint DEFAULT '2' COMMENT '是否需要提交给平台',

    // 只读字段
    protected $readonly = ['id', 'th_number', 'user_id', 'order_id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'           => 'integer',
        'apply_status' => 'integer',
    ];

    public function isDone(): bool {
        return in_array($this->getAttr('apply_status'), [
            self::APPLY_STATUS_REJECTED_BY_SHOP,
            self::APPLY_STATUS_COMPLETED,
            self::APPLY_STATUS_CANCELLED_BY_USER,
        ]);
    }
}