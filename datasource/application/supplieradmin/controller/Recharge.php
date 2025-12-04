<?php

namespace app\supplieradmin\controller;

use app\Service\MailService;
use app\Service\SupplierAmountService;
use think\Db;

class Recharge extends Common{

    public function lst()
    {

        $filter  = input('filter/d', 10, fn($v) => in_array($v, [1, 2, 3]) ? (int)$v : 10);
        $keyword = input('keyword/s', '', 'trim');

        $query = Db::name('user_recharge')->alias('a')
            ->join('user b', 'a.uid=b.id')
            ->field('a.*,b.email')
            ->where('a.type', 1)
            ->order('a.add_time', 'desc');

        if ($filter !== 10) {
            $query->where('a.examine', $filter - 1);
        }

        if ($keyword !== '') {
            $query->where('a.order_number', 'like', "%{$keyword}%");
        }

        $list = $query->paginate(self::DEFAULT_PAGE_SIZE, false, ['query'=>input()]);

        $this->assign('list', $list);
        $this->assign('page', $list->render());
        $this->assign('pnum', input('page/d', 1));
        $this->assign('filter', $filter);
        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        }
        return $this->fetch('lst');
    }

    //审核,详情
    public function checked(){
        if(request()->isPost()){
            if(input('post.id')){
                if(input('post.checked') && in_array(input('post.checked'), array(1,2))){
                    $id = input('post.id');
                    $checked = input('post.checked');
                    $reason = input('post.reason');
                    $info = Db::name('user_recharge')->where(['id'=>$id,'examine'=>0])->find();
                    if($info){
                        $user = Db::name('user')->where('id',$info['uid'])->find();
                        // 启动事务
                        Db::startTrans();
                        try {
                            //更改充值订单审核状态
                            Db::name('user_recharge')
                                ->where('id',$info['id'])
                                ->update([
                                    'examine'=>$checked,
                                    'examine_time'=>time(),
                                    'reason'=>empty($reason) ? '' : $reason,
                                ]);

                            if ($checked == 1){
                                //审核通过,增加用户余额
                                Db::name('user')
                                    ->where('id',$info['uid'])
                                    ->setInc('balance',$info['total_price']);

                                //增加用户余额记录
                                Db::name('user_balance')->insert([
                                    'uid'=>$info['uid'],
                                    'amount'=>$info['total_price'],
                                    'old_balance'=>$user['balance'],
                                    'new_balance'=>$user['balance'] + $info['total_price'],
                                    'status'=>1,
                                    'type'=>3,
                                    'table'=>'user_recharge',
                                    'table_id'=>$id,
                                    'create_time'=>time(),
                                ]);
                                SupplierAmountService::storeAmountLog($info['total_price'], '用户离线充值', $info['uid'], 'recharge');
                                // 提交事务
                                Db::commit();
                                //发送邮件
                                MailService::rechargeSuccess($info['uid'], $info['total_price'], $info['add_time']);
                            }else{
                                // 提交事务
                                Db::commit();
                                //发送邮件
                                MailService::rechargeFail($info['uid'], $info['total_price'], $info['add_time'], $reason);
                            }
                            ys_admin_logs('审核通过线下充值余额申请','user_recharge',$id);
                            $value = array('status'=>1,'mess'=>'设置成功');
                        } catch (\Exception $e) {
                            logger.info($e->getTraceAsString());
                            // 回滚事务
                            Db::rollback();
                            $value = array('status'=>0,'mess'=>'设置失败');
                        }
                    }else{
                        $value = array('status'=>0,'mess'=>'参数错误，设置失败');
                    }
                }else{
                    $value = array('status'=>0,'mess'=>'参数错误，设置失败');
                }
            }else{
                $value = array('status'=>0,'mess'=>'参数错误，设置失败');
            }
            return json($value);
        }else{
            $id = input('id');
            $info = Db::name('user_recharge')->alias('a')
                ->join('user b','a.uid=b.id')
                ->field('a.*,b.phone,b.user_name')
                ->where('a.id',$id)
                ->find();

            $this->assign('info',$info);
            return $this->fetch();
        }
    }
}