<?php

namespace app\shopapi\controller;

use app\Service\OrderService;
use think\Db;

class Comment extends Common{

    //我的评价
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

        $orderService = new OrderService();
        $list = Db::name('comment')->alias('a')
            ->join('order_goods b','a.orgoods_id = b.id')
            ->join('member c','a.user_id = c.id')
            ->field('a.id,b.goods_name,b.thumb_url,b.goods_attr_str,c.headimgurl,c.user_name,b.goods_attr_id,
            a.goods_star,a.service_star,a.logistics_star,a.content,a.time,a.checked,a.anonymous')
            ->where('a.shop_id',$shopId)
            ->order('a.time','desc')
            ->paginate($size)
            ->each(function ($v)use($orderService){
                $v['headimgurl'] = head_img_url($v['headimgurl']); // 设置默认头像

                $v['img'] = Db::name('comment_pic')->where('com_id',$v['id'])->column('img_url');
                if(empty($v['content'])){
                    $v['content'] = lang('此用户未填写评价内容');
                }
                $v = $orderService->thumbUrlRow($v);
                return $v;
            });

        datamsg(200,'成功',set_lang($list));
    }

    //评价详情
    public function detail(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        if(!input('post.id')){
            datamsg(400,'参数错误');
        }

        $info = Db::name('comment')->alias('a')
            ->join('order_goods b','a.orgoods_id = b.id')
            ->join('member c','a.user_id = c.id')
            ->field('a.id,b.goods_name,b.thumb_url,b.goods_attr_str,c.headimgurl,c.user_name,b.goods_attr_id,
            a.goods_star,a.service_star,a.logistics_star,a.content,a.time,a.checked,a.anonymous')
            ->where(['a.id'=>input('post.id'),'a.shop_id'=>$shopId])
            ->find();
        if (empty($info)){
            datamsg(400, '找不到相关信息');
        }
        $info['img'] = Db::name('comment_pic')->where('com_id',$info['id'])->column('img_url');
        if(empty($info['content'])){
            $info['content'] = lang('此用户未填写评价内容');
        }

        //是否申诉
        $info['apply'] = [];
        $apply = Db::name('comment_apply')->field('reason,refuse,status,add_time,check_time')->where('cid',$info['id'])->find();
        if (!empty($apply)){
            $info['apply'] = $apply;
        }
        $orderService = new OrderService();
        $info = $orderService->thumbUrlRow($info);
        datamsg(200,'成功',set_lang($info));
    }

    //提交申述
    public function add(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        if(!input('post.id') || !input('post.content')){
            datamsg(400,'参数错误');
        }

        $re = Db::name('comment_apply')->where('cid',input('post.id'))->find();
        if (!empty($re)){
            datamsg(400,'不能重复提交');
        }

        Db::name('comment_apply')->insert([
            'cid'=>input('post.id'),
            'reason'=>input('post.content'),
            'add_time'=>time(),
        ]);

        datamsg(200,'成功');
    }
}