<?php

namespace app\supplierapi\controller;

use app\api\model\Goods as GoodsModel;
use app\api\model\GoodsSpec;
use app\api\model\GoodsSpecItem as GoodsSpecItemModel;
use think\Db;

class Order extends Common{

    //立即购买确认
    public function purbuy(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $uid = $tokenRes['supplier_id'];
        }

        if (!input('post.goods_id') || !input('post.num')) {
            datamsg(400, '缺少参数');
        }

        $goodsId = input('post.goods_id');
        $num = input('post.num');

        $goods = Db::name('goods')->where(['id'=>$goodsId,'is_recycle'=>0,'shop_id'=>0])->find();
        if (!$goods) {
            datamsg(400, '商品已下架或不存在');
        }
        if ($num < $goods['least_quantity']){
            datamsg(400, '购买数量不足');
        }

        //多规格判断，goods_attr,规格组合id
        $goods_attr = input('post.goods_attr');
        $goodsSpecItemIdArr = explode('_', $goods_attr);
        if ($goods['hasoption']) {
            $goodsSpecModel = new GoodsSpec();
            $checkSpec = $goodsSpecModel->checkGoodsSpec($goodsId, $goodsSpecItemIdArr);
            if ($checkSpec['status'] == 400) {
                datamsg(400, $checkSpec['mess']);
            }
        }

        //库存判断
        $goodsModel = new GoodsModel();
        $stock = $goodsModel->getGoodsOptionStock($goodsId, $goods_attr);
        if ($num <= 0 || $num > $stock) {
            $msg = lang('库存不足');
            datamsg(400, $msg);
        }

        //添加立即购买表
        $pur_id = Db::name('user_purch')->where('uid',$uid)->value('id');

        if (!empty($pur_id)) {
            Db::name('user_purch')->where('id',$pur_id)->update([
                'goods_id' => $goodsId,
                'goods_attr' => empty($goods_attr) ? '' : $goods_attr,
                'num' => $num,
            ]);
        } else {
            $pur_id = Db::name('user_purch')->insertGetId(array(
                'goods_id' => $goodsId,
                'goods_attr' => empty($goods_attr) ? '' : $goods_attr,
                'num' => $num,
                'uid' => $uid,
            ));
        }
        datamsg(200, '成功', ['pur_id'=>$pur_id]);
    }

    //立即购买详情页
    public function pursure(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $uid = $tokenRes['supplier_id'];
        }

        if (!input('post.pur_id')) {
            datamsg(400,'缺少参数');
        }

        $pur_id = input('post.pur_id');

        $goods = Db::name('user_purch')->alias('a')
            ->join('goods b','a.goods_id=b.id')
            ->field('a.id as pur_id,a.goods_id,a.goods_attr,a.num,b.goods_name,b.thumb_url,b.shop_price,b.cate_id,b.tax_price,b.weight')
            ->where(['a.id'=>$pur_id,'uid'=>$uid])
            ->find();
        if (empty($goods)){
            datamsg(400,'信息错误');
        }
        //是否多规格
        $goods['specs_title'] = '';
        if (!empty($goods['goods_attr'])){
            $option = Db::name('goods_option')->where('specs',$goods['goods_attr'])->find();
            $goods['shop_price'] = $option['shop_price'];
            $goods['specs_title'] = $option['title'];
        }

        //总运费计算
        $goods['transport_price'] = 0;
        $addressId = input('post.address_id');
        $addressWhere['is_default'] = 1;
        if (!empty($addressId)) {
            $addressWhere['id'] = $addressId;
        }
        $address = Db::name('user_address')
            ->field('id,contacts,phone,country,province,city,area,address,cty_id,pro_id')
            ->where('uid',$uid)
            ->where($addressWhere)
            ->find();
        if (!isset($option)) {
            $option = false;
        }

        if (!empty($address)) {
            $goodsModel = new GoodsModel();
            $transport_price = computeShippingFee($address['cty_id'], $address['pro_id'], $goods['cate_id'], $goods['weight'], $goods['num']);
        }
        //总税费
        $tax_price = $goods['tax_price'] * $goods['num'];

        datamsg(200, '成功', ['goods'=>$goods,'transport_price'=>$transport_price,'tax_price'=>$tax_price]);
    }

    //立即购买创建订单
    public function puraddorder(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $uid = $tokenRes['supplier_id'];
        }

        if (!input('post.pur_id') || !input('post.address_id')) {
            datamsg(400, '缺少参数', array('status' => 400));
        }

        $address = Db::name('user_address')->where(['id'=>input('post.address_id'),'uid'=>$uid])->find();
        if (!$address) {
            datamsg(400, '地址信息错误', array('status' => 400));
        }

        $pur_id = input('post.pur_id');
        $purchs = Db::name('user_purch')->alias('a')
            ->join('goods b', 'a.goods_id=b.id')
            ->field('a.*,b.goods_name,b.thumb_url,b.cate_id,b.tax_price,b.shop_price,b.weight')
            ->where(['a.id'=>$pur_id,'a.uid'=>$uid])
            ->find();
        if (!$purchs) {
            datamsg(400, '找不到相关商品信息', array('status' => 400));
        }

        $goodsModel = new GoodsModel();
        $stock = $goodsModel->getGoodsOptionStock($purchs['goods_id'], $purchs['goods_attr']);
        if ($purchs['num'] > 0 && $purchs['num'] <= $stock) {
            if ($purchs['goods_attr']) {
                $goodsSpecItemModel = new GoodsSpecItemModel();
                $goodsSpecItemIdArr = explode('_', $purchs['goods_attr']);
                $specItemInfo = $goodsSpecItemModel->getGoodsSpecAndSpecItemInfo($goodsSpecItemIdArr);
                unset($goodsSpecItemIdArr);
                $goods_attr_str = '';
                foreach ($specItemInfo as $key => $val) {
                    $str = $key == count($specItemInfo) - 1 ? '' : ';';
                    $goods_attr_str .= $val->goodsSpec->title . ':' . $val->title . $str;
                }
                //多规格价格
                $purchs['shop_price'] = Db::name('goods_option')->where('specs', $purchs['goods_attr'])->value('shop_price');
                $option = Db::name('goods_option')->where('specs',$purchs['goods_attr'])->find();
            } else {
                $goods_attr_str = '';
                $option = false;
            }
        } else {
            datamsg(400, $purchs['goods_name'] . lang('库存不足'));
        }

        //总运费
        $transport_price = computeShippingFee($address['cty_id'], $address['pro_id'], $purchs['cate_id'], $purchs['weight'], $purchs['num']);

        // $transport_price = floatval($goodsModel->getDeliveryFeeOption(
        //     0, $address['cty_id'], $address['pro_id'], $purchs['cate_id'], $purchs['goods_id'], $purchs['goods_attr'], $option, $purchs['num']
        // ));
        $goods_price = $purchs['shop_price'] * $purchs['num'];//商品总金额
        $tax_price = $purchs['tax_price'] * $purchs['num'];//总税费

        //订单超时配置
        $out_order = Db::name('order_timeout')->where('id', 1)->value('normal_out_order');
        if (empty($out_order)) {
            $out_order = 24;
        }

        // 启动事务
        Db::startTrans();
        try {
            $order_number = 'D' . date('YmdHis') . substr(implode(NULL, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8);

            //创建订单
            $order_id = Db::name('user_order')->insertGetId([
                'uid' => $uid,
                'order_number' => $order_number,
                'contacts' => $address['contacts'],
                'telephone' => $address['phone'],
                'country' => $address['country'],
                'province' => $address['province'],
                'city' => $address['city'],
                'area' => $address['area'],
                'address' => $address['address'],
                'goods_price' => $goods_price,
                'freight' => $transport_price,
                'tax_price' => $tax_price,
                'total_price' => $goods_price + $tax_price + $transport_price,
                'addtime' => time(),
                'time_out' => time() + ($out_order * 3600),
            ]);

            //创建商品订单
            Db::name('user_order_goods')->insert([
                'goods_id' => $purchs['goods_id'],
                'order_id' => $order_id,
                'goods_name' => $purchs['goods_name'],
                'thumb_url' => $purchs['thumb_url'],
                'goods_attr_id' => $purchs['goods_attr'] ? $purchs['goods_attr'] : '',
                'goods_attr_str' => $goods_attr_str,
                'price' => $purchs['shop_price'],
                'goods_num' => $purchs['num'],
                'freight' => $transport_price,
                'tax_price' => $tax_price,
                'total_price' => $goods_price + $tax_price + $transport_price,
            ]);

            //减少库存
            if (empty($purchs['goods_attr'])) {
                Db::name('goods')->where('id', $purchs['goods_id'])->setDec('total', $purchs['num']);
            } else {
                Db::name('goods_option')->where('specs', $purchs['goods_attr'])->setDec('stock', $purchs['num']);
            }
            //删除立即购买
            Db::name('user_purch')->where('id', $pur_id)->delete();

            // 提交事务
            Db::commit();
            datamsg(200, '创建订单成功', ['order_number'=>$order_number,'total_price'=>$goods_price + $tax_price + $transport_price]);
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '创建订单失败' . $e->getMessage());
        }
    }

    //购物车购买确认
    public function cartbuy(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $uid = $tokenRes['supplier_id'];
        }

        if (!input('post.cart_ids')) {
            datamsg(400, '缺少参数');
        }

        $cartIdRes = explode(',', input('post.cart_ids'));
        $cartIdRes = array_unique($cartIdRes);
        if (!isset($cartIdRes) && !is_array($cartIdRes)) {
            datamsg(400, '购物车信息参数错误');
        }

        foreach ($cartIdRes as $v) {
            $carts = Db::name('user_cart')->where(['id'=>$v,'uid'=>$uid])->find();
            if (empty($carts)) {
                datamsg(400, '购物车信息参数错误');
            }
            $goodsModel = new GoodsModel();
            $stock = $goodsModel->getGoodsOptionStock($carts['goods_id'], $carts['goods_attr']);
            if ($carts['num'] <= 0 || $carts['num'] > $stock) {
                datamsg(400, $carts['goods_name'] . '库存不足');
            }
            unset($stock);
        }

        $cartInfos = implode(',',$cartIdRes);
        datamsg(200, '操作成功', ['cart_ids'=>$cartInfos]);
    }

    //购物车购买详情页
    public function cartsure(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $uid = $tokenRes['supplier_id'];
        }

        if (!input('post.cart_ids')) {
            datamsg(400, '缺少参数');
        }

        $cartIdRes = explode(',', input('post.cart_ids'));
        $cartIdRes = array_unique($cartIdRes);
        if (!isset($cartIdRes) && !is_array($cartIdRes)) {
            datamsg(400, '购物车信息参数错误');
        }

        //地址信息
        $addressId = input('post.address_id');
        $addressWhere['is_default'] = 1;
        if (!empty($addressId)) {
            $addressWhere['id'] = $addressId;
        }
        $address = Db::name('user_address')
            ->field('id,contacts,phone,country,province,city,area,address,cty_id,pro_id')
            ->where('uid',$uid)
            ->where($addressWhere)
            ->find();

        //总运费，是税费
        $transport_price = $tax_price = 0;
        $goodsModel = new GoodsModel();
        foreach ($cartIdRes as $v){
            $goods = Db::name('user_cart')->alias('a')
                ->join('goods b','a.goods_id=b.id')
                ->field('a.id as car_id,a.goods_id,a.goods_attr,a.num,b.goods_name,b.thumb_url,b.shop_price,b.cate_id,b.tax_price,b.weight')
                ->where(['a.id'=>$v,'uid'=>$uid])
                ->find();
            if (empty($goods)){
                datamsg(400,'信息错误');
            }

            //是否多规格
            $goods['specs_title'] = '';
            if (!empty($goods['goods_attr'])){
                $option = Db::name('goods_option')->where('specs',$goods['goods_attr'])->find();
                $goods['shop_price'] = $option['shop_price'];
                $goods['specs_title'] = $option['title'];
            }else{
                $option=false;
            }

            if (!empty($address)) {
                $transport_price += computeShippingFee($address['cty_id'], $address['pro_id'], $goods['cate_id'], $goods['weight'], $goods['num']);
                // $transport_price += floatval($goodsModel->getDeliveryFeeOption(
                //     0, $address['cty_id'], $address['pro_id'], $goods['cate_id'], $goods['goods_id'], $goods['goods_attr'], $option, $goods['num']
                // ));
            }

            //总税费
            $tax_price += $goods['tax_price'] * $goods['num'];
            $data[] = $goods;
        }

        datamsg(200, '成功', ['goods'=>$data,'transport_price'=>$transport_price,'tax_price'=>$tax_price]);
    }

    //购物车购买创建订单
    public function addorder(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $uid = $tokenRes['supplier_id'];
        }

        if (!input('post.cart_ids') || !input('post.address_id')) {
            datamsg(400, '缺少参数');
        }

        $cartIdRes = explode(',', input('post.cart_ids'));
        $cartIdRes = array_unique($cartIdRes);
        if (!isset($cartIdRes) && !is_array($cartIdRes)) {
            datamsg(400, '购物车信息参数错误');
        }

        $address = Db::name('user_address')->where(['id'=>input('post.address_id'),'uid'=>$uid])->find();
        if (!$address) {
            datamsg(400, '地址信息错误');
        }

        //总商品金额,总税费,总运费
        $goods_price = $tax_price = $transport_price = 0;

        //购物车信息
        foreach ($cartIdRes as $k=>$v){
            $info = Db::name('user_cart')->alias('a')
                ->join('goods b','a.goods_id=b.id')
                ->field('a.*,b.goods_name,b.thumb_url,b.cate_id,b.tax_price,b.shop_price,b.weight')
                ->where(['a.id'=>$v,'a.uid'=>$uid])
                ->find();
            if (empty($info)) {
                datamsg(400, '找不到相关商品信息');
            }

            $goodsModel = new GoodsModel();
            $stock = $goodsModel->getGoodsOptionStock($info['goods_id'], $info['goods_attr']);
            if ($info['num'] > 0 && $info['num'] <= $stock) {
                if ($info['goods_attr']) {
                    $goodsSpecItemModel = new GoodsSpecItemModel();
                    $goodsSpecItemIdArr = explode('_', $info['goods_attr']);
                    $specItemInfo = $goodsSpecItemModel->getGoodsSpecAndSpecItemInfo($goodsSpecItemIdArr);
                    unset($goodsSpecItemIdArr);
                    $goods_attr_str = '';
                    foreach ($specItemInfo as $key => $val) {
                        $str = $key == count($specItemInfo) - 1 ? '' : ';';
                        $goods_attr_str .= $val->goodsSpec->title . ':' . $val->title . $str;
                    }
                    //多规格价格
                    $info['shop_price'] = Db::name('goods_option')->where('specs', $info['goods_attr'])->value('shop_price');

                    $option = Db::name('goods_option')->where('specs',$info['goods_attr'])->find();
                } else {
                    $goods_attr_str = '';
                    $option=false;
                }

                $data[$k]['goods_id'] = $info['goods_id'];
                $data[$k]['cate_id'] = $info['cate_id'];
                $data[$k]['goods_name'] = $info['goods_name'];
                $data[$k]['thumb_url'] = $info['thumb_url'];
                $data[$k]['goods_attr_id'] = $info['goods_attr'];
                $data[$k]['goods_attr_str'] = $goods_attr_str;
                $data[$k]['price'] = $info['shop_price'];
                $data[$k]['num'] = $info['num'];
                $data[$k]['freight'] = computeShippingFee($address['cty_id'], $address['pro_id'], $info['cate_id'], $info['weight'], $info['num']);
                // $data[$k]['freight'] = floatval($goodsModel->getDeliveryFeeOption(
                //     0, $address['cty_id'], $address['pro_id'], $info['cate_id'], $info['goods_id'], $info['goods_attr'], $option, $info['num']
                // ));
                $data[$k]['tax_price'] = $info['tax_price'] * $info['num'];
                $data[$k]['total_price'] = $info['shop_price'] * $info['num'] + ($data[$k]['freight'] + $data[$k]['tax_price']);
            } else {
                datamsg(400, $info['goods_name'] . lang('库存不足'));
            }

            $transport_price += $data[$k]['freight'];//总运费
            $goods_price += $info['shop_price'] * $info['num'];//商品总金额
            $tax_price += $data[$k]['tax_price'];//总税费
        }

        //订单超时配置
        $out_order = Db::name('order_timeout')->where('id', 1)->value('normal_out_order');
        if (empty($out_order)) {
            $out_order = 24;
        }

        // 启动事务
        Db::startTrans();
        try {
            $order_number = 'D' . date('YmdHis') . substr(implode(NULL, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8);
            //创建订单
            $order_id = Db::name('user_order')->insertGetId([
                'uid' => $uid,
                'order_number' => $order_number,
                'contacts' => $address['contacts'],
                'telephone' => $address['phone'],
                'country' => $address['country'],
                'province' => $address['province'],
                'city' => $address['city'],
                'area' => $address['area'],
                'address' => $address['address'],
                'goods_price' => $goods_price,
                'freight' => $transport_price,
                'tax_price' => $tax_price,
                'total_price' => $goods_price + $tax_price + $transport_price,
                'addtime' => time(),
                'time_out' => time() + ($out_order * 3600),
            ]);

            foreach ($data as $v1){
                //创建商品订单
                Db::name('user_order_goods')->insert([
                    'goods_id' => $v1['goods_id'],
                    'order_id' => $order_id,
                    'goods_name' => $v1['goods_name'],
                    'thumb_url' => $v1['thumb_url'],
                    'goods_attr_id' => !empty($v1['goods_attr_id']) ? $v1['goods_attr_id'] : '',
                    'goods_attr_str' => $v1['goods_attr_str'],
                    'price' => $v1['price'],
                    'goods_num' => $v1['num'],
                    'freight' => $v1['freight'],
                    'tax_price' => $v1['tax_price'],
                    'total_price' => $v1['total_price'],
                ]);

                //减少库存
                if (empty($v1['goods_attr_id'])) {
                    Db::name('goods')->where('id',$v1['goods_id'])->setDec('total',$v1['num']);
                } else {
                    Db::name('goods_option')->where('specs', $v1['goods_attr_id'])->setDec('stock',$v1['num']);
                }
            }

            //删除购物车
            Db::name('user_cart')->whereIn('id', $cartIdRes)->delete();

            // 提交事务
            Db::commit();
            datamsg(200, '创建订单成功', ['order_number'=>$order_number,'total_price'=>$goods_price + $tax_price + $transport_price]);
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '创建订单失败' . $e->getMessage());
        }
    }
}
