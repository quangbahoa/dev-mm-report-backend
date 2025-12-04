<?php
namespace app\shopapi\controller;
use app\shopapi\controller\Common;
use think\Db;

class Country extends Common{

    public function lst(){
        $list = Db::name('country')->where(['checked'=>1])->field('id,country_bname,country_code')->select();
        datamsg(200, '成功',$list);
    }
}