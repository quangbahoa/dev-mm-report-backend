<?php
namespace app\api\controller;
use app\internal\model\Exceptions\WithdrawMemberExceedsMonthlyLimitException;
use app\internal\model\Exceptions\WithdrawMinimumAmountException;
use app\Service\Exceptions\MemberInsufficientBalanceException;
use app\Service\LockService;
use app\Service\MemberBalanceService;
use app\Service\WithdrawService;
use think\Db;
use app\api\model\Member as MemberModel;
use app\api\model\BankCard as BankCardModel;
use think\exception\DbException;
use think\Log;
use function app\internal\moneyCurrency;
use function app\internal\moneyFormatAmount;

class Withdraw extends Common{

    /**
     * 提现获取钱包及银行卡信息
     * @return void
     */
    public function index(){
	    $tokenRes = $this->checkToken();
	    if ($tokenRes['status'] == 400) {
		    datamsg(400, $tokenRes['mess'], $tokenRes['data']);
	    }
        $userId = $tokenRes['user_id'];

	    $data['type'] = input('post.type');
	    $validate = $this->validate($data,'Withdraw.get_withdraw_info');
	    if($validate !== true){
	        datamsg(400,$validate);
        }

        $bankCardModel = new BankCardModel();
        $withdrawInfo['bank_card'] = $bankCardModel->getBankCardList($userId);
        foreach ($withdrawInfo['bank_card'] as &$item){
            $item['card_number'] = format_bankcard_no($item['card_number']);
        }
        if(!$withdrawInfo['bank_card']) {
            datamsg(400, '请先绑定银行卡');
        }

        $webconfig   = $this->webconfig;
	    switch ($data['type']){
            case 1:
                $withdrawInfo['type_name'] = lang('余额提现');
                $withdrawInfo['min_money']  = intval($webconfig['balance_withdraw_min_money']);
                $withdrawInfo['max_number']= intval($webconfig['balance_withdraw_max_number']);
                $withdrawInfo['max_money'] = Db::name('member')->where(['id'=>$userId])->value('balance');
                if(!$withdrawInfo['max_money']){
                    datamsg(400, '获取信息失败');
                }
                break;
        }

        $memberModel = new MemberModel();
	    $payPwd = $memberModel->where('id',$userId)->value('paypwd');
	    if(empty($payPwd)){
            $withdrawInfo['paypwd'] = 0;
        }else{
            $withdrawInfo['paypwd'] = 1;
        }

	    datamsg(200, '获取信息成功', array('withdraw_info' => $withdrawInfo));
    }


    /**
     * 余额提现
     * @param $type，类型：默认为1，余额提现
     * @param $card_id，银行卡id
     * @param $amount，提现金额
     * @param $paypwd，提现密码
     * @return void
     * @throws DbException
     */
    public function doWithdraw(){
	    $tokenRes = $this->checkToken();
	    if ($tokenRes['status'] == 400) {
		    datamsg(400, $tokenRes['mess'], $tokenRes['data']);
	    }

        $userId = (int)$tokenRes['user_id'];

        //请求锁
        LockService::checkLock("Withdraw:doWithdraw:{$userId}", 3);

	    $data = input('post.');
	    $bankCardModel = new BankCardModel();
        $bankCard = $bankCardModel->getBankCardInfo($userId, $data['card_id']);
        if (!$bankCard) {
            datamsg(400, '提现银行卡信息错误');
        }

        $data['card_number'] = $bankCard['card_number'];
        $data['zs_name']     = $bankCard['name'];
        $data['bank_name']   = $bankCard['bank_name'];
        $data['user_id']     = $userId;

	    $validate = $this->validate($data,'Withdraw.do_withdraw');
	    if($validate !== true){
	        datamsg(400,$validate);
        }
        unset($validate);

        $member = MemberModel::fetchByID($userId);
        // 验证支付密码
        (function () use ($member, $data) {
            if (!$member->hasPayPassword()) {
                datamsg(400, '请先设置支付密码');
            }

            if (!$member->checkPayPassword($data['paypwd'])) {
                datamsg(400, '支付密码错误');
            }
        })();

        db()->startTrans();
        try {
            // 提价记录
            $withdraw = WithdrawService::withdraw($member->id, (float)$data['amount'], (int)$data['card_id']);
            // 扣除余额
            MemberBalanceService::withdraw($member->id, $withdraw->id, (float)$data['amount']);
            db()->commit();
        }  catch (WithdrawMemberExceedsMonthlyLimitException $e) {
            datamsg(400,'已达到每月最大提现次数，提现失败');
        } catch (WithdrawMinimumAmountException $e) {
            datamsg(400,lang('最小提现金额为：'). moneyCurrency()->symbol() . moneyFormatAmount($e->minAmount(), 2));
        } catch (MemberInsufficientBalanceException $e) {
            datamsg(400, lang('余额不足，最大可提现余额为：') . moneyCurrency()->symbol() . moneyFormatAmount($e->balance(), 2));
        } catch (\Exception $e) {
            db()->rollback();
            Log::notice($e->getTraceAsString());
            datamsg(400, '申请提现失败，请重试');
        }
        $withdraw = Db::name('withdraw')->where('id', $withdraw->id)->find();
        datamsg(200, '提现申请成功，我们将尽快处理', $withdraw);
    }

    /**
     * 获取提现列表
     * @param $page，页码
     * @param $filter，类别：0全部，1待审核，2待打款，3已完成，4打款失败，5审核未通过
     * @param $start_time，开始时间
     * @param $end_time，结束时间
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function getWithdrawList(){
	    $tokenRes = $this->checkToken();
	    if ($tokenRes['status'] == 400) {
		    datamsg(400, $tokenRes['mess'], $tokenRes['data']);
	    }
        $userId = $tokenRes['user_id'];
	    if(!input('post.page') && !preg_match("/^\\+?[1-9][0-9]*$/", input('post.page'))) {
	        datamsg(400, '缺少页数', array('status'=>400));
	    }
        $perpage = 10;
        $filter = input('post.filter',0);
        $start_time = input('post.start_time');
        $end_time = input('post.end_time');
        switch ($filter){
            case 1:
                $where['checked'] = 0;
                $where['complete'] = 0;
                break;
            case 2:
                $where['checked'] = 1;
                $where['complete'] = 0;
                break;
            case 3:
                $where['checked'] = 1;
                $where['complete'] = 1;
                break;
            case 4:
                $where['checked'] = 1;
                $where['complete'] = 2;
                break;
            case 5:
                $where['checked'] = 2;
                $where['complete'] = 0;
                break;
            default :
                $where = [];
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
        $txmxres = Db::name('withdraw')
            ->where('user_id',$userId)
            ->where($where)
            ->where($where_time)
            ->order('id desc')
            ->field('id,type,amount,create_time,checked,complete,bank_name,card_number')
            ->paginate(['page'=>input('post.page'),'list_rows'=>$perpage])
            ->each(function ($v){
                $v['type_name'] = lang(get_withdraw_type_name($v['type']));
                $v['card_number'] = format_bankcard_no($v['card_number']);
                $v['create_time_date'] = date('Y-m-d H:i:s',$v['create_time']);
                if($v['checked']==0 && $v['complete']==0){
                    $v['filter'] = 1;
                    $v['filter_label'] = lang('待审核');
                }
                if($v['checked']==1 && $v['complete']==0){
                    $v['filter'] = 2;
                    $v['filter_label'] = lang('待打款');
                }
                if($v['checked']==1 && $v['complete']==1){
                    $v['filter'] = 3;
                    $v['filter_label'] = lang('已完成');
                }
                if($v['checked']==1 && $v['complete']==2){
                    $v['filter'] = 4;
                    $v['filter_label'] = lang('打款失败');
                }
                if($v['checked']==2 && $v['complete']==0){
                    $v['filter'] = 5;
                    $v['filter_label'] = lang('审核未通过');
                }
                return $v;
            });
	    datamsg(200, '获取提现记录成功', $txmxres);
    }

    /**
     * 获取提现明细
     * @tx_id，提现ID
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function txinfo(){
	    $tokenRes = $this->checkToken();
	    if ($tokenRes['status'] == 400) {
		    datamsg(400, $tokenRes['mess'], $tokenRes['data']);
	    } else {
		    $userId = $tokenRes['user_id'];
	    }
        if(!input('post.tx_id')){
	        datamsg(400, '缺少提现记录参数', array('status'=>400));
        }
	    $tx_id = input('post.tx_id');
	    $txs = Db::name('withdraw')
            ->where('id',$tx_id)
            ->where('user_id',$userId)
            ->find();
	    if(!$txs){
	        datamsg(400, '找不到相关提现记录', array('status'=>400));
	    }
	    $txs['create_time_date'] = date('Y-m-d H:i:s',$txs['create_time']);
	    $txs['card_number'] = format_bankcard_no($txs['card_number']);
        if($txs['wtime']) $txs['wtime_date'] = date('Y-m-d H:i:s',$txs['wtime']);
        if($txs['checked']==0 && $txs['complete']==0){
            $txs['filter'] = 1;
            $txs['filter_label'] = lang('待审核');
        }
        if($txs['checked']==1 && $txs['complete']==0){
            $txs['filter'] = 2;
            $txs['filter_label'] = lang('待打款');
        }
        if($txs['checked']==1 && $txs['complete']==1){
            $txs['filter'] = 3;
            $txs['filter_label'] = lang('已完成');
        }
        if($txs['checked']==1 && $txs['complete']==2){
            $txs['filter'] = 4;
            $txs['filter_label'] = lang('打款失败');
        }
        if($txs['checked']==2 && $txs['complete']==0){
            $txs['filter'] = 5;
            $txs['filter_label'] = lang('审核未通过');
        }
	    datamsg(200, '获取提现记录成功', $txs);
    }

}
