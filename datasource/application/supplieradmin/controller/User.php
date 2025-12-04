<?php

namespace app\supplieradmin\controller;

use app\Service\ExportService;
use think\Db;

class User extends Common
{

    public function lst()
    {
        $user_id   = input('user_id/d', '');
        $user_name = input('user_name/s', '', 'trim');
        $phone     = input('phone/s', '', 'trim');

        $query = Db::name('user')->alias('a')->join('shops b', 'a.shop_id=b.id', 'LEFT')->field('a.*,b.shop_name'
        )->order('a.id', 'desc');

        if ($user_id !== '') {
            $query->where('a.id', $user_id);
        }

        if (input('phone')) {
            $query->where('a.phone', 'like', '%' . input('phone') . '%');
        }

        if ($user_name !== '') {
            $query->where('a.user_name', 'like', '%' . $user_name . '%');
        }

        $list = $query->paginate(self::DEFAULT_PAGE_SIZE, false, ['query' => input()]);

        $this->assign('list', $list);
        $this->assign('page', $list->render());
        $this->assign('pnum', input('page/d', 1));

        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        }

        return $this->fetch('lst');
    }

    public function balance()
    {
        if (request()->isAjax()) {
            $admin_id = session('supplieradmin_id');
            $data     = input('post.');
            $password = Db::name('supplier_admin')->where('id', $admin_id)->value('password');
            if (empty($data['password']) || $password != md5($data['password'])) {
                return json(['status' => 0, 'mess' => '密码错误']);
            }

            $user_info                 = Db::name('user')->where('id', $data['id'])->find();
            $detailData['uid']         = $user_info['id'];
            $detailData['amount']      = $data['price'];//变更金额
            $detailData['old_balance'] = $user_info['balance'];//原余额
            $detailData['type']        = 6;//类型:1:普通支付;2:退款;3:线下充值;4:线上充值;5:提现;6:后台;7:采购支付;
            $detailData['table']       = 'admin';//变更来源，admin后台
            $detailData['create_time'] = time();
            $detailData['ip']          = request()->ip();//后台操作IP
            $detailData['admin_id']    = $admin_id;//变更来源，admin后台

            switch ($data['type']) {
                //增加
                case 1:
                    $detailData['new_balance'] = $user_info['balance'] + $data['price'];//新余额
                    $detailData['status']      = 1;//状态:1:收入;2:支出;
                    break;
                //减少
                case 2:
                    if ($data['price'] > $user_info['balance']) {
                        return json(['status' => 0, 'mess' => '账号余额不足']);
                    }
                    $detailData['new_balance'] = $user_info['balance'] - $data['price'];//新余额
                    $detailData['status']      = 2;//状态:1:收入;2:支出;
                    break;
                //最终余额
                case 3:
                    $detailData['new_balance'] = $data['price'];//新余额
                    $detailData['status']      = $data['price'] > $user_info['balance'] ? 1 : 2;//状态:1:收入;2:支出;
                    break;
            }
            // 启动事务
            Db::startTrans();
            try {
                //更改用户余额
                Db::name('user')->where('id', $user_info['id'])->update(['balance' => $detailData['new_balance']]);

                //增加余额变更记录
                $detailId = Db::name('user_balance')->insertGetId($detailData);

                // 提交事务
                Db::commit();
                ys_admin_logs('后台操作采购平台用户余额', 'user_balance', $detailId);
                $value = ['status' => 1, 'mess' => '操作成功'];
            } catch (\Exception $e) {
                // 回滚事务
                Db::rollback();
                $value = ['status' => 0, 'mess' => '操作失败'];
            }
            return json($value);

        } else {
            $id = input('id');
            if (empty($id)) {
                $this->error('缺少用户信息');
            }
            $user = Db::name('user')->where('id', $id)->find();

            $this->assign('user', $user);
            return $this->fetch();
        }
    }

    public function balance_log()
    {
        $keywords = input('keyword/s', '', 'trim');
        $type     = input('type/d', '');
        $status   = input('status/d', '');
        $user_id  = input('user_id/d', '');

        $query = Db::name('user_balance')->alias('a')
            ->join('user b', 'a.uid = b.id')
            ->join('supplier_admin c', 'a.admin_id = c.id', 'LEFT')
            ->field('a.id,a.uid as user_id,a.create_time,a.amount,a.old_balance,a.new_balance,a.status,a.type,a.ip,b.user_name,c.phone')
            ->order('a.id', 'DESC');

        if ($user_id !== '') {
            $query->where('a.uid', $user_id);
        }

        if ($keywords !== '') {
            $query->where('b.user_name|b.email', 'like', '%' . $keywords . '%');
        }

        if ($type !== '' && $type !== 0) {
            $query->where('a.type', $type);
        }

        if ($status !== '' && $status !== 0) {
            $query->where('a.status', $status);
        }

        $list = $query->paginate(self::DEFAULT_PAGE_SIZE, false, ['query' => input()]);

        $this->assign('list', $list);
        $this->assign('page', $list->render());
        $this->assign('pnum', input('page/d', 1));

        if (request()->isAjax()) {
            return $this->fetch('user/balance/ajaxpage');
        }

        return $this->fetch('user/balance/lst');
    }

    public function export()
    {
        $data      = input('post.');
        $admin_id  = session('supplieradmin_id');
        $file_name = 'user_' . date('YmdHis') . '.csv';

        ExportService::createTask('exportUser', $admin_id, $file_name, $data, 'bbcb');
        return json(['status' => 1, 'mess' => '操作成功']);
    }

    public function exportBalanceLog()
    {
        $data      = input('post.');
        $admin_id  = session('supplieradmin_id');
        $file_name = 'user_balance_log' . date('YmdHis') . '.csv';

        ExportService::createTask('exportBalanceLog', $admin_id, $file_name, $data, 'bbcb');
        return json(['status' => 1, 'mess' => '操作成功']);
    }
}
