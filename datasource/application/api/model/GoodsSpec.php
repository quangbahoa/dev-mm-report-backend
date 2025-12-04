<?php
/**
 * @Description: 商品规格
 * @Author : 梧桐 <2487937004@qq.com>
 * @Copyright : 武汉一一零七科技有限公司 All rights reserved.
 */

namespace app\api\model;

use think\Db;
use think\Model;

class GoodsSpec extends Model
{
    /**
     * @description 检测商品规格是否正确
     * @param Array $goodsSpecItemIdArr 商品规格项id数组
     */
    public function checkGoodsSpec($goodsId, $goodsSpecItemIdArr)
    {
        if (!is_numeric($goodsId)) {
            return ['status' => 400, 'mess' => '商品参数错误'];
        }

        if (!is_array($goodsSpecItemIdArr)) {
            return ['status' => 400, 'mess' => '商品参数错误'];
        }

        foreach ($goodsSpecItemIdArr as $k => $v) {
            if (!is_numeric($v)) {
                return ['status' => 400, 'mess' => '商品属性参数错误'];
            }
        }
        unset($k, $v);

        $goodsId            = (int)$goodsId;
        $goodsSpecItemIdArr = array_unique(array_map('intval', $goodsSpecItemIdArr));

        // 判断使用启用了规格
        if ((int)(new Goods())->where('id', $goodsId)->value('hasoption') === 0) {
            return array('status' => 400, 'mess' => '该商品为单规格商品！');
        }

        // 获取商品规格项
        if ((new GoodsOption())->getGoodsOptionByGoodsIdAndSpecs($goodsId, $goodsSpecItemIdArr) === null) {
            return ['status' => 400, 'mess' => '请选择商品规格'];
        }

        foreach ($goodsSpecItemIdArr as $v) {
            $goodsSpecItem = Db::name('goods_spec_item')->where('id', $v)->find();
            if ($goodsSpecItem === null) {
                return ['status' => 400, 'mess' => '商品属性参数错误'];
            }

            $goodsSpec = Db::name('goods_spec')->where('id', (int)$goodsSpecItem['spec_id'])->find();
            if (!$goodsSpec) {
                return ['status' => 400, 'mess' => '商品属性参数错误'];
            }
            unset($goodsSpec);
            unset($goodsSpecItem);
        }
    }
}