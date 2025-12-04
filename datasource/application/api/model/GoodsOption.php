<?php
/**
 * @Description: 商品规格详情
 * @Author : 梧桐 <2487937004@qq.com>
 * @Copyright : 武汉一一零七科技有限公司 All rights reserved.
 */

namespace app\api\model;

use think\Model;

class GoodsOption extends Model
{
    public function getGoodsOption($goodsId, $goodsSpecItemIdStr, $andWhere = [])
    {
        return $this->getGoodsOptionByGoodsIdAndSpecs(
            (int)$goodsId,
            array_unique(array_map('intval', explode('_', $goodsSpecItemIdStr)))
        );

//        return $this->where(['goods_id' => $goodsId, 'specs' => $goodsSpecItemIdStr])->find();
    }

    /**
     * @param int $goodsId
     * @param int[] $specs
     * @return bool|\PDOStatement|string|\think\Collection
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function getGoodsOptionByGoodsIdAndSpecs(int $goodsId, array $specs, $andWhere = []): ?self
    {
        $query = $this->where('goods_id', $goodsId);
        if ($andWhere > 0) {
            $query->where($andWhere);
        }
        $goodsOptions = $query->select();

        foreach ($goodsOptions as $goodsOption) {
            $goodsOptionSpecs = array_map('intval', explode('_', $goodsOption['specs']));
            if (count($goodsOptionSpecs) !== count($specs)) {
                continue;
            }
            // 比较数组是否一致
            sort($goodsOptionSpecs);
            sort($specs);
            if ($goodsOptionSpecs === $specs) {
                return $goodsOption;
            }
        }

        return null;
    }
}