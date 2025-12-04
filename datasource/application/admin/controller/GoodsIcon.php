<?php

namespace app\admin\controller;

use app\common\model\Upload as UploadModel;
use think\Db;

class GoodsIcon extends Common{

    public function lst(){
        $list = Db::name('goods_icon')->paginate(20)
            ->each(function ($v){
                switch ($v['type']){
                    case 1:
                        $v['type'] = '左上';
                        break;
                    case 2:
                        $v['type'] = '左下';
                        break;
                    case 3:
                        $v['type'] = '右上';
                        break;
                    case 4:
                        $v['type'] = '右下';
                        break;
                    case 5:
                        $v['type'] = '标题前';
                        break;
                    case 6:
                        $v['type'] = '价格前';
                        break;
                    case 7:
                        $v['type'] = '价格后';
                        break;
                    case 8:
                        $v['type'] = '名称和价格之间';
                        break;
                }
                return $v;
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
            $result = $this->validate($data, 'GoodsIcon');

            if(true !== $result){
                return json(array('status' => 0, 'mess' => $result));
            }
            //icon位置只能存在一个开启
            if(Db::name('goods_icon')->where(['type'=>$data['type']])->count()>0){
                return json(array('status' => 0, 'mess' => '该类型已经添加了图标'));
            }
            $id = Db::name('goods_icon')->insertGetId($data);
            if ($id){
                ys_admin_logs('新增产品icon图标', 'goods_icon', $id);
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
            $id = $data['id'];
            $result = $this->validate($data, 'GoodsIcon');

            if(true !== $result){
                return json(array('status' => 0, 'mess' => $result));
            }
            //icon位置只能存在一个开启
            if(Db::name('goods_icon')->where('id','<>',$id)->where(['type'=>$data['type']])->count()>0){
                return json(array('status' => 0, 'mess' => '该类型已经添加了图标'));
            }
            Db::name('goods_icon')->update($data);
            ys_admin_logs('编辑产品icon图标', 'goods_icon', $data['id']);
            return json(array('status' => 1,'mess' => '编辑成功'));
        }
        $id = input('id');
        $info = Db::name('goods_icon')->where('id',$id)->find();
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
                $info = Db::name('goods_icon')->where('id',$id)->find();
                if($info){
                    $status = 2;
                    if ($value == 1){
                        $status = 1;
                    }
                    $data[$name] = $status;
                    $data['id'] = $id;
                    if ($status == 1){
                        //关闭相同位置icon
                        Db::name('goods_icon')->where(['type'=>$info['type']])->update(['status'=>2]);
                    }
                    Db::name('goods_icon')->update($data);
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
        $re = Db::name('goods_icon')->delete($id);
        if (!$re) {
            return json(array('status' => 0, 'mess' => '删除失败'));
        }
        return json(array('status' => 1, 'mess' => '删除成功'));
    }

    public function upload(){
        if(isset($_FILES['file'])) {
            $file = request()->file('file');
            $uploadModel = new UploadModel();
            $result      = $uploadModel->uploadPic($file,'goods_icon');
            if ($result['status'] == 200){
                return ['status'=>200,'path'=>$result['data']['path']];
            }else{
                return ['status'=>201,'mess'=>'上传失败'];
            }
        }else{
            return ['status'=>201,'mess'=>'上传失败'];
        }
    }
}
