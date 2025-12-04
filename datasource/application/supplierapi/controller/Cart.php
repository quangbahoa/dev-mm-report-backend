<?php

namespace app\supplierapi\controller;

use app\api\model\Goods as GoodsModel;
use app\api\model\GoodsSpec as GoodsSpecModel;
use think\Db;

class Cart extends Common{

    //购物车列表
    public function lst(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $uid = $tokenRes['supplier_id'];
        }

        $size = input('param.size', 10);
        $page = input('param.page', 1);
        if (!is_numeric($size)) {
            datamsg(400, '长度类型错误');
        }
        $goodsModel = new GoodsModel();
        $list = Db::name('user_cart')->alias('a')
            ->join('goods b', 'a.goods_id=b.id')
            ->field('a.id,a.goods_id,a.num,a.goods_attr,b.goods_name,b.thumb_url,b.shop_price,least_quantity')
            ->where('uid', $uid)
            ->paginate(['page' => $page, 'list_rows' => $size])
            ->each(function ($v) use ($goodsModel) {
                $v['goods_attr_id']=$v['goods_attr'];
                if (!empty($v['goods_attr'])) {
                    $option = Db::name('goods_option')->where('specs', $v['goods_attr'])->find();
                    $v['goods_attr'] = $option['title'];
                    $v['shop_price'] = $option['shop_price'];
                }
                $v['stock'] = $goodsModel->getGoodsOptionStock($v['goods_id'], $v['goods_attr_id'], $v['shop_id']);
                return $v;
            });
        datamsg(200, '成功', $list);
    }

    //加入购物车
    public function add(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $uid = $tokenRes['supplier_id'];
        }

        if (!input('post.goods_id') || !input('post.num')){
            datamsg(400, '缺少参数');
        }
        $goodsId = input('post.goods_id');
        $num = input('post.num');

        $goods = Db::name('goods')->where(['id'=>$goodsId,'is_recycle'=>0])->find();
        if(!$goods){
            datamsg(400,'商品已下架或不存在');
        }
        if ($num < $goods['least_quantity']){
            datamsg(400, '购买数量不足');
        }

        //多规格检查
        $goodsSpecItemIdArr = explode('_', input('post.goods_attr'));
        if($goods['hasoption']){
            $goodsSpecModel = new GoodsSpecModel();
            $checkSpec = $goodsSpecModel->checkGoodsSpec($goodsId,$goodsSpecItemIdArr);
            if($checkSpec['status'] == 400){
                datamsg(400,$checkSpec['mess']);
            }
        }

        $goodsModel = new GoodsModel();
        $goodsSpecItemIdStr = implode('_',$goodsSpecItemIdArr);
        $goods_number = $goodsModel->getGoodsOptionStock($goodsId,$goodsSpecItemIdStr);
        if($goods_number < 0){
            datamsg(400,'商品库存不足');
        }
        if($num < 0 || $num > $goods_number){
            datamsg(400,'商品库存不足');
        }

        $cart = Db::name('user_cart')->where(['uid'=>$uid,'goods_id'=>$goodsId,'goods_attr'=>$goodsSpecItemIdStr])->find();
        if(empty($cart)){
            $re = Db::name('user_cart')->insert([
                'uid'=>$uid,
                'goods_id'=>$goodsId,
                'goods_attr'=>$goodsSpecItemIdStr,
                'num'=>$num,
                'add_time'=>time(),
            ]);
        }else{
            if($cart['num'] + $num > $goods_number){
                datamsg(400,'商品库存不足');
            }
            $re = Db::name('user_cart')->where('id',$cart['id'])->update(['num'=>$cart['num'] + $num]);
        }

        if($re){
            datamsg(200,'加入购物车成功');
        }else{
            datamsg(400,'操作失败，请重试');
        }
    }

    //修改购物车商品数量
    public function edit(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $uid = $tokenRes['supplier_id'];
        }

        if (!input('post.id') || !input('post.num')){
            datamsg(400, '缺少参数');
        }
        $id = input('post.id');
        $num = input('post.num');

        $cart = Db::name('user_cart')->alias('a')
            ->join('goods b','a.goods_id=b.id')
            ->field('a.*,b.least_quantity')
            ->where(['a.id'=>$id,'a.uid'=>$uid])
            ->find();
        if (empty($cart)){
            datamsg(400, '信息错误');
        }

        if ($num < $cart['least_quantity']){
            datamsg(400, '购买数量不足');
        }

        $goodsSpecItemIdArr = explode('_', $cart['goods_attr']);
        $goodsModel = new GoodsModel();
        $goodsSpecItemIdStr = implode('_',$goodsSpecItemIdArr);
        $goods_number = $goodsModel->getGoodsOptionStock($cart['goods_id'],$goodsSpecItemIdStr);
        if($goods_number < 0){
            datamsg(400,'商品库存不足');
        }
        if($num < 0 || $num > $goods_number){
            datamsg(400,'商品库存不足');
        }

        Db::name('user_cart')->where(['id'=>$id,'uid'=>$uid])->update(['num'=>$num]);
        datamsg(200,'成功');
    }

    //删除购物车
    public function delete(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $uid = $tokenRes['supplier_id'];
        }

        if (!input('post.id')){
            datamsg(400, '缺少参数');
        }
        $id = input('post.id');

        $where['id'] = ['in',$id];
        $where['uid'] = ['=',$uid];
        $re = Db::name('user_cart')->where($where)->delete();
        if ($re){
            datamsg(200,'成功');
        }else{
            datamsg(400,'失败');
        }
    }
}