<?php

namespace app\supplieradmin\controller;

use app\Service\OrderService;
use think\Db;

class UserOrder extends Common{

    public function lst()
    {
        $filter = input('filter/d', 10, fn($val) => in_array($val, [1, 2, 3, 4, 5, 6, 7, 10]) ? (int)$val : 10);

        $keyword   = input('keyword/s', '', 'trim');
        $email     = input('email/s', '', 'trim');
        $zf_type   = input('zf_type/d', 0);
        $starttime = input('starttime/s', '');
        $endtime   = input('endtime/s', '');

        $query = Db::name('user_order')->alias('a')
            ->join('user b', 'a.uid = b.id')
            ->field('a.id,a.order_number,b.user_name,b.email,a.status,a.total_price,a.zf_type,a.addtime')
            ->order(['a.addtime' => 'desc']);

        if ($filter !== 10) {
            $query->where('a.status', $filter - 1);
        }

        if ($keyword !== '') {
            $query->where('a.order_number', 'like', "%{$keyword}%");
        }

        if ($email !== '') {
            $query->where('b.email', 'like', "%{$email}%");
        }

        if ($zf_type !== 0) {
            $query->where('a.zf_type', $zf_type);
        }

        if ($starttime !== '') {
            $query->where('a.addtime', '>=', (new \DateTimeImmutable($starttime))->setTime(0, 0, 0)->getTimestamp());
        }

        if ($endtime !== '') {
            $query->where('a.addtime', '<=', (new \DateTimeImmutable($endtime))->setTime(23, 59, 59)->getTimestamp());
        }

        $list = $query->paginate(self::DEFAULT_PAGE_SIZE, false, ['query' => $this->request->param()]);

        $this->assign('list', $list);          // 赋值数据集
        $this->assign('page', $list->render());// 赋值分页输出
        $this->assign('pnum', input('pnum/d', 1));
        $this->assign('filter', $filter);

        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        }
        return $this->fetch('lst');
    }

    public function info(){
        if(input('id')){
            $id = input('id');

            $orders = Db::name('user_order')->alias('a')
                ->join('user b','a.uid = b.id')
                ->join('order_wuliu c','a.id = c.order_id','LEFT')
                ->field('a.*,b.user_name,b.email,c.ps_name,c.ps_num')
                ->where('a.id',$id)
                ->find();
            switch ($orders['status']){
                case 0:
                    $orders['zhuangtai'] = '待支付';
                    break;
                case 1:
                    $orders['zhuangtai'] = '待发货';
                    break;
                case 2:
                    $orders['zhuangtai'] = '待收货';
                    break;
                case 3:
                    $orders['zhuangtai'] = '已完成';
                    break;
                case 4:
                    $orders['zhuangtai'] = '已取消';
                    break;
            }

            if ($orders['zf_type'] == 1){
                $orders['zf_type'] = '余额支付';
            }else{
                $orders['zf_type'] = '';
            }

            $orders['pay_time'] = empty($orders['pay_time']) ? '' : date('Y-m-d H:i:s');
            $orders['fh_time'] = empty($orders['fh_time']) ? '' : date('Y-m-d H:i:s');
            $orders['coll_time'] = empty($orders['coll_time']) ? '' : date('Y-m-d H:i:s');
            $orders['can_time'] = empty($orders['can_time']) ? '' : date('Y-m-d H:i:s');
            $orderService=new OrderService();
            //订单商品
            $order_goods = Db::name('user_order_goods')->where('order_id',$orders['id'])->select();
            foreach ($order_goods as $k => $v){
                $order_goods[$k]['dan_price'] = sprintf("%.2f", $v['price']*$v['goods_num']);
                $order_goods[$k] = $orderService->thumbUrlRow($order_goods[$k]);
            }

            //物流
            $logistics = Db::name('logistics')
                ->where('is_show',1)
                ->order(['sort'=>'asc','id'=>'asc'])
                ->select();

            $this->assign('logistics',$logistics);
            $this->assign('orders',$orders);
            $this->assign('order_goods',$order_goods);
            return $this->fetch();
        }else{
            $this->error('缺少订单信息');
        }
    }

    //发货
    public function send(){
        if(request()->isPost()){
            if(input('post.order_id')){
                $order_id = input('post.order_id');
                $orders = Db::name('user_order')->where('id',$order_id)->find();
                if($orders){
                    if($orders['status'] == 1){
                        // 启动事务
                        Db::startTrans();
                        try {
                            $zdsh_time = empty($order_config['order_confirm']) ? 7 : $order_config['order_confirm'];
                            $zdsh_time = time() + ($zdsh_time * 86400);

                            //更改订单状态
                            Db::name('user_order')->where('id',$order_id)->update([
                                'status'=>2,'fh_time'=>time(),'zdsh_time'=>$zdsh_time
                            ]);

                            //添加订单物流信息
                            Db::name('user_order_wuliu')->insert([
                                'ps_name'=>input('post.ps_name'),
                                'ps_num'=>input('post.ps_num'),
                                'order_id'=>$order_id,
                            ]);

                            // 提交事务
                            Db::commit();
                            $value = array('status'=>1,'mess'=>'发货成功');
                        } catch (\Exception $e) {
                            // 回滚事务
                            Db::rollback();
                            $value = array('status'=>0,'mess'=>'发货失败');
                        }
                    }else{
                        $value = array('status'=>0,'mess'=>'订单状态错误');
                    }
                }else{
                    $value = array('status'=>0,'mess'=>'找不到相关待发货订单，发货失败');
                }
            }else{
                $value = array('status'=>0,'mess'=>'缺少订单信息，发货失败');
            }
            return json($value);
        }
    }

    //编辑
    public function edit(){
        if(request()->isAjax()){
            $id = input('post.id');
            $status = input('post.status');
            Db::name('user_order')->where('id',$id)->update(['status'=>$status]);
            return json(['status'=>1, 'mess'=>'操作成功']);
        }else{
            $id = input('id');
            $order = Db::name('user_order')->where('id',$id)->find();
            $status = [
                ['status'=>0,'title'=>'待支付'],
                ['status'=>1,'title'=>'待发货'],
                ['status'=>2,'title'=>'待收货'],
                ['status'=>3,'title'=>'已完成'],
                ['status'=>4,'title'=>'已取消'],
                ['status'=>5,'title'=>'退货退款'],
                ['status'=>6,'title'=>'仅退款'],
            ];
            $this->assign('order',$order);
            $this->assign('status',$status);
            return $this->fetch();
        }
    }
}
