<?php

namespace app\admin\controller;

use app\admin\controller\Common;
use app\Service\ExportService;
use app\Service\MailService;
use app\Service\Notification\NotificationService;
use app\Service\SmsService;
use think\Db;

class ShopTxmx extends Common
{
    public function lst()
    {
        $filter = input('filter');
        if (!$filter || !in_array($filter, [1, 2, 3, 4, 5, 10])) {
            $filter = 10;
        }

        $where = [];

        switch ($filter) {
            case 1:
                //待审核
                $where = ['a.checked' => 0, 'a.complete' => 0];
                break;
            case 2:
                //待打款
                $where = ['a.checked' => 1, 'a.complete' => 0];
                break;
            case 3:
                //已完成
                $where = ['a.checked' => 1, 'a.complete' => 1];
                break;
            case 4:
                //打款失败
                $where = ['a.checked' => 1, 'a.complete' => 2];
                break;
            case 5:
                //审核未通过
                $where = ['a.checked' => 2, 'a.complete' => 0];
                break;
        }

        if (input('post.tx_number') != '') {
            $where['a.tx_number'] = input('post.tx_number');
        }
        if (input('post.phone') != '') {
            $where['a.phone'] = input('post.phone');
        }
        if (input('post.starttime') != '') {

        }

        if (input('post.endtime') != '') {

        }

        if (cookie('shtxendtime') && cookie('shtxstarttime')) {
            $where['a.time'] = [['egt', cookie('shtxstarttime')], ['lt', cookie('shtxendtime')]];
        }

        if (cookie('shtxstarttime') && !cookie('shtxendtime')) {
            $where['a.time'] = ['egt', cookie('shtxstarttime')];
        }

        if (cookie('shtxendtime') && !cookie('shtxstarttime')) {
            $where['a.time'] = ['lt', cookie('shtxendtime')];
        }

        $list = Db::name('shop_txmx')->alias('a')->field('a.*,b.shop_name,b.telephone')->join('sp_shops b', 'a.shop_id = b.id', 'INNER')->where($where)->order('a.time desc')->paginate(25);
        $page = $list->render();

        if (input('page')) {
            $pnum = input('page');
        } else {
            $pnum = 1;
        }

        $this->assign([
            'list'   => $list,
            'page'   => $page,
            'pnum'   => $pnum,
            'filter' => $filter,
        ]);
        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        } else {
            return $this->fetch('lst');
        }
    }

    public function checked()
    {
        if (request()->isPost()) {
            if (input('post.id')) {
                if (input('post.checked') && in_array(input('post.checked'), [1, 2])) {
                    $checked = input('post.checked');
                    $id      = input('post.id');
                    $txs     = Db::name('shop_txmx')->alias('a')->field('a.*')->join('sp_shops b', 'a.shop_id = b.id', 'INNER')->where('a.id', $id)->find();
                    if ($txs && $txs['checked'] == 0 && $txs['complete'] == 0) {
                        if ($checked == 1) {
                            $count = Db::name('shop_txmx')->update(['checked' => $checked, 'id' => $id]);
                            if ($count > 0) {
                                ys_admin_logs('审核通过商家提现申请', 'shop_txmx', $id);
                                $value = ['status' => 1, 'mess' => '设置成功'];

                                //发送邮件
                                $user_id = Db::name('member')->where('shop_id', $txs['shop_id'])->value('id');
                                MailService::withdrawApprove($user_id, number_format($txs['price']));

                                //提现申请成功app推送
                                NotificationService::sendAppNotificationToSellerByUserId([
                                    'user_id' => $user_id,
                                    'title' => 'Tiến độ xử lý',
                                    'body' => 'Yêu cầu của bạn đã được phê duyệt, các thao tác liên quan đã được hoàn thành thành công, vui lòng kiểm tra!',
                                ]);
                            } else {
                                $value = ['status' => 0, 'mess' => '设置失败'];
                            }
                        } elseif ($checked == 2) {
                            $wallets = Db::name('shop_wallet')->where('shop_id', $txs['shop_id'])->find();
                            // 启动事务
                            Db::startTrans();
                            try {
                                Db::name('shop_txmx')->update(['checked' => $checked, 'id' => $id]);
                                //写入商家财务明细
                                Db::name('shop_detail')->insert([
                                    'time'         => time(),
                                    'de_type'      => 1,
                                    'sr_type'      => 6,
                                    'price'        => $txs['price'],
                                    'table'        => 'shop_txmx',
                                    'table_id'     => $txs['id'],
                                    'shop_id'      => $txs['shop_id'],
                                    'wat_id'       => $wallets['id'],
                                    'before_price' => $wallets['total_balance'],
                                    'now_price'    => $wallets['total_balance'] + $txs['price'],
                                    'balance'      => $txs['balance'],
                                    'commission'   => $txs['commission'],
                                ]);
                                Db::name('shop_wallet')->where('id', $wallets['id'])->setInc('total_balance', $txs['price']);
                                if ($txs['balance'] > 0) {
                                    Db::name('shop_wallet')->where('id', $wallets['id'])->setInc('balance', $txs['balance']);
                                }
                                if ($txs['commission'] > 0) {
                                    Db::name('shop_wallet')->where('id', $wallets['id'])->setInc('commission', $txs['commission']);
                                }
                                // 提交事务
                                Db::commit();
                                ys_admin_logs('审核不通过商家提现申请', 'shop_txmx', $id);
                                $value = ['status' => 1, 'mess' => '设置成功'];

                                //提现申请失败app推送
                                $user_id = Db::name('member')->where('shop_id', $txs['shop_id'])->value('id');
                                NotificationService::sendAppNotificationToSellerByUserId([
                                    'user_id' => $user_id,
                                    'title' => 'Tiến độ xử lý',
                                    'body' => 'Yêu cầu của bạn đã không được phê duyệt, vui lòng xem thông báo chi tiết hoặc liên hệ với bộ phận chăm sóc khách hàng để biết lý do.',
                                ]);
                            } catch (\Exception $e) {
                                // 回滚事务
                                Db::rollback();
                                $value = ['status' => 0, 'mess' => '设置失败'];
                            }
                        }
                    } else {
                        $value = ['status' => 0, 'mess' => '参数错误，设置失败'];
                    }
                } else {
                    $value = ['status' => 0, 'mess' => '参数错误，设置失败'];
                }
            } else {
                $value = ['status' => 0, 'mess' => '参数错误，设置失败'];
            }
            return json($value);
        } else {
            if (input('tx_id') && input('filter')) {
                if (in_array(input('filter'), [1, 2, 3, 4, 5, 10])) {
                    $tx_id = input('tx_id');
                    $txs   = Db::name('shop_txmx')->alias('a')->field('a.*,b.shop_name,b.telephone')->join('sp_shops b', 'a.shop_id = b.id', 'INNER')->where('a.id', $tx_id)->find();
                    if ($txs && $txs['checked'] == 0 && $txs['complete'] == 0) {
                        $wallets             = Db::name('shop_wallet')->where('shop_id', $txs['shop_id'])->find();
                        $shop_admins         = Db::name('shop_admin')->where('shop_id', $txs['shop_id'])->field('phone')->find();
                        $txs['wallet_price'] = $wallets['total_balance'];
                        $txs['phone']        = $shop_admins['phone'];
                        if (input('s')) {
                            $this->assign('search', input('s'));
                        }
                        $this->assign('pnum', input('page'));
                        $this->assign('filter', input('filter'));
                        $this->assign('txs', $txs);
                        return $this->fetch();
                    } else {
                        $this->error('参数错误');
                    }
                } else {
                    $this->error('参数错误');
                }
            } else {
                $this->error('缺少参数');
            }
        }
    }

    public function dakuan()
    {
        if (request()->isPost()) {
            if (input('post.id')) {
                if (input('post.complete') && in_array(input('post.complete'), [1, 2])) {
                    $complete = input('post.complete');
                    $id       = input('post.id');

                    $txs = Db::name('shop_txmx')->alias('a')
                        ->field('a.*')
                        ->join('sp_shops b', 'a.shop_id = b.id', 'INNER')
                        ->where('a.id', $id)
                        ->find();
                    if ($txs && $txs['checked'] == 1 && $txs['complete'] == 0) {
                        $wallets = Db::name('shop_wallet')->where('shop_id', $txs['shop_id'])->find();
                        if ($complete == 1) {
                            // 启动事务
                            Db::startTrans();
                            try {
                                //更改提现状态
                                Db::name('shop_txmx')->update(['complete' => $complete, 'wtime' => time(), 'id' => $id]);
                                // 提交事务
                                Db::commit();
                                ys_admin_logs('打款成功商家提现申请', 'shop_txmx', $id);
                                $value = ['status' => 1, 'mess' => '设置成功'];
                            } catch (\Exception $e) {
                                // 回滚事务
                                Db::rollback();
                                $value = ['status' => 0, 'mess' => '设置失败'];
                            }
                        } elseif ($complete == 2) {
                            if (input('post.remarks')) {
                                $remarks = input('post.remarks');
                                // 启动事务
                                Db::startTrans();
                                try {
                                    //更改提现状态
                                    Db::name('shop_txmx')->update(['complete' => $complete, 'remarks' => $remarks, 'id' => $id]);
                                    //写入商家财务明细
                                    Db::name('shop_detail')->insert([
                                        'time'         => time(),
                                        'de_type'      => 1,
                                        'sr_type'      => 7,
                                        'price'        => $txs['price'],
                                        'table'        => 'shop_txmx',
                                        'table_id'     => $txs['id'],
                                        'shop_id'      => $txs['shop_id'],
                                        'wat_id'       => $wallets['id'],
                                        'before_price' => $wallets['total_balance'],
                                        'now_price'    => $wallets['total_balance'] + $txs['price'],
                                        'balance'      => $txs['balance'],
                                        'commission'   => $txs['commission'],
                                    ]);
                                    //打款失败，退还商家余额
                                    Db::name('shop_wallet')->where('id', $wallets['id'])->setInc('total_balance', $txs['price']);
                                    if ($txs['balance'] > 0) {
                                        Db::name('shop_wallet')->where('id', $wallets['id'])->setInc('balance', $txs['balance']);
                                    }
                                    if ($txs['commission'] > 0) {
                                        Db::name('shop_wallet')->where('id', $wallets['id'])->setInc('commission', $txs['commission']);
                                    }
                                    // 提交事务
                                    Db::commit();
                                    ys_admin_logs('打款失败商家提现申请', 'shop_txmx', $id);
                                    $value = ['status' => 1, 'mess' => '设置成功'];


                                    //发送邮件
                                    $user = Db::name('member')->where('shop_id', $txs['shop_id'])->find();
                                    MailService::withdrawReject($user['id'], number_format($txs['price']), $remarks);
                                    //发送短信
                                    if ($user['phone'] != ''){
                                        SmsService::sellerWithdrawFail($user['phone'], date('Y-m-d', $txs['create_time']));
                                    }
                                } catch (\Exception $e) {
                                    // 回滚事务
                                    Db::rollback();
                                    $value = ['status' => 0, 'mess' => '设置失败'];
                                }
                            } else {
                                $value = ['status' => 0, 'mess' => '请填写失败原因'];
                            }
                        }
                    } else {
                        $value = ['status' => 0, 'mess' => '参数错误，设置失败'];
                    }
                } else {
                    $value = ['status' => 0, 'mess' => '参数错误，设置失败'];
                }
            } else {
                $value = ['status' => 0, 'mess' => '参数错误，设置失败'];
            }
            return json($value);
        } else {
            if (input('tx_id') && input('filter')) {
                if (in_array(input('filter'), [1, 2, 3, 4, 5, 10])) {
                    if (input('tx_id')) {
                        $tx_id = input('tx_id');
                        $txs   = Db::name('shop_txmx')->alias('a')->field('a.*,b.shop_name,b.telephone')->join('sp_shops b', 'a.shop_id = b.id', 'INNER')->where('a.id', $tx_id)->find();
                        if ($txs && $txs['checked'] == 1 && $txs['complete'] == 0) {
                            $wallets             = Db::name('shop_wallet')->where('shop_id', $txs['shop_id'])->find();
                            $shop_admins         = Db::name('shop_admin')->where('shop_id', $txs['shop_id'])->field('phone')->find();
                            $txs['wallet_price'] = $wallets['balance'];
                            $txs['phone']        = $shop_admins['phone'];
                            if (input('s')) {
                                $this->assign('search', input('s'));
                            }
                            $this->assign('pnum', input('page'));
                            $this->assign('filter', input('filter'));
                            $this->assign('txs', $txs);
                            return $this->fetch();
                        } else {
                            $this->error('参数错误');
                        }
                    } else {
                        $this->error('缺少参数');
                    }
                } else {
                    $this->error('参数错误');
                }
            } else {
                $this->error('缺少参数');
            }
        }
    }

    public function info()
    {
        if (input('tx_id')) {
            $tx_id = input('tx_id');
            $txs   = Db::name('shop_txmx')->alias('a')->field('a.*,b.shop_name,b.telephone')->join('sp_shops b', 'a.shop_id = b.id', 'INNER')->where('a.id', $tx_id)->find();
            if ($txs) {
                $wallets             = Db::name('shop_wallet')->where('shop_id', $txs['shop_id'])->find();
                $shop_admins         = Db::name('shop_admin')->where('shop_id', $txs['shop_id'])->field('phone')->find();
                $txs['wallet_price'] = $wallets['total_balance'];
                $txs['phone']        = $shop_admins['phone'];
                if (input('s')) {
                    $this->assign('search', input('s'));
                }
                $this->assign('txs', $txs);
                return $this->fetch();
            } else {
                $this->error('参数错误');
            }
        } else {
            $this->error('缺少参数');
        }
    }

    public function search()
    {
        if (input('post.tx_zt') != '') {
            cookie("shtx_zt", input('post.tx_zt'), 7200);
        }

        if (input('post.starttime') != '') {
            $shtxstarttime = strtotime(input('post.starttime'));
            cookie('shtxstarttime', $shtxstarttime, 3600);
        }

        if (input('post.endtime') != '') {
            $shtxendtime = strtotime(input('post.endtime'));
            cookie('shtxendtime', $shtxendtime, 3600);
        }

        $where = [];

        if (cookie('shtx_zt') != '') {
            $shtx_zt = (int)cookie('shtx_zt');
            if ($shtx_zt != 0) {
                switch ($shtx_zt) {
                    //待审核
                    case 1:
                        $where['a.checked']  = 0;
                        $where['a.complete'] = 0;
                        break;
                    //待打款
                    case 2:
                        $where['a.checked']  = 1;
                        $where['a.complete'] = 0;
                        break;
                    //已完成
                    case 3:
                        $where['a.checked']  = 1;
                        $where['a.complete'] = 1;
                        break;
                    //打款失败
                    case 4:
                        $where['a.checked']  = 1;
                        $where['a.complete'] = 2;
                        break;
                    //审核未通过
                    case 5:
                        $where['a.checked']  = 2;
                        $where['a.complete'] = 0;
                        break;
                }
            }
        }
        if (input('tx_number') != '') {
            $where['a.tx_number'] = input('tx_number');
        }
        if (input('phone') != '') {
            $where['b.telephone'] = input('phone');
        }
        if (input('shop_id') != '') {
            $where['a.shop_id'] = input('shop_id');
        }

        if (cookie('shtxendtime') && cookie('shtxstarttime')) {
            $where['a.time'] = [['egt', cookie('shtxstarttime')], ['lt', cookie('shtxendtime')]];
        }

        if (cookie('shtxstarttime') && !cookie('shtxendtime')) {
            $where['a.time'] = ['egt', cookie('shtxstarttime')];
        }

        if (cookie('shtxendtime') && !cookie('shtxstarttime')) {
            $where['a.time'] = ['lt', cookie('shtxendtime')];
        }

        $list = Db::name('shop_txmx')
            ->alias('a')
            ->field('a.*,b.shop_name,b.telephone')
            ->join('sp_shops b', 'a.shop_id = b.id', 'INNER')
            ->where($where)
            ->order('a.time desc')
            ->paginate(50);
        $page = $list->render();

        if (input('page')) {
            $pnum = input('page');
        } else {
            $pnum = 1;
        }
        $search = 1;

        if (cookie('shtxstarttime') != '') {
            $this->assign('starttime', cookie('shtxstarttime'));
        }

        if (cookie('shtxendtime') != '') {
            $this->assign('endtime', cookie('shtxendtime'));
        }

        if (cookie('shtx_keyword') != '') {
            $this->assign('keyword', cookie('shtx_keyword'));
        }

        if (cookie('shtx_zt') != '') {
            $this->assign('tx_zt', cookie('shtx_zt'));
        }

        $filter = 10;

        $this->assign('search', $search);
        $this->assign('pnum', $pnum);
        $this->assign('filter', $filter);
        $this->assign('list', $list);// 赋值数据集
        $this->assign('page', $page);// 赋值分页输出
        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        } else {
            return $this->fetch('lst');
        }
    }

    /***
     * 获取商家待提现余额信息
     */
    public function shoplist()
    {
        $where = [];
        if (input('post.shop_id') != '') {
            $where['a.shop_id'] = input('post.shop_id');
            $this->assign('shop_id', input('post.shop_id'));
        }
        $wallet = Db::name('shop_wallet')->alias('a')
            ->join('shops b', 'a.shop_id = b.id', 'INNER')
            ->where($where)
            ->field('a.*,b.shop_name')
            ->select();

        $this->assign([
            'list' => $wallet,
        ]);
        return $this->fetch();
    }

    public function export()
    {
        $data      = input('post.');
        $admin_id  = session('admin_id');
        $file_name = 'shop_withdraw_' . date('YmdHis') . '.csv';
        ExportService::checkTimeDifference($data);
        ExportService::createTask('exportShopWithdraw', $admin_id, $file_name, $data);
        return json(['status' => 1, 'mess' => '操作成功']);
    }

    public function approveBatch()
    {
        $ids = input('post.ids/a');
        if (!$ids) {
            return json(['status' => 0, 'mess' => '请选择要操作的数据']);
        }
        foreach ($ids as $v) {
            $txs = Db::name('shop_txmx')->alias('a')->field('a.*')->join('sp_shops b', 'a.shop_id = b.id', 'INNER')->where('a.id', $v)->find();
            if ($txs && $txs['checked'] == 0 && $txs['complete'] == 0) {
                $count = Db::name('shop_txmx')->update(['checked' => 1, 'id' => $v]);
                if ($count > 0) {
                    //提现申请成功app推送
                    $user_id = Db::name('member')->where('shop_id', $txs['shop_id'])->value('id');
                    NotificationService::sendAppNotificationToSellerByUserId([
                        'user_id' => $user_id,
                        'title' => 'Tiến độ xử lý',
                        'body' => 'Yêu cầu của bạn đã được phê duyệt, các thao tác liên quan đã được hoàn thành thành công, vui lòng kiểm tra!',
                    ]);
                    ys_admin_logs('审核通过商家提现申请', 'shop_txmx', $v);
                } else {
                    return json(['status' => 0, 'mess' => '设置失败']);
                }
            }
        }
        return json(['status' => 1, 'mess' => '设置成功']);
    }

    public function rejectBatch()
    {
        $ids = input('post.ids/a');
        if (!$ids) {
            return json(['status' => 0, 'mess' => '请选择要操作的数据']);
        }
        foreach ($ids as $v) {
            $txs = Db::name('shop_txmx')->alias('a')->field('a.*')->join('sp_shops b', 'a.shop_id = b.id', 'INNER')->where('a.id', $v)->find();
            if ($txs && $txs['checked'] == 0 && $txs['complete'] == 0) {
                $wallets = Db::name('shop_wallet')->where('shop_id', $txs['shop_id'])->find();
                // 启动事务
                Db::startTrans();
                try {
                    Db::name('shop_txmx')->update(['checked' => 2, 'id' => $v]);
                    //写入商家财务明细
                    Db::name('shop_detail')->insert([
                        'time'         => time(),
                        'de_type'      => 1,
                        'sr_type'      => 6,
                        'price'        => $txs['price'],
                        'table'        => 'shop_txmx',
                        'table_id'     => $txs['id'],
                        'shop_id'      => $txs['shop_id'],
                        'wat_id'       => $wallets['id'],
                        'before_price' => $wallets['total_balance'],
                        'now_price'    => $wallets['total_balance'] + $txs['price'],
                        'balance'      => $txs['balance'],
                        'commission'   => $txs['commission'],
                    ]);
                    Db::name('shop_wallet')->where('id', $wallets['id'])->setInc('total_balance', $txs['price']);
                    if ($txs['balance'] > 0) {
                        Db::name('shop_wallet')->where('id', $wallets['id'])->setInc('balance', $txs['balance']);
                    }
                    if ($txs['commission'] > 0) {
                        Db::name('shop_wallet')->where('id', $wallets['id'])->setInc('commission', $txs['commission']);
                    }
                    // 提交事务
                    Db::commit();
                    ys_admin_logs('审核不通过商家提现申请', 'shop_txmx', $v);

                    //提现申请失败app推送
                    $user_id = Db::name('member')->where('shop_id', $txs['shop_id'])->value('id');
                    NotificationService::sendAppNotificationToSellerByUserId([
                        'user_id' => $user_id,
                        'title' => 'Tiến độ xử lý',
                        'body' => 'Yêu cầu của bạn đã không được phê duyệt, vui lòng xem thông báo chi tiết hoặc liên hệ với bộ phận chăm sóc khách hàng để biết lý do.',
                    ]);
                } catch (\Exception $e) {
                    // 回滚事务
                    Db::rollback();
                    return json(['status' => 0, 'mess' => '设置失败']);
                }
            }
        }
        return json(['status' => 1, 'mess' => '设置成功']);
    }

    public function dakuanApproveBatch()
    {
        $ids = input('post.ids/a');
        if (!$ids) {
            return json(['status' => 0, 'mess' => '请选择要操作的数据']);
        }
        foreach ($ids as $v) {
            $txs = Db::name('shop_txmx')->alias('a')
                ->field('a.*')
                ->join('sp_shops b', 'a.shop_id = b.id', 'INNER')
                ->where('a.id', $v)
                ->find();
            if ($txs && $txs['checked'] == 1 && $txs['complete'] == 0) {
                // 启动事务
                Db::startTrans();
                try {
                    //更改提现状态
                    Db::name('shop_txmx')->update(['complete' => 1, 'wtime' => time(), 'id' => $v]);
                    // 提交事务
                    Db::commit();
                    ys_admin_logs('打款成功商家提现申请', 'shop_txmx', $v);
                } catch (\Exception $e) {
                    // 回滚事务
                    Db::rollback();
                    return json(['status' => 0, 'mess' => '设置失败']);
                }
            }
        }
        return json(['status' => 1, 'mess' => '设置成功']);
    }

    public function dakuanRejectBatch()
    {
        $ids = input('post.ids/a');
        if (!$ids) {
            return json(['status' => 0, 'mess' => '请选择要操作的数据']);
        }
        if (input('post.reason') == '') {
            return json(['status' => 0, 'mess' => '请填写失败原因']);
        }
        $remarks = input('post.reason');
        foreach ($ids as $v) {
            $txs = Db::name('shop_txmx')->alias('a')
                ->field('a.*')
                ->join('sp_shops b', 'a.shop_id = b.id', 'INNER')
                ->where('a.id', $v)
                ->find();
            if ($txs && $txs['checked'] == 1 && $txs['complete'] == 0) {
                $wallets = Db::name('shop_wallet')->where('shop_id', $txs['shop_id'])->find();
                // 启动事务
                Db::startTrans();
                try {
                    //更改提现状态
                    Db::name('shop_txmx')->update(['complete' => 2, 'remarks' => $remarks, 'id' => $v]);
                    //写入商家财务明细
                    Db::name('shop_detail')->insert([
                        'time'         => time(),
                        'de_type'      => 1,
                        'sr_type'      => 7,
                        'price'        => $txs['price'],
                        'table'        => 'shop_txmx',
                        'table_id'     => $txs['id'],
                        'shop_id'      => $txs['shop_id'],
                        'wat_id'       => $wallets['id'],
                        'before_price' => $wallets['total_balance'],
                        'now_price'    => $wallets['total_balance'] + $txs['price'],
                        'balance'      => $txs['balance'],
                        'commission'   => $txs['commission'],
                    ]);
                    //打款失败，退还商家余额
                    Db::name('shop_wallet')->where('id', $wallets['id'])->setInc('total_balance', $txs['price']);
                    if ($txs['balance'] > 0) {
                        Db::name('shop_wallet')->where('id', $wallets['id'])->setInc('balance', $txs['balance']);
                    }
                    if ($txs['commission'] > 0) {
                        Db::name('shop_wallet')->where('id', $wallets['id'])->setInc('commission', $txs['commission']);
                    }
                    // 提交事务
                    Db::commit();
                    ys_admin_logs('打款失败商家提现申请', 'shop_txmx', $v);
                } catch (\Exception $e) {
                    // 回滚事务
                    Db::rollback();
                    return json(['status' => 0, 'mess' => '设置失败']);
                }
            }
        }
        return json(['status' => 1, 'mess' => '设置成功']);
    }
}

