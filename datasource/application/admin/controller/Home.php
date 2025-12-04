<?php

namespace app\admin\controller;

use app\common\model\Upload as UploadModel;
use think\Db;

class Home extends Common{

    public function lst(){
        $list = Db::name('icon')->order(['sort'=>'desc','id'=>'desc'])->paginate(20);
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
            $result = $this->validate($data, 'Home');

            if(true !== $result){
                return json(array('status' => 0, 'mess' => $result));
            }
            $id = Db::name('icon')->insertGetId($data);
            if ($id){
                ys_admin_logs('新增首页ICON', 'icon', $id);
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
            $result = $this->validate($data, 'Home');

            if(true !== $result){
                return json(array('status' => 0, 'mess' => $result));
            }
            Db::name('icon')->update($data);
            return json(array('status' => 1,'mess' => '编辑成功'));
        }
        $id = input('id');
        $info = Db::name('icon')->where('id',$id)->find();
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
                $info = Db::name('icon')->where('id',$id)->find();
                if($info){
                    $status = 2;
                    if ($value == 1){
                        $status = 1;
                    }
                    $data[$name] = $status;
                    $data['id'] = $id;
                    Db::name('icon')->update($data);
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
        $re = Db::name('icon')->delete($id);
        if (!$re) {
            return json(array('status' => 0, 'mess' => '删除失败'));
        }
        return json(array('status' => 1, 'mess' => '删除成功'));
    }

    public function upload(){
        if(isset($_FILES['file'])) {
            $file = request()->file('file');
            $uploadModel = new UploadModel();
            $result      = $uploadModel->uploadPic($file,'home_icon');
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