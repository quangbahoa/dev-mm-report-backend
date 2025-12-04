<?php

namespace app\api\controller;

use app\api\model\Common as CommonModel;
use app\api\model\Comment as CommentModel;
use app\api\model\CommentPic;
use app\api\model\GoodsOption;
use app\api\model\Member;
use app\api\model\OrderGoods;
use app\Service\OrderService;
use think\Db;

class Comment extends Common
{
    /**
     * 添加商品评价
     * @param $content，评价内容
     * @param $goods_id，商品ID
     * @param $shop_id，店铺ID
     * @param $order_number，订单编号
     * @param $goods_star，商品分数
     * @param $logistics_star，物流分数
     * @param $service_star，服务分数
     * @param $pic，图片，多张以逗号隔开
     * @return void
     * @throws \think\Exception
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     * @throws \think\exception\PDOException
     */
    public function addGoodsComment()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        } else {
            $userId = $tokenRes['user_id'];
        }
        $content = input('param.content');
        $goodsId = input('param.goods_id');
        $shop_id = input('param.shop_id');
        $order_number = input('param.order_number');
        $goodsStar = input('param.goods_star');
        $logisticsStar = input('param.logistics_star');
        $serviceStar = input('param.service_star');
        $anonymous = input('param.anonymous');
        $fpic = input('param.pic');
        if (empty($order_number) || empty($goodsId) || empty($shop_id)) {
            datamsg(400, '缺少参数');
        }
        if (empty($content)) {
            $content = "";
            // datamsg(400, '请填写评价内容');
        }
        if (empty($goodsStar)) {
            datamsg(400, '请给商品打分');
        }
        if (empty($serviceStar)) {
            datamsg(400, '请给服务打分');
        }
        if (empty($logisticsStar)) {
            datamsg(400, '请给物流打分');
        }

        $orderInfo = Db::name('order')
            ->where(['ordernumber' => $order_number, 'user_id' => $userId, 'state' => 1, 'fh_status' => 1, 'order_status' => 1, 'ping' => 0])
            ->find();
        $orderId = $orderInfo['id'];
        $orderGoodsId = Db::name('order_goods')->where('order_id', $orderId)->value('id');
        if (!$orderInfo) {
            datamsg(400, '订单信息有误，暂时无法评价');
        }

        $data['user_id'] = $userId;
        $data['content'] = $content;
        $data['order_id'] = $orderId;
        $data['shop_id'] = $shop_id;
        $data['goods_star'] = $goodsStar;
        $data['logistics_star'] = $logisticsStar;
        $data['service_star'] = $serviceStar;
        $data['goods_id'] = $goodsId;
        $data['orgoods_id'] = $orderGoodsId;
        $data['time'] = time();
        $data['checked'] = 1;
        $data['anonymous'] = $anonymous;
        Db::startTrans();
        //增加评论
        $commentResult = Db::name('comment')->insertGetId($data);

        //评论图片
        $datapic = explode(',', $fpic);
        $resultpic = 1;
        if ($datapic) {
            $picarr = [];
            foreach ($datapic as $key => $value) {
                $picarr[$key]['img_url'] = $value;
                $picarr[$key]['com_id'] = $commentResult;
            }
            $resultpic = Db::name('comment_pic')->insertAll($picarr);
        }
        //修改订单评论状态
        $updateOrder = Db::name('order')->where('id', $orderId)->update(['ping' => 1]);
        $updateCommentStatus = Db::name('order_goods')->where('order_id', $orderId)->update(['ping' => 1]);

        if ($commentResult && $resultpic && $updateOrder && $updateCommentStatus) {
            //添加评论数量
            Db::name('goods')->where('id', $goodsId)->setInc('comment_num');
            Db::name('goods_shop')->where(['goods_id' => $goodsId, 'shop_id' => $shop_id])->setInc('comment_num');
            Db::commit();
            datamsg(200, '发布成功');
        } else {
            Db::rollback();
            datamsg(400, '发布失败');
        }
    }

    /**
     * 我的商品评价列表
     * @param $size，每页展示的数量
     * @param $page，页码数
     * @return void
     * @throws \think\exception\DbException
     */
    public function myGoodsCommentList()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        } else {
            $userId = $tokenRes['user_id'];
        }

        $size = input('param.size') ? input('param.size') : 5;
        $page = input('param.page') ? input('param.page') : 1;
        if (!is_numeric($size)) {
            datamsg(400, '长度类型错误');
        }

        $orderService = new  OrderService();
        $where = ['a.user_id' => $userId, 'a.checked' => 1];
        $list = Db::name('comment')->alias('a')
            ->join('order_goods b', 'a.orgoods_id = b.id', 'LEFT')
            ->field('a.id,a.goods_star,a.service_star,a.logistics_star,a.content,a.time,b.goods_name,b.thumb_url,b.goods_attr_str,b.goods_num,b.goods_attr_id')
            ->where($where)
            ->order('a.time', 'desc')
            ->paginate(['list_rows' => $size, 'page' => $page])
            ->each(function ($item) use ($orderService) {
                $item['timestamp'] = $item['time'];
                $item['time'] = date('d-m-Y', $item['time']);
                $item['imgurl'] = db('comment_pic')->where('img_url', '<>', '')->where(['com_id' => $item['id']])->column('img_url');
                $item = $orderService->thumbUrlRow($item);
                return $item;
            });
        datamsg(200, '获取数据成功', $list);
    }

    /**
     * 商品评价列表
     * @param $goods_id，商品ID
     * @param $shop_id，店铺ID
     * @param $size，每页展示的数量
     * @param $page，页码数
     * @return void
     * @throws \think\exception\DbException
     */
    public function goodsCommentList()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }

        $goodsID = (int)input('post.goods_id');
        $shopID  = (int)input('post.shop_id');
        $page    = max((int)input('post.page'), 1);
        $size    = min(max((int)input('post.page_size', 5), 1), 100);

        $paginate = \app\api\model\Comment::newModelQuery()
            ->whereByChecked()
            ->where('goods_id', $goodsID)
            ->order('time', 'desc')
            ->paginate(['list_rows' => $size, 'page' => $page]);
        $resultData = $paginate->each((function () use ($paginate) {
            $memberFetcher     = Member::createIDFetcher(...array_column($paginate->items(), 'user_id'));
            $orderGoodsFetcher = OrderGoods::createIDFetcher(...array_column($paginate->items(), 'orgoods_id'));

            return function(\app\api\model\Comment &$comment) use ($memberFetcher, $orderGoodsFetcher) {
                $user = $memberFetcher->fetch($comment->user_id);
                $comment = array_merge(
                    $comment->visible(['id', 'goods_star', 'service_star', 'logistics_star', 'content', 'time', 'anonymous'])->toArray(),
                    [
                        'time' => date('d-m-Y', $comment->time),
                        'timestamp' => $comment->time,
                        'content' => $comment->content ? $comment->content : lang('此用户未填写评价内容'),
                        'user_name' => $user->user_name,
                        'headimgurl' => head_img_url($user->headimgurl),
                        'goods_attr_str' => $orderGoodsFetcher->fetch($comment->orgoods_id) ? $orderGoodsFetcher->fetch($comment->orgoods_id)->goods_attr_str : '',
                        'imgurl' => array_reduce($comment->comment_pics, function ($carry, \app\internal\model\CommentPic $commentPic) {
                            if (!empty($commentPic->img_url)) {
                                $carry[] = url_format($commentPic->img_url);
                            }
                            return $carry;
                        }, [])
                    ]
                );

                return $comment;
            };
        })());

        datamsg(200, '获取数据成功', $resultData);
    }

    /**
     * 删除商品评价
     * @param $id，评价ID
     * @return void
     * @throws \think\Exception
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     * @throws \think\exception\PDOException
     */
    public function deleteGoodsComment()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        } else {
            $userId = $tokenRes['user_id'];
        }

        $id = input('post.id');
        if (empty($id)) {
            datamsg(400, '缺少id参数');
        } else {
            Db::startTrans();
            $commentInfo = db('comment')->where('id', $id)->find();
            $res = db('comment')->where(['user_id' => $userId, 'checked' => 0])->delete($id);
            // 删除评价后，将对应的订单商品和订单的评价状态设置为0
            $updateOrderGoodsCommentStatus = db('order_goods')->where('id', $commentInfo['orgoods_id'])->update(['ping' => 0]);
            $updateOrderCommentStatus = db('order')->where('id', $commentInfo['order_id'])->update(['ping' => 0]);

            if ($res && $updateOrderGoodsCommentStatus) {
                Db::commit();
                datamsg(200, '删除成功');
            } else {
                Db::rollback();
                datamsg(400, '删除失败');
            }
        }
    }

    /**
     * 商家端查看所有的评价
     * @param $shop_id，店铺ID
     * @param $page，页码数
     * @param $size，每页展示的数量
     * @return void
     */
    public function getShopCommentList()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        } else {
            $userId = $tokenRes['user_id'];
        }
        $shop_id = input('shop_id');
        if (!is_numeric($shop_id)) {
            datamsg(400, 'shop_id参数错误');
        }
        $page = input('post.page', 1);
        if (!preg_match("/^\\+?[1-9][0-9]*$/", $page)) {
            datamsg(400, 'page参数错误');
        }
        $webconfig = $this->webconfig;
        $pageSize = input('post.size', $webconfig['app_goodlst_num'] ?: 5);
        $offset = ($page - 1) * $pageSize;
        $commentModel = new CommentModel();
        $picModel = new CommentPic();
        $comment_list = $commentModel->getShopCommentList($shop_id, $offset, $pageSize);

        foreach ($comment_list as $key => $v) {
            $comment_list[$key]['time'] = date('Y-m-d H:i:s', $v['time']);
            $comment_list[$key]['goods_img'] = url_format($v['thumb_url'], $webconfig['weburl']);
            $pic_list = $picModel->getCommentPicList($v['id']);
            $img_list = array();
            foreach ($pic_list as $item) {
                $img_list[] = url_format($item['img_url'], $webconfig['weburl'], '?imageMogr2/thumbnail/200x200');
            }
            $comment_list[$key]['img_list'] = $img_list;
            if (empty($v['content'])) {
                $comment_list[$key]['content'] = lang('此用户未填写评价内容');
            }
        }
        $data = array('comment_list' => $comment_list);
        datamsg(200, '获取数据成功', $data);
    }

    // 我的评论  和  myGoodsCommentList相同逻辑
    public function myCommentList()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        } else {
            $userId = $tokenRes['user_id'];
        }

        $size = input('param.size') ? input('param.size') : 10;
        $page = input('param.page') ? input('param.page') : 1;
        if (!is_numeric($size)) {
            datamsg(400, '长度类型错误');
        }

        $orderService = new  OrderService();
        $where = ['a.user_id' => $userId, 'a.checked' => 1];
        $list = Db::name('comment')->alias('a')
            ->join('order_goods b', 'a.orgoods_id = b.id', 'LEFT')
            ->field('a.id,a.goods_star,a.service_star,a.logistics_star,a.content,a.time,b.goods_name,b.thumb_url,b.goods_attr_str,b.goods_num,b.goods_attr_id')
            ->where($where)
            ->order('a.time', 'desc')
            ->paginate(['list_rows' => $size, 'page' => $page])
            ->each(function ($item) use ($orderService) {
                $item['time'] = date('d-m-Y', $item['time']);
                $item['imgurl'] = db('comment_pic')->where('img_url', '<>', '')->where(['com_id' => $item['id']])->column('img_url');
                $item = $orderService->thumbUrlRow($item);
                return $item;
            });
        datamsg(200, '获取数据成功', $list);
    }

}
