<?php
declare(strict_types=1);

namespace app\internal\model;

use think\Model;

/**
 * 城市 基础模型
 * @property-read int $id
 * @property-read string $pro_id 省id
 * @property-read string $city_name 城市名称
 *
 */
class City extends Model
{
// CREATE TABLE `sp_city` (
// `id` int unsigned NOT NULL AUTO_INCREMENT,
// `city_name` varchar(100) NOT NULL COMMENT '城市名称',
// `zm` char(1) NOT NULL DEFAULT '' COMMENT '首字母',
// `fee_price` decimal(15,2) NOT NULL DEFAULT '0.00' COMMENT '体检费用',
// `is_hot` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '热门：1：是 0：否',
// `pro_id` int unsigned NOT NULL COMMENT '省id',
// `base_id` int unsigned NOT NULL DEFAULT '1',
// `sort` int unsigned NOT NULL DEFAULT '0' COMMENT '排序',
// `city_zs` tinyint(1) NOT NULL DEFAULT '0',
// `checked` tinyint NOT NULL DEFAULT '1' COMMENT '开通 1：开通  0：未开通',
// `code` int unsigned NOT NULL DEFAULT '0' COMMENT '编号',
// PRIMARY KEY (`id`),
// UNIQUE KEY `city_name` (`city_name`,`pro_id`) USING BTREE,
// KEY `checked` (`checked`)
// ) ENGINE=InnoDB AUTO_INCREMENT=21534 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='城市表';

    // 只读字段
    protected $readonly = ['id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'        => 'integer',
        'pro_id'    => 'integer',
        'city_name' => 'string',
    ];
}
