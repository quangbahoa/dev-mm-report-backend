<?php

namespace app\admin\controller;

use think\Db;

class Commission extends Common{

    //列表
    public function lst(){
        $where = [];
        $filter = input('filter');
        if(!$filter || !in_array($filter, array(1,2,3,10))){
            $filter = 10;
        }
        if ($filter < 10){
            $where['a.check'] = $filter - 1;
        }
        $keyword = input('keyword') ? input('keyword') : '';
        if (!empty($keyword)){
            $where['b.shop_name'] = ['like','%' . $keyword . '%'];
        }

        $list = Db::name('commission_shop')->alias('a')
            ->join('shops b','a.shop_id=b.id')
            ->field('a.date,a.shop_id,b.shop_name,sum(a.total_price) as total_price,sum(total_order_amount) as total_order_amount,a.order_deal_rate,a.profit_rate')
            ->where($where)
            ->group('a.shop_id,a.date')
            ->order(['a.date'=>'desc','a.shop_id'=>'desc'])
            ->paginate(20);
        $page = $list->render();

        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }
        $this->assign('filter',$filter);
        $this->assign('pnum',$pnum);
        $this->assign('keyword',$keyword);
        $this->assign('page',$page);// 赋值分页输出
        $this->assign('list',$list);// 赋值数据集
        if(request()->isAjax()){
            return $this->fetch('ajaxpage');
        }else{
            return $this->fetch('lst');
        }
    }

    //审核
    public function checked(){
        if(request()->isPost()){
            if(input('post.id')){
                if(input('post.checked') && in_array(input('post.checked'), array(1,2))){
                    $id = input('post.id');
                    $checked = input('post.checked');
                    $info = Db::name('commission_log')->where(['id'=>$id,'check'=>0])->find();
                    if($info){
                        // 启动事务
                        Db::startTrans();
                        try {
                            if($checked == 1){
                                //更改佣金记录状态
                                Db::name('commission_log')->where('id',$id)->update(['check'=>1]);
                                Db::name('commission_date')->where('cid',$id)->update(['check'=>1]);

                                $shop_wallet = Db::name('shop_wallet')->where('shop_id',$info['shop_id'])->find();

                                //增加商家佣金
                                Db::name('shop_wallet')->where('id',$shop_wallet['id'])->update([
                                        'total_balance'=>$shop_wallet['total_balance'] + $info['total_price'],
                                        'total_commission'=>$shop_wallet['total_commission'] + $info['total_price'],
                                    ]);

                                //添加商家余额变更记录
                                Db::name('shop_detail')->insert([
                                    'de_type'=>1,
                                    'sr_type'=>2,
                                    'price'=>$info['total_price'],
                                    'table'=>'commission_log',
                                    'table_id'=>$info['id'],
                                    'shop_id'=>$info['shop_id'],
                                    'wat_id'=>$shop_wallet['id'],
                                    'before_price'=>$shop_wallet['total_balance'],
                                    'now_price'=>$shop_wallet['total_balance'] + $info['total_price'],
                                    'time'=>time(),
                                ]);
                            }elseif($checked == 2){
                                if(input('post.remarks')){
                                    $remarks = input('post.remarks');
                                    //更改佣金记录状态
                                    Db::name('commission_log')
                                        ->where('id',$id)
                                        ->update(['check'=>2,'refuse'=>$remarks]);
                                    Db::name('commission_date')
                                        ->where('cid',$id)
                                        ->update(['check'=>2]);
                                }else{
                                    return json(['status'=>0,'mess'=>'请填写失败原因']);
                                }
                            }

                            // 提交事务
                            Db::commit();
                            return json(['status'=>1,'mess'=>'设置成功']);
                        } catch (\Exception $e) {
                            // 回滚事务
                            Db::rollback();
                            return json(['status'=>0,'mess'=>'设置失败']);
                        }
                    }else{
                        return json(['status'=>0,'mess'=>'参数错误，设置失败']);
                    }
                }else{
                    return json(['status'=>0,'mess'=>'参数错误，设置失败']);
                }
            }else{
                return json(['status'=>0,'mess'=>'参数错误，设置失败']);
            }

        }else{
            $id = input('id');
            $info = Db::name('commission_log')->alias('a')
                ->join('shops b','a.shop_id = b.id')
                ->field('a.*,b.shop_name')
                ->where('a.id',$id)
                ->find();

            $this->assign('info',$info);
            return $this->fetch();
        }
    }

    //详情
    public function detail(){
        $shop_id = input('shop_id');
        $date = input('date');
        if (empty($shop_id)){
            return json(['status'=>0,'mess'=>'参数错误']);
        }

        $list = Db::name('commission_shop')->alias('a')
            ->join('shops c','c.id=b.shop_id')
            ->field('a.price,c.shop_name')
            ->where('a.shop_id',$shop_id)
            ->order('a.id','desc')
            ->paginate(20);
        $page = $list->render();
        if (input('page')) {
            $pnum = input('page');
        } else {
            $pnum = 1;
        }
        $this->assign('list', $list);
        $this->assign('page', $page);
        $this->assign('pnum', $pnum);

        if(request()->isAjax()){
            return $this->fetch('commission/detail/ajaxpage');
        }else{
            return $this->fetch('commission/detail/lst');
        }
    }

    public function commission_log(){
        $shop_id = input('shop_id');
        $from_shop_id = input('from_shop_id');
        $where = [];
        if($shop_id){
            $where['a.shop_id'] = $shop_id;
        }
        if($from_shop_id){
            $where['a.from_shop_id'] = $from_shop_id;
        }
        $date = input('date');
        if($date){
            $where['a.date'] = $date;
        }
        $list = Db::name('commission_shop_log')->alias('a')
            ->join('order b','a.order_id = b.id','LEFT')
            ->join('shops c','a.from_shop_id = c.id','LEFT')
            ->field('a.*,c.shop_name,b.ordernumber')
            ->where($where)
            ->order('a.addtime','desc')
            ->paginate(25);
        $page = $list->render();

        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }

        $this->assign(array(
            'list'=>$list,
            'page'=>$page,
            'pnum'=>$pnum,
        ));
        if(request()->isAjax()){
            return $this->fetch('commission/commission_log/ajaxpage');
        }else{
            return $this->fetch('commission/commission_log/lst');
        }
    }

    public function commission_shop(){
        $where = [];
        $shop_id = input('shop_id');
        if($shop_id){
            $where['a.shop_id'] = $shop_id;
        }
        $date = input('date');
        if($date){
            $where['a.date'] = $date;
        }

        $list = Db::name('commission_shop')->alias('a')
            ->join('shops c','a.from_shop_id = c.id','LEFT')
            ->field('a.*,c.shop_name')
            ->where($where)
            ->order('a.addtime','desc')
            ->paginate(25);
        $page = $list->render();

        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }

        $this->assign(array(
            'list'=>$list,
            'page'=>$page,
            'pnum'=>$pnum,
        ));
        if(request()->isAjax()){
            return $this->fetch('commission/commission_shop/ajaxpage');
        }else{
            return $this->fetch('commission/commission_shop/lst');
        }
    }
}