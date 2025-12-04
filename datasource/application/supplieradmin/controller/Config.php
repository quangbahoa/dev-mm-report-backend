<?php

namespace app\supplieradmin\controller;

use think\Db;

class Config extends Common
{
    public function recovery_time()
    {
        $recovery_time = Db::name('config')->where('ename', 'recovery_time')->value('value');
        $this->assign('recovery_time', $recovery_time);
        return $this->fetch();
    }

    public function update_recovery_time()
    {
        $value = (int)input('value');
        if (!$value || $value <= 0) {
            api_throw('参数错误');
        }
        Db::name('config')->where('ename', 'recovery_time')->update(['value' => $value]);
        return api_return();
    }
}
