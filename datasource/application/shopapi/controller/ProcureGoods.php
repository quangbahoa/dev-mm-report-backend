<?php

namespace app\shopapi\controller;

use think\Db;

class ProcureGoods extends Common{

    //采购平台分类
    public function cate(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        $all = Db::name('category')
            ->field('id,cate_name,pid')
            ->where(['is_show'=>1])
            ->order('sort asc')
            ->select();

        //商家入驻时选择分类
        $apply_id = Db::name('apply_info')->where('shop_id',$shopId)->value('id');
        $apply_cate = Db::name('manage_apply')->where('apply_id',$apply_id)->value('cate_id');

        //商家申请成功的分类
        $cate_ids = Db::name('manage_cate')->where(['shop_id'=>$shopId,'checked'=>1])->column('cate_id');
        array_push($cate_ids,$apply_cate);

        $list = Db::name('category')
            ->field('id,cate_name,pid')
            ->where(['is_show'=>1])
            ->whereIn('id',$cate_ids)
            ->order('sort asc')
            ->select();
        $total = 0;

        //店铺已添加的商品
        $shop_goods_id = Db::name('goods_shop')->where(['shop_id'=>$shopId,'type'=>1])->column('goods_id');
        foreach ($list as &$v){
            $cid = get_all_child($all,$v['id']);
            $v['total'] = Db::name('goods')
                ->where(['shop_id'=>0,'is_recycle'=>0])
                ->whereIn('cate_id',$cid)
                ->whereNotIn('id',$shop_goods_id)
                ->count();
            $total += $v['total'];
            $v['cate_name'] = getCateLangName($v['id'],$this->langCode);
        }

        array_unshift($list,['id'=>0,'cate_name'=>'全部','pid'=>0,'total'=>$total]);
        datamsg(200,'成功',$list);
    }

    //商品列表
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

        //限制分类
        //商家入驻时选择分类
        $apply_id = Db::name('apply_info')->where('shop_id', $shopId)->value('id');
        $apply_cate = Db::name('manage_apply')->where('apply_id', $apply_id)->value('cate_id');

        //商家申请成功的分类
        $cate_ids = Db::name('manage_cate')->where(['shop_id' => $shopId, 'checked' => 1])->column('cate_id');
        array_push($cate_ids, $apply_cate);
        $all = Db::name('category')
            ->field('id,cate_name,pid')
            ->where(['is_show' => 1])
            ->order('sort asc')
            ->select();
        $cidLimit = [];
        foreach ($cate_ids as &$catId) {
            $cid = get_all_child($all, $catId);
            $cidLimit = array_merge($cidLimit, $cid);
        }

        $cid = Db::name('shop_management')->where('shop_id', '=', $shopId)->column('cate_id');
        $cid = array_intersect($cid, $cidLimit);
        $where = [];
        //分类
        $all_cate =  Db::name('category')->where(['is_show' => 1])->field('id,cate_name,pid')->order('sort asc')->select();

        if(input('post.cid') > 0){
            $search_cid = get_all_child($all_cate, input('post.cid'));
            $search_cid = array_intersect($search_cid, $cidLimit);
            $where['cate_id'] = ['in',$search_cid];
        }else{
            $where['cate_id'] = ['in',$cid];
        }

        //搜索
        if (input('post.search')){
            $where['goods_name'] = ['like','%' . input('post.search') . '%'];
        }

        //店铺已添加的商品
        $shop_goods_id = Db::name('goods_shop')->where(['shop_id'=>$shopId,'type'=>1])->column('goods_id');

        $list = Db::name('goods')
            ->field('id as goods_id,goods_name,thumb_url,shop_price,market_price')
            ->where(['shop_id'=>0,'is_recycle'=>0])
            ->whereNotIn('id',$shop_goods_id)
            ->where($where)
            ->order('id desc')
            ->paginate($size);
        datamsg(200,'成功',$list);
    }

    //添加商品
    public function add()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        $data = input('post.')['data'];
        if (!is_array($data)) {
            datamsg(400, '参数错误');
        }

        // 启动事务
        Db::startTrans();
        try {
            foreach ($data as $v) {
                // 不需要 $v['price']
                // if (empty($v['goods_id']) || empty($v['price'])){
                //     datamsg(400, '参数错误');
                // }
                if (empty($v['goods_id'])) {
                    datamsg(400, '参数错误');
                }

                //店铺是否已添加
                $re = Db::name('goods_shop')->where(['shop_id' => $shopId, 'goods_id' => $v['goods_id']])->find();
                if ($re) {
                    datamsg(400, '已添加商品');
                }

                //判断该商品,店铺是否允许添加
                $goods_info = Db::name('goods')->where('id', (int)$v['goods_id'])->find();
                if (!$goods_info) {
                    datamsg(400, '错误');
                }

                $shop_cate = Db::name('shop_management')->where('shop_id', $shopId)->column('cate_id');
                if (!in_array($goods_info['cate_id'], $shop_cate)) {
                    datamsg(400, '错误');
                }

                // //判断设置价格
                // if ($v['price'] < $goods_info['min_price'] || $v['price'] > $goods_info['max_price']) {
                //     datamsg(400, '价格设置超过范围');
                // }

                $goods_shop_id = DB::name('goods_shop')->insertGetId([
                    'goods_id' => $goods_info['id'],
                    'shop_id'  => $shopId,
                    'price'    => $goods_info['max_price'],
                    'status'   => 1, // 默认上架
                    'type'     => 1,
                ]);

                //是否多规格商品
                if ($goods_info['hasoption'] > 0) {
                    $option = Db::name('goods_option')->where('goods_id', $goods_info['id'])->select();
                    if (count($option) > 0) {
                        $arr = [];
                        foreach ($option as $vv) {
                            $arr[] = [
                                'goods_shop_id' => $goods_shop_id,
                                'goods_id'      => $goods_info['id'],
                                'option_id'     => $vv['id'],
                                'shop_id'       => $shopId,
                                'price'         => $vv['max_price'],
                                'status'        => 2,
                                'type'          => 1,
                            ];
                        }
                        //增加商家多规格关联
                        Db::name('goods_option_shop')->insertAll($arr);
                    }
                }
                $goods_id[] = $goods_info['id'];
            }

            //添加记录
            $goods_id_str = implode(',', $goods_id ?? []);
            $log_id       = Db::name('purchase_log')->insertGetId([
                'shop_id'  => $shopId,
                'goods_id' => $goods_id_str,
                'total'    => count($goods_id),
                'add_time' => time(),
            ]);

            //提交事务
            Db::commit();
            datamsg(200, '成功', ['log_id' => $log_id]);
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '失败');
        }
    }

    //查询添加记录
    public function log(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        if (!input('post.log_id')){
            datamsg(400,'参数错误');
        }

        $date = Db::name('purchase_log')->where(['id'=>input('post.log_id'),'shop_id'=>$shopId])->find();
        if (empty($date)){
            datamsg(400, '找不到相关信息');
        }
        $goods = Db::name('goods_shop')->alias('a')
            ->join('goods b','a.goods_id = b.id')
            ->field('a.price,b.goods_name,b.thumb_url,b.shop_price')
            ->where('a.shop_id',$shopId)
            ->whereIn('a.goods_id',$date['goods_id'])
            ->select();
        datamsg(200, '成功',['total'=>$date['total'],'goods'=>$goods]);
    }

    //查询价格
    public function price(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        if (!input('post.goods_id')){
            datamsg(400,'参数错误');
        }
        $goods_id = input('post.goods_id');

        $data = Db::name('goods')
            ->field('shop_price,market_price,min_price,max_price')
            ->where('id',$goods_id)
            ->find();
        if (empty($data)){
            datamsg(400,'找不到相关信息');
        }

        datamsg(200,'成功',$data);
    }
}