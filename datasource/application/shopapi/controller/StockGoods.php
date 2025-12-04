<?php

namespace app\shopapi\controller;

use think\Db;
use think\Exception;

class StockGoods extends Common{

    //采购平台商品列表
    public function lst(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        $size = input('param.size') ?  input('param.size') : 10;
        if(!is_numeric($size)){
            datamsg(400,'长度类型错误');
        }

        $where['a.shop_id'] = 0;
        $where['a.is_recycle'] = 0;

        //搜索
        if (input('post.search')){
            $where['a.goods_name'] = ['like','%' . input('post.search') . '%'];
        }

        //商家经营类目
        $cid = Db::name('shop_management')->where('shop_id','=',$shopId)->column('cate_id');
        //所有分类
        $all_cate =  Db::name('category')->field('id,cate_name,pid')->order('sort asc')->select();
        if(input('post.cid') > 0){
            $search_cid  = get_all_child($all_cate, input('post.cid'));
            $where['a.cate_id'] = ['in',$search_cid];
        }else{
            $where['a.cate_id'] = ['in',$cid];
        }

        $goodsShopIds = Db::name('goods_shop')->where('shop_id','=',$shopId)->column('goods_id');

        $list = Db::name('goods')->alias('a')
            ->join('sp_category b', 'a.cate_id = b.id', 'LEFT')
            ->field('a.id,a.goods_name,a.thumb_url,a.market_price,a.shop_price,a.min_price,a.max_price,b.cate_name')
            ->where($where)
            ->where('a.id','not in',$goodsShopIds)
            ->order('a.id desc')
            ->paginate($size);

        $category = Db::name('category')
            ->field('id,cate_name,pid')
            ->where('id','in',$cid)
            ->where('pid',0)
            ->order('sort asc')
            ->select();
        array_unshift($category,['id'=>0,'cate_name'=>'全部']);
        foreach ($category as &$v){
            unset($v['pid']);
            $total_where = ['shop_id'=>0, 'is_recycle'=>0];
            if ($v['id'] > 0){
                $total_where['cate_id'] = ['in',get_all_child($all_cate, $v['id'])];
            }
            $v['total'] = Db::name('goods')->where($total_where)->count();
        }

        $data = ['goods'=>$list,'category'=>$category];
        datamsg(200,'成功',set_lang($data));
    }

    //加入商品
    public function add(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }
        if (!input('post.list') || !is_array(input('post.list'))){
            datamsg(400,'参数错误');
        }
        $list = input('post.list');

        // 启动事务
        Db::startTrans();
        try {
            foreach ($list as $v){
                $is_add = Db::name('goods_shop')->where('goods_id',$v['goods_id'])->find();
                if (!$is_add){
                    $goods_info = Db::name('goods')->where('id',$v['goods_id'])->find();
                    //是否多规格商品
                    $option = Db::name('goods_option')->where('goods_id',$v['goods_id'])->select();
                    if (count($option) > 0){
                        $arr = [];
                        foreach ($option as $vv){
                            $arr[] = [
                                'goods_id'=>$v,
                                'option_id'=>$vv['id'],
                                'shop_id'=>$shopId,
                                'price'=>$vv['max_price'],
                                'status'=>1,
                                'type'=>1,
                            ];
                        }
                        Db::name('goods_option_shop')->insertAll($arr);
                    }

                    $price = $goods_info['max_price'];
                    if ($v['price'] > 0){
                        $price = $v['price'];
                    }
                    Db::name('goods_shop')->insert([
                        'goods_id'=>$v['goods_id'],
                        'shop_id'=>$shopId,
                        'price'=>$price,
                        'status'=>1,
                        'type'=>1,
                    ]);
                }else{
                    throw new Exception('该商品已经添加【'.$v.'】');
                }
            }
            //提交事务
            Db::commit();
            datamsg(200,'成功',set_lang(['code'=>1,'msg'=>'添加成功']));
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(200,'成功',set_lang(['code'=>0,'msg'=>'添加失败']));
        }
    }
}