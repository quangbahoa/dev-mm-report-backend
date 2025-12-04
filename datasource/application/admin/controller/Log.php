<?php

namespace app\admin\controller;

use think\Db;

class Log extends Common{

    public function lst(){
        $where = [];
        $keyword = '';
        if (input('keyword') != ''){
            $keyword = input('keyword');
            $where['log'] = ['like','%'.$keyword.'%'];
        }
        $admin_type = '';
        if (input('admin_type') != ''){
            $admin_type = input('admin_type');
            $where['module'] = $admin_type;
        }
        $list = Db::name('admin_log')
            ->where($where)
            ->order('id','desc')
            ->paginate(10)
            ->each(function($item,$key){
                if($item['module'] == 'admin'){
                    $item['admin_name'] = Db::name('admin')->where('id',$item['admin_id'])->value('username');
                    $item['admin_type'] = 'Admin';
                }
                if($item['module'] == 'supplieradmin'){
                    $item['admin_name'] = Db::name('supplier_admin')->where('id',$item['admin_id'])->value('phone');
                    $item['admin_type'] = '进货平台后台';
                }
                if($item['module'] == 'shop'){
                    $item['admin_name'] = Db::name('shop_admin')->where('id',$item['admin_id'])->value('phone');
                    $item['admin_type'] = '商家后台';
                }
                return $item;
            });
        $page     = $list->render();
        if (input('page')) {
            $pnum = input('page');
        } else {
            $pnum = 1;
        }
        $this->assign('list', $list);
        $this->assign('page', $page);
        $this->assign('pnum', $pnum);
        $this->assign('keyword',$keyword);
        $this->assign('$admin_type',$admin_type);
        if (request()->isAjax()) {
            return $this->fetch('log_admin/ajaxpage');
        } else {
            return $this->fetch('log_admin/lst');
        }
    }
}
