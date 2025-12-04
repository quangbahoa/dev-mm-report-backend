<?php
declare(strict_types=1);

namespace app\internal\model;

use think\Model;

/**
 * 省份 基础模型
 * @property-read int $id
 * @property-read int $cid 国家ID
 * @property-read string $pro_name 省份名称
 */
class Province extends Model
{
    // CREATE TABLE `sp_province` (
// `id` int unsigned NOT NULL AUTO_INCREMENT,
// `pro_name` varchar(100) NOT NULL COMMENT '省名称',
// `zm` char(1) NOT NULL DEFAULT '' COMMENT '首字母',
// `sort` int unsigned NOT NULL DEFAULT '0' COMMENT '排序',
// `pro_zs` tinyint(1) NOT NULL DEFAULT '0',
// `checked` tinyint(1) NOT NULL DEFAULT '1' COMMENT '开通 1：开通  0：未开通',
// `cid` int unsigned NOT NULL DEFAULT '0' COMMENT '国家ID',
// `code` int unsigned NOT NULL DEFAULT '0' COMMENT '编号',
// PRIMARY KEY (`id`),
// UNIQUE KEY `pro_name` (`pro_name`) USING BTREE,
// KEY `checked` (`checked`)
// ) ENGINE=InnoDB AUTO_INCREMENT=325 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='省份表';

    // 只读字段
    protected $readonly = ['id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'      => 'integer', // ID
        'cid'     => 'integer', // 国家ID
        'pro_name' => 'string', // 省份名称
    ];
}