<?php

namespace app\admin\controller;

use think\Db;

class ShopCommission extends Common{

    public function lst(){
        $list = Db::name('shop_commission')->order('type asc,order_deal_rate desc')->paginate(20);
        $page = $list->render();
        if (input('page')) {
            $pnum = input('page');
        } else {
            $pnum = 1;
        }
        $this->assign('pnum', $pnum);
        $this->assign('list', $list);
        $this->assign('page', $page);
        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        } else {
            return $this->fetch();
        }
    }

    public function add() {
        if (request()->isPost()) {
            $data = input('post.');
            $result = $this->validate($data, 'ShopCommission');
            if(true !== $result){
                return json(array('status' => 0, 'mess' => $result));
            }
            $data['order_deal_rate'] = $data['order_deal_rate']/100;
            $data['profit_rate'] = $data['profit_rate']/100;
            $id = Db::name('shop_commission')->insertGetId($data);
            if ($id){
                ys_admin_logs('新增店铺佣金', 'shop_commission', $id);
                return json(array('status' => 1,'mess' => '添加成功'));
            }else{
                return json(array('status' => 0, 'mess' => '添加失败'));
            }
        }
        return $this->fetch();
    }

    public function edit(){
        $id = input('id');
        if (request()->isPost()) {
            $data = input('post.');
            $result = $this->validate($data, 'ShopCommission');

            if(true !== $result){
                return json(array('status' => 0, 'mess' => $result));
            }
            $data['order_deal_rate'] = $data['order_deal_rate']/100;
            $data['profit_rate'] = $data['profit_rate']/100;
            Db::name('shop_commission')->update($data);
            ys_admin_logs('编辑店铺佣金', 'shop_commission', $id);
            return json(array('status' => 1,'mess' => '编辑成功'));
        }
        $info = Db::name('shop_commission')->where('id',$id)->find();
        $this->assign('info',$info);
        return $this->fetch();
    }

    //修改上下架状态
    public function gaibian(){
        $id = input('post.id');
        $name = input('post.name');
        $value = input('post.value');
        if($name && $name == 'status'){
            if(isset($value) && in_array($value, array(0,1))){
                $info = Db::name('shop_commission')->where('id',$id)->find();
                if($info){
                    $status = 2;
                    if ($value == 1){
                        $status = 1;
                    }
                    $data[$name] = $status;
                    $data['id'] = $id;
                    Db::name('shop_commission')->update($data);
                    $result = 1;
                }else{
                    $result = 0;
                }
            }else{
                $result = 0;
            }
        } else {
            $result = 0;
        }
        return json($result);
    }

    public function delete() {
        if (!request()->isAjax()) {
            return json(array('status' => 0, 'mess' => '请求方式错误'));
        }
        $id = input('id');
        if (!is_numeric($id)) {
            return json(array('status' => 0, 'mess' => '参数错误'));
        }
        $re = Db::name('shop_commission')->delete($id);
        if (!$re) {
            return json(array('status' => 0, 'mess' => '删除失败'));
        }
        return json(array('status' => 1, 'mess' => '删除成功'));
    }
}