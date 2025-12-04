<?php

namespace app\shop\controller;

use think\Db;

class Banner extends Common{

    //列表
    public function lst(){
        $shopId = session('shopsh_id');

        $list = Db::name('shop_banner')
            ->where('shop_id',$shopId)
            ->order(['sort'=>'desc','id'=>'desc'])
            ->paginate(10);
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

    public function add(){
        if (request()->isAjax()) {
            $shopId = session('shopsh_id');
            if (!input('post.img')){
                datamsg(0,'图片不能为空');
            }

            $add = Db::name('shop_banner')->insertGetId([
                'shop_id'=>$shopId,
                'title'=>input('post.title') ? input('post.title') : '',
                'img'=>input('post.img'),
                'type'=>input('post.type'),
                'apply_time'=>time(),
                'is_on'=>input('post.is_on') ? input('post.is_on') : 1,
                'sort'=>input('post.sort') ? input('post.sort') : 0,
            ]);
            if($add){
                datamsg(1,'成功');
                ys_admin_logs('新增广告','shop_banner',$add);
            }else{
                datamsg(0,'新增失败');
            }
        } else {
            return $this->fetch();
        }
    }

    //修改广告状态
    public function gaibian(){
        $id = input('post.id');
        $name = input('post.name');
        $value = input('post.value');
        $data[$name] = $value;
        $data['id'] = $id;
        $ads = Db::name('shop_banner')->where('id', $data['id'])->find();
        if ($ads) {
            $count = Db::name('shop_banner')->update($data);
            if ($count > 0) {
                if ($value == 1) {
                    // Db::name('ad')->where('cate_id',$ads['cate_id'])->where('id','neq',$ads['id'])->update(array('is_on'=>0));
                    ys_admin_logs('显示广告', 'ad', $id);
                } elseif ($value == 0) {
                    ys_admin_logs('隐藏广告', 'ad', $id);
                }
                $result = 1;
            } else {
                $result = 0;
            }
        } else {
            $result = 0;
        }
        return $result;
    }

    //处理排序
    public function order(){
        $data = input('post.');
        if(!empty($data['sort'])){
            foreach ($data['sort'] as $key => $v){
                $data2['sort'] = $v;
                $data2['id'] = $key;
                Db::name('shop_banner')->update($data2);
            }
            ys_admin_logs('更改广告排序','shop_banner',1);
            $value = array('status'=>1,'mess'=>'更新排序成功');
        }else{
            $value = array('status'=>0,'mess'=>'未修改任何排序');
        }
        return json($value);
    }

    //批量删除
    public function delete(){
        if (input('post.id')) {
            $id = array_filter(explode(',', input('post.id')));
        } else {
            $id = input('id');
        }
        if (!empty($id)) {
            $count = Db::name('shop_banner')->delete($id);
            if ($count > 0) {
                $value = array('status' => 1, 'mess' => '删除成功');
            } else {
                $value = array('status' => 0, 'mess' => '删除失败');
            }
        } else {
            $value = array('status' => 0, 'mess' => '请选择删除项');
        }
        return json($value);
    }
}
