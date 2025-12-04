<?php
namespace app\shop\controller;
use app\Service\AfterSaleService;
use app\Service\OrderService;
use app\shop\controller\Common;
use think\Db;

class DistributeOrder extends Common{

    public function lst(){
        $shop_id = session('shopsh_id');

        $filter  = input('filter/d', 10, fn($val) => in_array($val, [1, 2, 3, 10]) ? (int) $val : 10);
        $keyword = input('keyword/s', '', fn($val) => trim($val));
        $start   = input('start/s', '');
        $end     = input('end/s', '');

        $where = [];
        $where_or = '';

        switch ($filter){
            // 已结算
            case 1:
                $where = ['a.is_commission' => 1];
                break;
            // 未结算
            case 2:
                $where    = ['a.state' => 1, 'a.is_commission' => 0];
                $where_or = "(a.shouhou = 0 and a.order_status <> 3) or (a.shouhou=1 and d.status=3)";
                break;
            // 无效
            case 3:
                $where_or = "a.state=0 or a.order_status=3 or (a.shouhou=1 and d.status<>3)";
                break;
            // 全部
            case 10:
                break;
        }

        if ($keyword !== '') {
            $where['a.ordernumber'] = ['like', "%{$keyword}%"];
        }

        if ($start !== '') {
            $where['a.addtime'][] = ['>=', strtotime($start.' 00:00:00')];
        }

        if ($end !== '') {
            $where['a.addtime'][] = ['<=', strtotime($end.' 23:59:59')];
        }

        $profit_rate = Db::name('shop_commission')->order('profit_rate desc')->value('profit_rate');
        $shop_id_invite = Db::name('shop_recommend')->where(['pid'=>$shop_id])->column('shop_id');
        //$shop_id_invite = Db::name('shops')->column('id');
        $list = Db::name('order')->alias('a')
            ->field('a.*,b.user_name,b.phone,c.shop_name')
            ->join('sp_member b', 'a.user_id = b.id', 'LEFT')
            ->join('sp_shops c', 'a.shop_id = c.id');

        if ($filter == 2 || $filter == 3) {
            $list = $list->join('sp_order_after_sale d', 'a.id = d.order_id', 'LEFT');
        }

        $list = $list->whereIn('a.shop_id', $shop_id_invite)
            ->where($where)
            ->where($where_or)
            ->order('a.addtime desc')
            ->paginate(25, false, ['query' => request()->param()])
            ->each(function ($item, $key) use ($profit_rate) {
                $after_sale = Db::name('order_after_sale')->where(['order_id' => $item['id']])->find();

                if ($item['is_commission'] == 1) {
                    $item['filter'] = 1;
                } elseif ($item['is_commission'] == 0 && $item['state'] == 1 && (($item['shouhou'] == 0 && $item['order_status'] != 3) || ($item['shouhou'] == 1 && in_array($after_sale['status'], [AfterSaleService::STATUS_CLOSED])))) {
                    $item['filter'] = 2;
                } else {
                    $item['filter'] = 3;
                }
                $item['profit_rate']   = $profit_rate;
                $item['profit_amount'] = $profit_rate * $item['total_price'];

                return $item;
            });

        $this->assign('filter', $filter);
        $this->assign('pnum', input('page/d', 1));
        $this->assign('page', $list->render());// 赋值分页输出
        $this->assign('list', $list);          // 赋值数据集

        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        }

        return $this->fetch('lst');
    }

    //订单详情
    public function info(){
        if(input('order_id')){
            $shop_id = session('shopsh_id');
            $order_id = input('order_id');
            $orders = Db::name('order')->alias('a')
                ->field('a.*,b.user_name,b.phone,e.order_number')
                ->join('sp_member b','a.user_id = b.id','LEFT')
                ->join('order_zong e','a.zong_id = e.id','LEFT')
                ->where('a.id',$order_id)
                ->find();
            $orderService = new OrderService();
            if($orders){
                if($orders['state'] == 0 && $orders['fh_status'] == 0 && $orders['order_status'] == 0){
                    $orders['zhuangtai'] = 1;
                }elseif($orders['state'] == 1 && $orders['fh_status'] == 0 && $orders['order_status'] == 0){
                    $orders['zhuangtai'] = 2;
                }elseif($orders['state'] == 1 && $orders['fh_status'] == 1 && $orders['order_status'] == 0){
                    $orders['zhuangtai'] = 3;
                }elseif($orders['state'] == 1 && $orders['fh_status'] == 1 && $orders['order_status'] == 1){
                    $orders['zhuangtai'] = 4;
                }elseif($orders['order_status'] == 3){
                    $orders['zhuangtai'] = 5;
                }

                $order_goodres = Db::name('order_goods')->where('order_id',$orders['id'])->select();
                foreach ($order_goodres as $k => $v){
                    $order_goodres[$k]['dan_price'] = sprintf("%.2f", $v['price']*$v['goods_num']);
                    //$order_goodres[$k]['thumb_url'] = url_format($order_goodres[$k]['thumb_url']);
                    $order_goodres[$k] = $orderService->thumbUrlRow($order_goodres[$k]);
                }

                $wulius = Db::name('order_wuliu')->where('order_id',$order_id)->find();


                $orders['user_name'] = mb_substr($orders['user_name'], 0, 1) . '***' . mb_substr($orders['user_name'], -1);
                $orders['phone']     = mb_substr($orders['phone'], 0, 1) . '******' . mb_substr($orders['phone'], -1);
                $orders['contacts']  = mb_substr($orders['contacts'], 0, 1) . '***' . mb_substr($orders['contacts'], -1);
                $orders['telephone'] = mb_substr($orders['telephone'], 0, 1) . '******' . mb_substr($orders['telephone'], -1);

                $this->assign('orders',$orders);
                $this->assign('order_goodres',$order_goodres);
                $this->assign('wulius',$wulius);
                return $this->fetch();
            }else{
                $this->error('订单信息错误');
            }
        }else{
            $this->error('缺少订单信息');
        }
    }

    //自营订单发货
    public function self_send(){
        if(request()->isAjax()){
            $id = input('post.order_id');
            $ps_name = input('post.ps_name');
            $ps_num = input('post.ps_num');

            // 启动事务
            Db::startTrans();
            try {
                //更新订单信息
                Db::name('order')->where('id',$id)->update(['fh_status'=>1,'fh_time'=>time()]);
                //增加订单物流
                Db::name('order_wuliu')->insert([
                    'ps_name'=>$ps_name,
                    'ps_num'=>$ps_num,
                    'order_id'=>$id,
                ]);
                // 提交事务
                Db::commit();
                return json(['status' => 1, 'mess' => '成功']);
            } catch (\Exception $e) {
                // 回滚事务
                Db::rollback();
                return json(['status' => 0, 'mess' => '失败']);
            }
        }else{
            //物流公司
            $logistics = Db::name('logistics')->order('sort','asc')->select();
            $order_id = input('id');
            $this->assign('logistics',$logistics);
            $this->assign('order_id',$order_id);
            return $this->fetch();
        }
    }

}
