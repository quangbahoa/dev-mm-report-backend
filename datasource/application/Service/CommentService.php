<?php

namespace app\Service;

use think\Db;

class CommentService
{
    const   ANONYMOUS = 1;
    const UN_ANONYMOUS = 0;


    /**
     * 获取匿名用户状态
     *
     * @return array
     */
    public static function getAnonymousStatuses()
    {
        return [
            self::ANONYMOUS        => '待处理',
            self::UN_ANONYMOUS       => '',
        ];
    }

    /**
     * 添加评论
     * @param $data
     * @param $orderId
     */
    public function createComment($data, $orderId){
        $add['user_id'] = $data['user_id'];
        $add['content'] = $data['content'];
        $add['order_id'] = $data['order_id'];
        $add['shop_id'] = $data['shop_id'];
        $add['goods_star'] = $data['goods_star'];
        $add['logistics_star'] = $data['logistics_star'];
        $add['service_star'] = $data['service_star'];
        $add['goods_id'] = $data['goods_id'];
        $add['orgoods_id'] = $data['orgoods_id'];
        $add['time'] = time();
        $add['checked'] = $data['checked'];
        $add['anonymous'] = $data['anonymous'];
        Db::startTrans();
        //增加评论
        $commentResult = Db::name('comment')->insertGetId($add);

        //修改订单评论状态
        $updateOrder = Db::name('order')->where('id',$orderId)->update(['ping'=>1]);
        $updateCommentStatus = Db::name('order_goods')->where('order_id',$orderId)->update(['ping'=>1]);

        if ($commentResult  && $updateOrder && $updateCommentStatus) {
            //添加评论数量
            Db::name('goods')->where('id', $data['goods_id'])->setInc('comment_num');
            Db::name('goods_shop')->where(['goods_id'=>$data['goods_id'],'shop_id'=>$data['shop_id']])->setInc('comment_num');
            Db::commit();
            return true;
        }else{
            Db::rollback();
            return false;
        }

    }




}
