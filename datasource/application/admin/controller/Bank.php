<?php

namespace app\admin\controller;

use app\Service\ExportService;
use think\Db;

class Bank extends Common{

    public function lst(){
        $list = Db::name('bank')->paginate(20)->each(function($item){
            $item['client'] = json_decode($item['client'], true);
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
        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        } else {
            return $this->fetch();
        }
    }

    public function add() {
        if (request()->isPost()) {
            $data = input('post.');

            if ((int)$data['number_limit'] < 0) {
                return json(array('status' => 0, 'mess' => '卡号限制必须大于0'));
            }
            $client = json_encode($data['client'], JSON_UNESCAPED_UNICODE);

            $id = Db::name('bank')->insertGetId([
                'title' => $data['title'],
                'number_limit' => (int)$data['number_limit'],
                'client' => $client,
            ]);
            if ($id){
                ys_admin_logs('新增银行', 'icon', $id);
                return json(array('status' => 1,'mess' => '添加成功'));
            }else{
                return json(array('status' => 0, 'mess' => '添加失败'));
            }
        }
        return $this->fetch();
    }

    public function edit(){
        if (request()->isPost()) {
            $data = input('post.');

            if ((int)$data['number_limit'] < 0) {
                return json(array('status' => 0, 'mess' => '卡号限制必须大于0'));
            }
            $client = json_encode($data['client'], JSON_UNESCAPED_UNICODE);

            Db::name('bank')->where('id', $data['id'])->update([
                'title' => $data['title'],
                'number_limit' => (int)$data['number_limit'],
                'client' => $client,
            ]);
            return json(array('status' => 1,'mess' => '编辑成功'));
        }
        $id = input('id');
        $info = Db::name('bank')->where('id',$id)->find();

        $info['client'] = json_decode($info['client'],true);
        $this->assign('info',$info);
        return $this->fetch();
    }

    public function delete() {
        if (!request()->isAjax()) {
            return json(array('status' => 0, 'mess' => '请求方式错误'));
        }
        $id = input('id');
        if (!is_numeric($id)) {
            return json(array('status' => 0, 'mess' => '参数错误'));
        }
        $re = Db::name('bank')->delete($id);
        if (!$re) {
            return json(array('status' => 0, 'mess' => '删除失败'));
        }
        return json(array('status' => 1, 'mess' => '删除成功'));
    }

    public function export()
    {
        $data      = input('post.');
        $admin_id  = session('admin_id');
        $file_name = 'bank_' . date('YmdHis') . '.csv';
        ExportService::createTask('exportBank', $admin_id, $file_name, $data);
        return json(['status' => 1, 'mess' => '操作成功']);
    }
}