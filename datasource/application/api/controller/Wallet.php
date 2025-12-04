<?php

namespace app\api\controller;

use think\Db;
use app\api\model\Wallet as WalletModel;
use app\api\model\BankCard;
use app\api\model\Member;
use app\api\model\MemberCoupon;

class  Wallet extends Common
{
    protected $types = [
        1 => '分销佣金',
        2 => '商品退款',
        3 => '商品消费',
        4 => '余额提现',
        5 => '系统操作',
        6 => '提现驳回',
        7 => '打款失败',
    ];
    /**
     * 钱包页面
     * @return void
     */
    public function index(){
        $tokenRes = $this->checkToken();
        if($tokenRes['status'] == 400){
            datamsg(400,$tokenRes['mess'],$tokenRes['data']);
        }else{
            $userId = $tokenRes['user_id'];
        }
        $wallet['balance'] = Db::name('member')->where(['id'=>$userId])->value('balance');
        $bankcardModel = new Bankcard();
        $wallet['bankcard_count'] = $bankcardModel->getBackCardCount($userId);
        $wallet['record_list'] = Db::name('balance_record')->where(['uid'=>$userId])->order('id desc')->limit(10)->select();
        //1:佣金;2:退款;3:消费;4:提现

        foreach ($wallet['record_list'] as &$item){
            $item['type_label'] = $this->types[$item['type']];
        }
        if($wallet){
            datamsg(200,'获取成功',$wallet);
        }else{
            datamsg(400,'获取失败',array('status'=>400));
        }
    }

    /**
     * 收支明细
     * @param $page，页码
     * @param $type，类型：0全部，1支出，2收入
     * @param $start_time，开始时间
     * @param $end_time，结束时间
     * @return void
     * @throws \think\exception\DbException
     */
    public function getRecordList(){
        $tokenRes = $this->checkToken();
        if($tokenRes['status'] == 400){
            datamsg(400,$tokenRes['mess'],$tokenRes['data']);
        }else{
            $userId = $tokenRes['user_id'];
        }
        $page = input('post.page',1);
        $type = input('post.type',1);
        $start_time = input('post.start_time') == null ? '' : strtotime(input('post.start_time'));
        $end_time = input('post.end_time') == null ? '' : strtotime(input('post.end_time'));

        if($type==1){
            $where = "old_balance > new_balance";
        }elseif($type==2){
            $where = "old_balance < new_balance";
        }else{
            $where = "";
        }

        if($start_time && $end_time){
            $where_time = "create_time >= $start_time and create_time <= $end_time";
        }elseif ($start_time && !$end_time){
            $where_time = "create_time >= $start_time";
        }elseif (!$start_time && $end_time){
            $where_time = "create_time <= $end_time";
        }else{
            $where_time = "";
        }

        $size = 15;
        $list = Db::name('balance_record')
            ->where(['uid'=>$userId])
            ->where($where)
            ->where($where_time)
            ->order('create_time desc')
            ->paginate(['page'=>$page,'list_rows'=>$size])
            ->each(function ($v) use ($userId){
                $v['content'] = '';
                $v['remarks'] = '';
                $v['type_label'] = $this->types[$v['type']];
                $v['time'] = $v['create_time'];
                $v['create_time'] = date('Y-m-d H:i:s',$v['create_time']);
                //不懂为啥这么写，先注释
//                if(in_array($v['type'],[1,2])){
//                    $v['status'] = 1;
//                }else{
//                    $v['status'] = 2;
//                }
                $v['order_number'] = '';
                if($v['table']&&$v['table_id']){
                    $tableInfo = Db::name($v['table'])->where(['id'=>$v['table_id']])->find();
                    if($v['table']=='order_zong'){
                        $v['order_number'] = $tableInfo['order_number'];
                    }
                    if($v['table']=='order_after_sale'){
                        $v['order_number'] = $tableInfo['as_order_no'];
                    }
                    if($v['table']=='withdraw'){
                        $v['order_number'] = $tableInfo['tx_number'];
                    }
                    if($v['table']=='order'){
                        $v['order_number'] = $tableInfo['ordernumber'];
                    }
                }
                return $v;
            });
        datamsg(200,'获取成功',$list);
    }

    public function info(){
        $tokenRes = $this->checkToken();
        if($tokenRes['status'] == 400){
            datamsg(400,$tokenRes['mess'],$tokenRes['data']);
        }
        $userId = $tokenRes['user_id'];
        $id = input('post.id');
        $info = Db::name('balance_record')->where(['uid'=>$userId,'id'=>$id])->find();
        $info['type_label'] = lang($this->types[$info['type']]);
        $info['time'] = $info['create_time'];
        $info['create_time'] = date('Y-m-d H:i:s',$info['create_time']);
        $info['order_number'] = '';
        if ($info['table'] && $info['table_id']) {
            $tableInfo = Db::name($info['table'])->where(['id' => $info['table_id']])->find();
            if ($info['table'] == 'order_zong') {
                $info['order_number'] = $tableInfo['order_number'];
            }
            if ($info['table'] == 'order_after_sale') {
                $info['order_number'] = $tableInfo['as_order_no'];
            }
            if ($info['table'] == 'withdraw') {
                $info['order_number'] = $tableInfo['tx_number'];
            }
            if ($info['table'] == 'order') {
                $info['order_number'] = $tableInfo['ordernumber'];
            }
//            $info['order'] = $tableInfo;
        }
        datamsg(200,'获取成功',$info);
    }

    // 钱包页面
    public function getWalletMoney(){
        $tokenRes = $this->checkToken();
        if($tokenRes['status'] == 400){
            datamsg(400,$tokenRes['mess']);
        }else{
            $userId = $tokenRes['user_id'];
        }
        $walletModel = new WalletModel();
        $wallet = $walletModel->getUserMoney($userId);

        $currencyCode = input('get.currency');
        $plugins=db('plugin')->where('name','Currency')->find();
        if(!empty($currencyCode) && !empty($plugins)){
            $currency = db('currency')->where('currency_code',$currencyCode)->value('currency_exchange');
            $wallet = round($wallet * $currency,2);
        }

        if($wallet){
            datamsg(200,'获取成功',$wallet);
        }else{
            datamsg(400,'获取失败',array('status'=>400));
        }
    }

    //退款明细
    public function getRefundList(){
        $tokenRes = $this->checkToken();
        if($tokenRes['status'] == 400){
            datamsg(400,$tokenRes['mess']);
        }else{
            $userId = $tokenRes['user_id'];
        }

    }
}
