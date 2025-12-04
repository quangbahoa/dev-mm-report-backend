<?php

namespace app\supplierapi\controller;

use app\api\model\Goods as GoodsModel;
use think\Db;

class  Goods extends Common{

    //商品分类列表
    public function category(){
        $tokenRes = $this->checkToken(0);
        if($tokenRes['status'] == 400){
            datamsg(400,$tokenRes['mess']);
        }

        $cid = input('post.cid');
        if (empty($cid)) datamsg(400,'缺少参数',array('status'=>400));

        $size = input('param.size',10);
        $page = input('param.page',1);
        if(!is_numeric($size)){
            datamsg(400,'长度类型错误');
        }

        $list = Db::name('goods')
            ->field('id,thumb_url,goods_name,market_price,shop_price')
            ->where(['cate_id'=>$cid,'is_recycle'=>0,'shop_id'=>0])
            ->order('id','desc')
            ->paginate(['page'=>$page,'list_rows'=>$size])
            ->each(function ($v){
                $v['goods_name'] = $this->getGoodsLangName($v['id'], $this->langCode);
                return $v;
            });

        datamsg(200,'成功',$list);
    }

    //商品详情
    public function info(){
        $tokenRes = $this->checkToken(0);
        if($tokenRes['status'] == 400){
            datamsg(400,$tokenRes['mess']);
        }

        $id = input('post.id');
        if (empty($id)) datamsg(400,'缺少参数',array('status'=>400));

        $goods = Db::name('goods')
            ->field('id,cate_id,goods_name,thumb_url,market_price,shop_price,hasoption,
            least_quantity,sale_num,tax_price,total,weight')
            ->where('id',$id)
            ->find();
        $goods['goods_name'] = $this->getGoodsLangName($goods['id'],$this->langCode);//多语言商品名称
        $goods['goods_desc'] = $this->getGoodsLangDescription($goods['id'],$this->langCode);//多语言商品详情
        $goods['goods_parameter'] = $this->getGoodsLangParameter($goods['id'],$this->langCode);//多语言商品参数
        $goods['banner'] = Db::name('goods_pic')->where('goods_id',$goods['id'])->column('img_url');//banner

        //多规格
        $goods['attr'] = $goods['attr_price'] = $goods['formatSkuList'] = [];
        if ($goods['hasoption'] > 0){
            $attr = [];
            $specs = Db::name('goods_spec')->where('goods_id',$goods['id'])->order('sort ASC')->select();
            foreach ($specs as $k=>$v){
                $attr[$k]['spec'] = $v['title'];
                $attr[$k]['item'] = Db::name('goods_spec_item')
                    ->field('id as item_id,spec_id,title')
                    ->where('spec_id',$v['id'])->select();
            }
            $goods['attr'] = set_lang($attr);

            $goods['attr_price'] = Db::name('goods_option')
                ->field('title,specs as item_id,stock,sku,shop_price,id,market_price')
                ->where(['goods_id'=>$goods['id']])
                ->select();
            $goodsModel = new GoodsModel();
            $formatSkuList = $goodsModel->getFormatSkuList($goods['id']);
            $goods['formatSkuList'] = $formatSkuList;
            $goods_attr = $goods['attr_price'][0]['id'];
            $option = $goods['attr_price'][0];
        }else{
            $goods_attr = "";
            $option = false;
        }

        //配送地址
        if (input('post.address_id')) {
            $address = Db::name('user_address')->where(['id' => input('post.address_id')])->find();
        }
        $goods['country']  = $address['country'] ?? '';
        $goods['province'] = $address['province'] ?? '';
        $goods['address']  = $address['address'] ?? '';
        $goods['city']     = $address['city'] ?? '';
        $goods['area']     = $address['area'] ?? '';
        $goods['transport_price'] = isset($address) ? computeShippingFee($address['cty_id'], $address['pro_id'], $goods['cate_id'], $goods['weight'], 1) : 0;
        datamsg(200, '成功', $goods);
    }

    public function recommend()
    {
        $size = input('param.size', 10);
        $page = input('param.page', 1);
        $goods = Db::name('goods')
            ->field('id,thumb_url,goods_name,market_price,shop_price')
            ->where(['recommend' => 1, 'is_recycle' => 0, 'shop_id' => 0])
            ->paginate(['page' => $page, 'list_rows' => $size])
            ->each(function ($v) {
                $v['goods_name'] = $this->getGoodsLangName($v['id'], $this->langCode);
                return $v;
            });

        datamsg(200, '成功', ['goods' => $goods]);
    }


}