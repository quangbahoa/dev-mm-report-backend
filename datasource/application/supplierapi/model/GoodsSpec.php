<?php

namespace app\supplierapi\model;
use think\Model;

class GoodsSpec extends Model{

    //通过商品id和商品规格项获取规格项id
    public function getSpecItemId($title,$goodsId){
        $goodsSpec = db('goods_spec')->where(['goods_id'=>$goodsId])->select();
        $ids = [];
        foreach ($goodsSpec as $k=>$v){
            $ids[] = unserialize($v['content']);
        }
        $itemIds = [];
        foreach ($ids as $k => $v){
            foreach ($v as $k1 => $v1){
                $itemIds[] = $v1;
            }
        }

        $specItems = db('goods_spec_item')->whereIn('id',$itemIds)->select();
        foreach ($specItems as $k=>$v){
            if($v['title'] == $title){
                return $v['id'];
            }
        }
    }
    
}
