<?php
declare(strict_types=1);

namespace app\internal\model;

use think\Model;

class PayType extends Model
{
    const IS_OPEN_FALSE = 0;
    const IS_OPEN_TRUE  = 1;

// CREATE TABLE `sp_pay_type` (
// `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
// `pay_name` varchar(50) NOT NULL COMMENT '支付名称',
// `only_name` varchar(50) NOT NULL COMMENT '别名',
// `pay_pic` varchar(150) NOT NULL COMMENT '缩略图',
// `is_open` tinyint(1) unsigned NOT NULL DEFAULT '1' COMMENT '1:开启  0：关闭',
// `is_show` tinyint(1) NOT NULL DEFAULT '1' COMMENT '1:显示 0：隐藏',
// `sort` int(10) unsigned NOT NULL DEFAULT '50' COMMENT '排序',
// `channel` varchar(20) DEFAULT NULL,
// PRIMARY KEY (`id`),
// UNIQUE KEY `pay_name` (`pay_name`)
// ) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COMMENT='支付方式表';
    // 只读字段
    protected $readonly = ['id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'        => 'integer', // ID
        'pay_name'  => 'string',  // 支付名称
        'only_name' => 'string',  // 支付名称
        'pay_pic'   => 'string',  // 支付名称
        'is_open'   => 'integer', // 1:开启  0：关闭
        'is_show'   => 'integer', // 1:显示 0：隐藏
        'sort'      => 'integer', // 排序
        'channel'   => 'string',  // 支付渠道
    ];

    /**
     * 是否开启
     *
     * @return bool
     */
    public function isOpened(): bool
    {
        return $this->getIsOpen() === self::IS_OPEN_TRUE;
    }

    /**
     * 获取 1:开启  0：关闭
     *
     * @return int
     */
    public function getIsOpen(): int
    {
        return (int)$this->getAttr('is_open');
    }

    /**
     * 获取 支付名称
     *
     * @return string
     */
    public function getPayName(): string
    {
        return (string)$this->getAttr('pay_name');
    }
}