<?php

namespace app\admin\controller;

use think\Db;

class OrderTimeout extends Common
{

    public function info()
    {
        if (request()->isPost()) {
            $data = input('post.');
            if (isset($data['normal_out_order']) && $data['normal_out_order'] < 0) {
                return json(['status' => 0, 'mess' => '不能小于0']);
            }
            if (isset($data['send_timeout']) && $data['send_timeout'] < 0) {
                return json(['status' => 0, 'mess' => '不能小于0']);
            }
            Db::name('order_timeout')->update($data);
            $value = ['status' => 1, 'mess' => '保存成功'];
            ys_admin_logs('编辑订单超时配置', 'order_timeout', 1);
            return json($value);
        } else {
            $order_timeouts = Db::name('order_timeout')->where('id', 1)->find();
            $this->assign('order_timeouts', $order_timeouts);
            return $this->fetch();
        }
    }
}
