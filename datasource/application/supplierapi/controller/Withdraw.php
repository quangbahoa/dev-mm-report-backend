<?php

namespace app\supplierapi\controller;

use app\common\model\SmsCode as SmsCodeModel;
use app\Service\BankCardService;
use app\Service\LockService;
use app\supplierapi\model\UserWithdraw;
use think\Db;

class Withdraw extends Common
{
    public function create()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }
        $user_id     = $tokenRes['supplier_id'];
        $card_number = trim(input('post.card_number'));
        if (input('post.payment_proof') == null) {
            datamsg(400, '请上传支付凭证');
        }
        if (input('post.id_card_photo') == null) {
            datamsg(400, '请上传身份证照片');
        }
        if (input('post.self_photo') == null) {
            datamsg(400, '请上传本人照片');
        }
        $lock_key = 'bbcb:withdraw:create:' . $user_id;
        LockService::checkLock($lock_key, 5);

        $user   = Db::name('user')->where('id', $user_id)->find();
        $amount = $user['balance'];
        if ($user['paypwd'] == '') {
            datamsg(400, '请先设置支付密码');
        }
        if ($user['paypwd'] != pwdEncrypt(input('post.paypwd'))) {
            datamsg(401, '支付密码错误');
        }
        if ($amount <= 0) {
            datamsg(400, '申请提现失败');
        }
        $bank = Db::name('bank')->where('id', input('post.bank_id'))->find();
        if (empty($bank)) {
            datamsg(400, '信息错误');
        }
        $result = BankCardService::checkCardNumber($card_number, $bank);
        if ($result !== true) {
            datamsg(400, $result);
        }
        //有绑定手机号才验证
        if ($user['phone'] != '') {
            $smsCodeModel = new SmsCodeModel();
            $checkSmsCode = $smsCodeModel->checkSmsCode(input('post.sms_code'), $user['phone'], SmsCodeModel::BBCB_WITHDRAWAL);
            if ($checkSmsCode['status'] == 400) {
                datamsg(400, $checkSmsCode['mess']);
            }
        }


        $postData = input('post.');
        $data     = [
            'card_id'              => $postData['bank_id'],
            'card_number'          => $card_number,
            'zs_name'              => '',
            'amount'               => $amount,
            'uid'                  => $user_id,
            'bank_name'            => $bank['title'],
            'cash_currency_symbol' => '₫',
            'cash_currency_amount' => $amount,
            'tx_number'            => 'TX' . date('YmdHis') . substr(implode(NULL, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8),
            'type'                 => 1,
            'pay_type'             => 1,
            'checked'              => UserWithdraw::CHECKED_SUBMITTED,
            'create_time'          => time(),
            'payment_proof'        => $postData['payment_proof'],
            'id_card_photo'        => $postData['id_card_photo'],
            'self_photo'           => $postData['self_photo'],
        ];
        // 启动事务
        Db::startTrans();
        try {
            //增加提现记录
            $id = Db::name('user_withdraw')->insertGetId($data);

            //扣除用户余额
            Db::name('user')->where('id', $data['uid'])->setDec('balance', $amount);

            //添加记录
            Db::name('user_balance')->insert([
                'uid'         => $user_id,
                'amount'      => $amount,
                'old_balance' => $amount,
                'new_balance' => 0,
                'status'      => 2,
                'type'        => 5,
                'table'       => 'user_withdraw',
                'table_id'    => $id,
                'create_time' => time(),
            ]);

            // 提交事务
            Db::commit();
            datamsg(200, '提现申请成功，平台将尽快处理');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '申请提现失败');
        }
    }

    public function list()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }
        $user_id = $tokenRes['supplier_id'];

        $fields = [
            'tx_number',
            'amount',
            'cash_currency_symbol',
            'checked',
            'card_number',
            'bank_name',
            'remarks',
        ];

        $list = Db::name('user_withdraw')
            ->where('uid', $user_id)
            ->field(implode(',', $fields))
            ->order('id desc')->paginate(input('post.pageSize', 20))->each(function ($item) {
                $item['checked_text'] = lang(UserWithdraw::getCheckedStatusText($item['checked']));
                return $item;
            });
        datamsg(200, 'success', $list);
    }
}
