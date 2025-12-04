<?php
namespace app\supplierapi\controller;
use app\supplierapi\model\Goods as GoodsModel;
use app\supplierapi\model\GoodsSpec as GoodsSpecModel;
use app\supplierapi\model\GoodsSpecItem as GoodsSpecItemModel;
use app\supplierapi\model\GoodsPic as GoodsPicModel;
use app\supplierapi\model\GoodsAttr as GoodsAttrModel;
use app\supplierapi\model\GoodsParam as GoodsParamModel;
use app\supplierapi\model\GoodsOption as GoodsOptionModel;
use app\supplierapi\model\GoodsLang as GoodsLangModel;
use app\supplierapi\controller\Common;
use think\Db;

class PuhuoGoods extends Common{

    /**
     * 获取铺货商品
     */
    public function puhuoGoodsLst(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
//            $shop_id = $tokenRes['shop_id'];
            $shop_id = 0;
            $supplierAdminId = $tokenRes['supplier_admin_id'];
        }
        if(input('post.keywords')){
            $search = input('post.keywords');
            $where['a.goods_name'] = array("like","%$search%");;
        }
        $perpage = 20;
        $offset = (input('post.page')-1)*$perpage;
        $where['a.supplier_id'] = ["<>",0];
        $where['a.supplier_check'] = 1;
        $where['a.shop_id'] = $shop_id;
        $where['a.is_recycle'] = 0;
        $list = Db::name('goods')
            ->alias('a')
            ->field('a.id,a.goods_name,a.thumb_url,a.shop_price,a.market_price,b.shop_name,c.cate_name')
            ->join('sp_shops b','a.shop_id = b.id','LEFT')
            ->join('sp_category c','a.cate_id = c.id','LEFT')
            ->where($where)
            ->order('a.addtime desc')
            ->limit($offset,$perpage)
            ->select();
        datamsg(200,'获取成功',set_lang($list));
    }




    /**
     * 一键铺货功能
     * 将产品库中的商品复制一份到商家商品中
     ****/
    public function copyGoods(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $supplierId = $tokenRes['supplier_id'];
        }
        $where = [];
        $goodsIdss = input('post.goods_id');
        if(!empty($goodsIdss)){
            $where['id']=array('in',$goodsIdss);
        }
        if($supplierId == 1){
            datamsg(400, '自营商铺无法铺货');
        }

        // $check = empty(input('param.check'))?1:0;
        // //检查是否已有商品
        // $chenkgoods = Db::name("goods")->where(['shop_id'=>$supplierId])->select();
        // if($chenkgoods && $check == 1){
        //     $value = array('status'=>0,'mess'=>'已有商品,确认要铺货吗？');
        //     return json($value);
        // }

        Db::startTrans();
        try {
            $repeatGoodsName = [];
            $goodsDb = db('goods');
            //取出一键铺货前商家商品ID集合
            $goodsIds = $goodsDb->where('shop_id',$supplierId)->column('id');
            //取出产品库中商品
            $goodsData = $goodsDb->where($where)->where(['is_recycle'=>0])->select();
            if($goodsData){
                $goodsIdata = [];
                foreach ($goodsData as $k => $v){
                    $goodsIdata[$k] = $v;
                    $goodsIdata[$k]['shop_id'] = $supplierId;
                    $goodsIdata[$k]['related_goods_id'] = $v['id'];
                    $goodsIdata[$k]['addtime'] = time();
                    $goodsIdata[$k]['market_price'] = $v['market_price'] + 1;
                    $goodsIdata[$k]['onsale'] = 0;
                    $goodsIdata[$k]['related_goods_id'] = $goodsIdata[$k]['id'];
                    unset($goodsIdata[$k]['id']);
                }
                $goodsModel = new GoodsModel();
                $goodsArrChunk= array_chunk($goodsIdata , 1000);//将一个数组分割多个数组
                foreach ($goodsArrChunk as $v) {
                    //此处批量插入数据操作
                    $goodsModel->saveAll($v);
                }

                //取出一键铺货后商家商品ID集合
                $newGoodsIds = $goodsDb->where('shop_id',$supplierId)->column('id');
                //取出差集
                $newGoodsIds = array_diff($newGoodsIds,$goodsIds);
                $relatedGoodsIds = $goodsDb->where('id','in',$newGoodsIds)->column('related_goods_id');
                $newGoodsRes = $goodsDb->where('id','in',$newGoodsIds)->select();

                //改些商品列表数组将产品库ID作为数组的key
                $goodsRes = [];
                foreach ($newGoodsRes as $k => $v){
                    $goodsRes[$v['related_goods_id']] = $v;
                }

                //处理商品属性
                $goodsAttrDb = Db::name('goods_attr');
                $goodsAttrData = $goodsAttrDb->where('goods_id','in',$relatedGoodsIds)->select();
                if($goodsAttrData){
                    $newGoodsAttrRes = [];
                    foreach ($goodsAttrData as $k => $v){
                        $newGoodsAttrRes[$k] = $v;
                        $newGoodsAttrRes[$k]['goods_id'] = $goodsRes[$v['goods_id']]['id'];
                        unset($newGoodsAttrRes[$k]['id']);
                    }
                    $goodsAttrModel = new GoodsAttrModel();
                    $goodsAttrArrChunk= array_chunk($newGoodsAttrRes , 1000);//将一个数组分割多个数组
                    foreach ($goodsAttrArrChunk as $v) {
                        //此处批量插入数据操作
                        $goodsAttrModel->saveAll($v);
                    }
                }
                unset($goodsAttrData);
                unset($newGoodsAttrRes);
                unset($goodsAttrArrChunk);

                //处理商品可选参数信息表
                $goodsParamDb = Db::name('goods_param');
                $goodsParam = $goodsParamDb->where('goods_id','in',$relatedGoodsIds)->select();
                if($goodsParam){
                    $newGoodsParamRes = [];
                    foreach ($goodsParam as $k => $v){
                        $newGoodsParamRes[$k] = $v;
                        $newGoodsParamRes[$k]['goods_id'] = $goodsRes[$v['goods_id']]['id'];
                        unset($newGoodsParamRes[$k]['id']);
                    }
                    $goodsParamModel = new GoodsParamModel();
                    $goodsParamArrChunk= array_chunk($newGoodsParamRes , 1000);//将一个数组分割多个数组
                    foreach ($goodsParamArrChunk as $v) {
                        //此处批量插入数据操作
                        $goodsParamModel->saveAll($v);
                    }
                }
                unset($goodsParam);
                unset($newGoodsParamRes);
                unset($goodsParamArrChunk);

                //处理商品图片
                $goodsPicDb = Db::name('goods_pic');
                $goodsPic = $goodsPicDb->where('goods_id','in',$relatedGoodsIds)->select();
                $newGoodsPicRes = [];
                foreach ($goodsPic as $k => $v){
                    $newGoodsPicRes[$k] = $v;
                    $newGoodsPicRes[$k]['goods_id'] = $goodsRes[$v['goods_id']]['id'];
                    unset($newGoodsPicRes[$k]['id']);
                }
                $goodsPicModel = new GoodsPicModel();
                $goodsPicArrChunk= array_chunk($newGoodsPicRes , 1000);//将一个数组分割多个数组
                foreach ($goodsPicArrChunk as $v) {
                    //此处批量插入数据操作
                    $goodsPicModel->saveAll($v);
                }
                unset($goodsPic);
                unset($newGoodsPicRes);
                unset($goodsPicArrChunk);

                //处理商品规格详情信息表
                $goodsOptionDb = Db::name('goods_option');
                $goodsOption = $goodsOptionDb->where('goods_id','in',$relatedGoodsIds)->select();
                $newGoodsOptionRes = [];
                if($goodsOption){
                    foreach($goodsOption as $k => $v){
                        $newGoodsOptionRes[$k] = $v;
                        $newGoodsOptionRes[$k]['goods_id'] = $goodsRes[$v['goods_id']]['id'];
                        unset($newGoodsOptionRes[$k]['id']);
                    }
                }
                $goodsOptionModel = new GoodsOptionModel();
                $goodsOptionArrChunk= array_chunk($newGoodsOptionRes , 1000);//将一个数组分割多个数组
                foreach ($goodsOptionArrChunk as $v) {
                    //此处批量插入数据操作
                    $goodsOptionModel->saveAll($v);
                }

                //处理商品规格
                $goodsSpecDb = db('goods_spec');
                $goodsSpec = $goodsSpecDb->where('goods_id','in',$relatedGoodsIds)->select();
                $newGoodsSpecRes = [];
                if($goodsSpec){
                    foreach ($goodsSpec as $k => $v){
                        $newGoodsSpecRes[$k] = $v;
                        $newGoodsSpecRes[$k]['goods_id'] = $goodsRes[$v['goods_id']]['id'];
                        unset($newGoodsSpecRes[$k]['id']);
                    }
                }
                $goodsSpecModel = new GoodsSpecModel();
                $goodsSpecArrChunk= array_chunk($newGoodsSpecRes , 1000);//将一个数组分割多个数组
                foreach ($goodsSpecArrChunk as $v) {
                    //此处批量插入数据操作
                    $goodsSpecModel->saveAll($v);
                }
                unset($goodsSpec);
                unset($newGoodsSpecRes);
                unset($goodsSpecArrChunk);

                //处理商品规格项
                $goodsSpecItemDb = db('goods_spec_item');
                $goodsSpecsIdsGoodsIds = $goodsSpecDb->where('goods_id','in',$relatedGoodsIds)->field('id,goods_id')->select();
                $newGoodsSpecsIdsGoodsIds = $goodsSpecDb->where('goods_id','in',$newGoodsIds)->field('id,goods_id')->select();
                $goodsSpecsIds = $goodsSpecDb->where('goods_id','in',$relatedGoodsIds)->column('id');

                $ids = [];
                foreach ($goodsSpecsIdsGoodsIds as $k => $v){
                    $ids[$v['id']] = $newGoodsSpecsIdsGoodsIds[$k]['id'];
                }
                $newGoodsSpecItems = [];
                $goodsSpecItems = $goodsSpecItemDb->where('spec_id','in',$goodsSpecsIds)->select();
                foreach ($goodsSpecItems as $k => $v){
                    $newGoodsSpecItems[$k] = $v;
                    $newGoodsSpecItems[$k]['spec_id'] = $ids[$v['spec_id']];
                    unset($newGoodsSpecItems[$k]['id']);
                }
                $goodsSpecItemModel = new GoodsSpecItemModel();
                $goodsSpecItemArrChunk= array_chunk($newGoodsSpecItems , 1000);//将一个数组分割多个数组
                foreach ($goodsSpecItemArrChunk as $v) {
                    //此处批量插入数据操作
                    $goodsSpecItemModel->saveAll($v);
                    unset($v);
                }
                unset($goodsSpecItems);
                unset($newGoodsSpecItems);
                unset($goodsSpecItemArrChunk);


                //取出商品规格信息
                $spec = [];
                $option = [];
                foreach ($newGoodsRes as $k => $v){
                    $goodsSpecIds = $goodsSpecDb->where('goods_id',$v['related_goods_id'])->column('id');
                    $newGoodsSpecIds = $goodsSpecDb->where('goods_id',$v['id'])->column('id');

                    $newGoodsSpecRes = $goodsSpecDb->where('goods_id',$v['id'])->select();

                    $itemIds = $goodsSpecItemDb->where('spec_id','in',$goodsSpecIds)->column('id');
                    $newItemIds = $goodsSpecItemDb->where('spec_id','in',$newGoodsSpecIds)->column('id');

                    //取出规格详情信息
                    foreach($newGoodsSpecRes as $k2=>$v2){
                        $content = str_replace($itemIds,$newItemIds,$v2['content']);
                        $spec[] = ['id'=>$v2['id'],'content'=>$content];
//                        $goodsSpecDb->where('id',$v2['id'])->update(['content'=>$content]);
                        $goodsSpec = Db::name("goods_option")->where(['goods_id'=>$v2['goods_id']])->select();
                        foreach ($goodsSpec as $k1 => $v1){
                            $specs = str_replace($itemIds,$newItemIds,$v1['specs']);
//                            $goodsOptionDb->where('id',$v1['id'])->update(['specs'=>$specs]);
                            $option[] = ['id'=>$v1['id'],'specs'=>$specs];
                        }
                    }
                }

                $specArrChunk= array_chunk($spec , 1000);//将一个数组分割多个数组
                foreach ($specArrChunk as $v) {
                    //此处批量插入数据操作
                    $goodsSpecModel->isUpdate()->saveAll($v);
                    unset($v);
                }

                $optionArrChunk= array_chunk($option , 1000);//将一个数组分割多个数组
                foreach ($optionArrChunk as $v) {
                    //此处批量插入数据操作
                    $goodsOptionModel->isUpdate()->saveAll($v);
                    unset($v);
                }
            }
            Db::commit();
            if(!empty($repeatGoodsName) && !empty($goodsIdss)){
                datamsg(200, implode(',',$repeatGoodsName).'已经铺货，请勿重复操作');
            }else{
                datamsg(200, implode(',',$repeatGoodsName).'铺货成功');
            }

        } catch (\Exception $e) {
            echo $e->getMessage();
            Db::rollback();
            datamsg(400, '操作失败');
        }
    }

}
