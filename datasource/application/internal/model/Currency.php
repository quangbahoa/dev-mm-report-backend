<?php
declare(strict_types=1);

namespace app\internal\model;

use think\Model;

class Currency extends Model
{
// CREATE TABLE `sp_currency` (
// `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
// `currency_name` varchar(255) NOT NULL COMMENT '货币名称',
// `currency_symbol` char(10) NOT NULL COMMENT '符号',
// `currency_code` char(10) NOT NULL COMMENT '代码',
// `currency_exchange` varchar(100) NOT NULL COMMENT '汇率',
// `cid` int(11) unsigned NOT NULL DEFAULT '0' COMMENT '国家ID',
// `create_time` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
// PRIMARY KEY (`id`)
// ) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8;

    // 只读字段
    protected $readonly = ['id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'                => 'integer', // ID
        'cid'               => 'integer', // 国家ID
        'currency_name'     => 'string',  // 货币名称
        'currency_symbol'   => 'string',  // 符号
        'currency_code'     => 'string',  // 代码
        'currency_exchange' => 'string',  // 汇率
        // 'create_time'       => 'timestamp' // 创建时间
    ];

    /**
     * 获取货币名称
     *
     * @return string
     */
    public function getName(): string
    {
        return (string)$this->getAttr('currency_name');
    }

    /**
     * 获取货币符号
     *
     * @return string
     */
    public function getSymbol(): string
    {
        return (string)$this->getAttr('currency_symbol');
    }

    /**
     * 获取货币代码
     *
     * @return string
     */
    public function getCode(): string
    {
        return (string)$this->getAttr('currency_code');
    }

    /**
     * 获取货币汇率
     *
     * @return string
     */
    public function getExchange(): string
    {
        return (string)$this->getAttr('currency_exchange');
    }
}