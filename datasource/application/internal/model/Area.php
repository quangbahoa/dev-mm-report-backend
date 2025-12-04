<?php
declare(strict_types=1);

namespace app\internal\model;

use think\Model;

/**
 * 区或县 基础模型
 * @property-read int $id
 * @property-read int $city_id 城市id
 * @property-read string $area_name 区或县名称
 */
class Area extends Model
{
// CREATE TABLE `sp_area` (
// `id` int unsigned NOT NULL AUTO_INCREMENT,
// `area_name` varchar(100) NOT NULL COMMENT '区或县名称',
// `zm` char(1) NOT NULL DEFAULT '' COMMENT '首字母',
// `city_id` int unsigned NOT NULL DEFAULT '0' COMMENT '城市id',
// `pro_id` int DEFAULT NULL,
// `sort` int unsigned NOT NULL DEFAULT '0' COMMENT '排序',
// `checked` tinyint(1) NOT NULL DEFAULT '1' COMMENT '开通 1：开通  0：未开通',
// `code` int unsigned DEFAULT NULL COMMENT '编号',
// PRIMARY KEY (`id`),
// UNIQUE KEY `area_name` (`area_name`,`city_id`,`pro_id`) USING BTREE,
// KEY `checked` (`checked`)
// ) ENGINE=InnoDB AUTO_INCREMENT=136189 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='区或县表';

    // 只读字段
    protected $readonly = ['id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'        => 'integer',
        'city_id'   => 'integer',
        'area_name' => 'string',
    ];

}
