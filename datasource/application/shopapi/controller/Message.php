<?php

namespace app\shopapi\controller;

use think\Db;

class Message extends Comment
{

    //订单消息
    public function order()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shopId = $tokenRes['shop_id'];

        $size = input('param.size') ? input('param.size') : 10;
        if (!is_numeric($size)) {
            datamsg(400, '长度类型错误');
        }

        $list = Db::name('order')->alias('a')
            ->join('order_goods b', 'a.id = b.order_id')
            ->field('a.id,a.ordernumber,a.addtime,a.supplier_id,a.shouhou,b.goods_name,b.thumb_url')
            ->where(['a.shop_id' => $shopId, 'a.is_show' => 1, 'a.shouhou' => 0, 'a.state' => 1, 'a.fh_status' => 0])
            ->order('a.addtime', 'desc')
            ->paginate($size)
            ->each(function ($v) {
                $v['th_number'] = '';
                $v['is_self'] = $v['supplier_id'] > 0 ? 1 : 0;
                unset($v['supplier_id']);

                if ($v['shouhou'] == 1) {
                    $th_apply = Db::name('th_apply')->where('order_id', $v['id'])->find();
                    if ($th_apply['apply_status'] == 0) {
                        $v['th_number'] = $th_apply['th_number'];
                    } else {
                        unset($v);
                    }
                }
                return $v;
            });

        datamsg(200, '成功', $list);
    }

    //优惠促销
    public function article()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        $size = input('param.size') ? input('param.size') : 10;
        if (!is_numeric($size)) {
            datamsg(400, '长度类型错误');
        }

        $list = Db::name('notification')
            ->field('id,title,introduce,cover,create_time')
            ->whereIn('shop_id', [0, $shopId])
            ->order('create_time', 'desc')
            ->paginate($size);

        datamsg(200, '成功', $list);
    }

    //优惠促销详情
    public function article_detail()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        if (!input('post.id')) {
            datamsg(400, '参数错误');
        }

        $info = Db::name('notification')
            ->field('id,title,introduce,cover,create_time,content')
            ->where('id', input('post.id'))
            ->find();

        datamsg(200, '成功', $info);
    }
}