<?php

namespace app\supplieradmin\controller;

use app\Service\LockService;
use app\Service\SupplierAmountService;
use app\supplierapi\model\UserWithdraw;
use think\Db;

class Withdraw extends Common{

    public function lst()
    {
        $card_number   = input('card_number/s', '', 'trim');
        $starttime = input('starttime/s', '');
        $endtime   = input('endtime/s', '');

        $query = Db::name('user_withdraw')->alias('a')
            ->join('user b', 'a.uid=b.id')
            ->field('a.*,b.email,b.user_name')
            ->order('a.id', 'desc');

        $status = UserWithdraw::CHECKED_STATUS;

        if (input('checked') != '') {
            $query->where('a.checked', '=', input('checked'));
        }

        if ($card_number !== '') {
            $query->where('a.card_number', '=', $card_number);
        }

        if ($starttime !== '') {
            $query->where('a.create_time', '>=', (new \DateTimeImmutable($starttime))->setTime(0, 0, 0)->getTimestamp());
        }

        if ($endtime !== '') {
            $query->where('a.create_time', '<=', (new \DateTimeImmutable($endtime))->setTime(23, 59, 59)->getTimestamp());
        }

        $list = $query->paginate(self::DEFAULT_PAGE_SIZE, false, ['query' => request()->param()]);

        $this->assign('list', $list);
        $this->assign('page', $list->render());
        $this->assign('pnum', input('page/d', 1));
        $this->assign('status', $status);
        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        }
        return $this->fetch('lst');
    }

    public function info(){
        if(input('id')){
            $id = input('id');
            $txs = Db::name('user_withdraw')->alias('a')
                ->field('a.*,b.user_name,b.email,b.balance')
                ->join('user b','a.uid = b.id')
                ->where('a.id',$id)
                ->find();
            if($txs){
                $this->assign('txs',$txs);
                return $this->fetch();
            }else{
                $this->error('参数错误');
            }
        }else{
            $this->error('缺少参数');
        }
    }

    public function checked(){
        if(request()->isPost()){
            if(input('post.id')){
                $lock_key = 'bbcb:withdraw:checked:' . input('post.id');
                LockService::checkLock($lock_key, 3);

                if(input('post.checked') !== null && in_array(input('post.checked'), array(1,2,0))){
                    $checked = input('post.checked');
                    $remarks = input('reason/s', '', 'trim');
                    $info = Db::name('user_withdraw')->where('id',input('post.id'))->find();
                    if ($checked != 0 && $info['checked'] != 0) {
                        return json(['status'=>0, 'mess'=>'参数错误，设置失败']);
                    }

                    // 启动事务
                    Db::startTrans();
                    try {
                        if ($checked == 2){//审核不通过,退回余额
                            if ($remarks == ''){
                                return json(['status'=>0, 'mess'=>'请填写拒绝原因']);
                            }
                            $user = Db::name('user')->where('id',$info['uid'])->find();
                            Db::name('user')->where('id',$info['uid'])->setInc('balance',$info['amount']);
                            //添加记录
                            Db::name('user_balance')->insert([
                                'uid'         => $info['uid'],
                                'amount'      => $info['amount'],
                                'old_balance' => $user['balance'],
                                'new_balance' => $user['balance'] + $info['amount'],
                                'status'      => 1,
                                'type'        => 5,
                                'table'       => 'user_withdraw',
                                'table_id'    => $info['id'],
                                'create_time' => time(),
                            ]);
                        }
                        if ($checked == 1){
                            SupplierAmountService::storeAmountLog(-$info['amount'], '提现审核通过', $info['uid'], 'withdraw');
                        }
                        //更改审核状态
                        Db::name('user_withdraw')->where('id',$info['id'])->update(['checked'=>$checked, 'remarks' => $remarks]);
                        // 提交事务
                        Db::commit();
                        ys_admin_logs('审核提现申请','user_withdraw',input('post.id'));
                        $value = array('status'=>1, 'mess'=>'设置成功');
                    } catch (\Exception $e) {
                        // 回滚事务
                        Db::rollback();
                        $value = array('status'=>0, 'mess'=>'设置失败');
                    }
                }else{
                    $value = array('status'=>0, 'mess'=>'参数错误，设置失败');
                }
            }else{
                $value = array('status'=>0, 'mess'=>'参数错误，设置失败');
            }
            return json($value);
        }else{
            if(input('id')){
                $id = input('id');
                $txs = Db::name('user_withdraw')->alias('a')
                    ->join('user b','a.uid = b.id')
                    ->field('a.*,b.user_name,b.email,b.balance')
                    ->where('a.id',$id)
                    ->find();
                if($txs && $txs['checked'] == 0 && $txs['complete'] == 0){
                    $this->assign('pnum',input('page'));
                    $this->assign('filter',input('filter'));
                    $this->assign('txs',$txs);
                    return $this->fetch();
                }else{
                    $this->error('参数错误');
                }
            }else{
                $this->error('缺少参数');
            }
        }
    }

    public function dakuan(){
        if(request()->isPost()){
            if(input('post.id')){
                if(input('post.complete') && in_array(input('post.complete'), array(1,2))){
                    $complete = input('post.complete');
                    $info = Db::name('user_withdraw')->where('id',input('post.id'))->find();
                    $user = Db::name('user')->where('id',$info['uid'])->find();

                    // 启动事务
                    Db::startTrans();
                    try {
                        if ($complete == 1){
                            //打款通过,添加用户余额变更记录
                            Db::name('user_balance')->insert([
                                'uid'=>$user['id'],
                                'amount'=>$info['amount'],
                                'old_balance'=>$user['balance'],
                                'new_balance'=>$user['balance'] - $info['amount'],
                                'status'=>2,
                                'type'=>5,
                                'table'=>'user_withdraw',
                                'table_id'=>$info['id'],
                                'create_time'=>time(),
                            ]);
                            $update = ['complete'=>$complete,'wtime'=>time()];
                        }else{
                            //打款不通过,退回余额
                            Db::name('user')->where('id',$info['uid'])->setInc('balance',$info['amount']);
                            $update = ['complete'=>$complete,'remarks'=>input('post.remarks')];
                        }
                        //更改审核状态
                        Db::name('user_withdraw')->where('id',$info['id'])->update($update);

                        // 提交事务
                        Db::commit();
                        ys_admin_logs('审核提现申请','user_withdraw',input('post.id'));
                        $value = array('status'=>1, 'mess'=>'设置成功');
                    } catch (\Exception $e) {
                        // 回滚事务
                        Db::rollback();
                        $value = array('status'=>0, 'mess'=>'设置失败');
                    }
                }else{
                    $value = array('status'=>0, 'mess'=>'参数错误，设置失败');
                }
            }else{
                $value = array('status'=>0, 'mess'=>'参数错误，设置失败');
            }
            return json($value);
        }else{
            if(input('id')){
                $id = input('id');
                $txs = Db::name('user_withdraw')->alias('a')
                    ->join('user b','a.uid = b.id')
                    ->field('a.*,b.user_name,b.email,b.balance')
                    ->where('a.id',$id)
                    ->find();
                if($txs && $txs['checked'] == 1 && $txs['complete'] == 0){
                    $this->assign('pnum',input('page'));
                    $this->assign('filter',input('filter'));
                    $this->assign('txs',$txs);
                    return $this->fetch();
                }else{
                    $this->error('参数错误');
                }
            }else{
                $this->error('缺少参数');
            }
        }
    }

    public function storeNote()
    {
        $id = input('post.id');
        $note = input('post.note');

        if (empty($id) || empty($note)) {
            return json(['status' => 0, 'mess' => '参数错误']);
        }
        Db::name('user_withdraw')->where('id', $id)->update(['note' => $note]);
        return json(['status' => 1, 'mess' => '设置成功']);
    }
}