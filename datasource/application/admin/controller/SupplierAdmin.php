<?php
namespace app\admin\controller;
use app\admin\controller\Common;
use think\Db;
use app\admin\model\Admin as AdminMx;

class SupplierAdmin extends Common{
    //管理员列表
    public function lst(){
        $list = Db::name('supplier_admin')->where('is_delete',0)->order('addtime desc,id desc')->paginate(10);
        $page = $list->render();
        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }
        $this->assign(array(
            'list'=>$list,
            'page'=>$page,
            'pnum'=>$pnum
        ));
        if(request()->isAjax()){
            return $this->fetch('ajaxpage');
        }else{
            return $this->fetch('lst');
        }
    }

    //验证管理员账号唯一性
    public function checkUsername(){
        if(request()->isAjax()){
            $username = Db::name('supplier_admin')->where(['phone' => input('post.username'),'is_delete'=>0])->find();
            if($username){
                echo 'false';
            }else{
                echo 'true';
            }
        }else{
            return $this->fetch('lst');
        }
    }

    //修改状态
    public function gaibian(){
        $id = input('post.id');
        $name = input('post.name');
        $value = input('post.value');
        $data[$name] = $value;
        $data['id'] = $id;
        $count = Db::name('supplier_admin')->update($data);
        if($count > 0){
            $result = 1;
        }else{
            $result = 0;
        }
        return $result;
    }

    //添加管理员
    public function add(){
        if(request()->isAjax()){
            $data = input('post.');
            $result = $this->validate($data,'SupplierAdmin');
            if(true !== $result){
                $value = array('status'=>0,'mess'=>$result);
            }else{
                if(!empty($data['password'])){
                    $data['password'] = md5($data['password']);
                    $data['addtime'] = time();
                    if(!empty($data['repwd'])){
                        unset($data['repwd']);
                    }
                    $lastId = Db::name('supplier_admin')->insertGetId([
                        'phone'=>$data['username'],
                        'password'=>$data['password'],
                        'xieyi'=>1,
                        'addtime'=>$data['addtime'],
                        'open_status'=>$data['suo'],
                        'supplier_id'=>1,
                        'user_name'=>$data['username'],
                    ]);
                    if($lastId){
                        ys_admin_logs('添加管理员','supplier_admin',$lastId);
                        $value = array('status'=>1,'mess'=>'增加成功');
                    }else{
                        $value = array('status'=>0,'mess'=>'增加失败');
                    }
                }else{
                    $value = array('status'=>0,'mess'=>'密码不能为空');
                }
            }
            return json($value);
        }else{
            $list = Db::name('role')->field('id,rolename')->select();
            $this->assign('list',$list);
            return $this->fetch('add');
        }
    }

    //编辑管理员
    public function edit(){
        if(request()->isAjax()){
            $data = input('post.');
            $result = $this->validate($data,'SupplierAdmin');
            if(true !== $result){
                $value = array('status'=>0,'mess'=>$result);
            }else{
                $info = Db::name('supplier_admin')->where('id','<>',$data['id'])->where('phone',$data['username'])->where('is_delete',0)->find();
                if (!empty($info)){
                    $value = array('status'=>0,'mess'=>'账号已存在');
                    return json($value);
                }
                if(!empty($data['password'])){
                    $data['password'] = md5($data['password']);
                }else{
                    unset($data['password']);
                }
                if(empty($data['repwd'])){
                    unset($data['repwd']);
                }
                $count = Db::name('supplier_admin')->update([
                    'id'=>$data['id'],
                    'phone'=>$data['username'],
                    'password'=>$data['password'],
                    'xieyi'=>1,
                    'open_status'=>$data['open_status'],
                    'supplier_id'=>1,
                    'user_name'=>$data['username'],
                ]);
                if($count !== false){
                    $log = '编辑进货平台管理员';
                    $tables = 'supplier_admin';
                    $opid = $data['id'];
                    ys_admin_logs($log,$tables,$opid);
                    $value = array('status'=>1,'mess'=>'修改成功');
                }else{
                    $value = array('status'=>0,'mess'=>'修改失败');
                }
            }
            return json($value);
        }else{
            $id = input('id');
            $admins = Db::name('supplier_admin')->find($id);
            if(input('s')){
                $this->assign('search',input('s'));
            }
            $this->assign('admins',$admins);
            $this->assign('pnum',input('page'));
            return $this->fetch();
        }
    }

    //删除管理员
    public function delete(){
        if(input('post.id')){
            $id= array_filter(explode(',', input('post.id')));
            if(in_array(1,$id)){
                return array('status'=>0,'mess'=>'后台总管理员禁止删除！');
            }
        }else{
            $id = input('id');
            if($id == 1){
                return array('status'=>0,'mess'=>'后台总管理员禁止删除！');
            }
        }
        if(!empty($id)){
            $count = Db::name('supplier_admin')->whereIn('id',$id)->update(['is_delete'=>1,'open_status'=>0]);
            if($count > 0){
                if(is_array($id)){
                    foreach ($id as $v2){
                        ys_admin_logs('删除进货平台管理员','supplier_admin',$v2);
                    }
                }else{
                    ys_admin_logs('删除后台管理员','supplier_admin',$id);
                }
                $value = array('status'=>1,'mess'=>'删除成功');
            }else{
                $value = array('status'=>0,'mess'=>'编辑失败');
            }
        }else{
            $value = array('status'=>0,'mess'=>'请选择删除项');
        }
        return json($value);
    }

    //搜索管理员
    public function search(){
        if(input('post.keyword') != ''){
            cookie('admin_name',input('post.keyword'),7200);
        }
        $where = array();
        if(cookie('admin_name')){
            $where['phone'] = array('like','%'.cookie('admin_name').'%');
        }
        $list = Db::name('supplier_admin')->where($where)->order('addtime desc,id desc')->paginate(2);
        $page = $list->render();
        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }
        $search = 1;
        if(cookie('admin_name')){
            $this->assign('admin_name',cookie('admin_name'));
        }
        $this->assign('search',$search);
        $this->assign('pnum', $pnum);
        $this->assign('list', $list);// 赋值数据集
        $this->assign('page', $page);// 赋值分页输出
        if(request()->isAjax()){
            return $this->fetch('ajaxpage');
        }else{
            return $this->fetch('lst');
        }
    }

    //退出登录
    public function loginOut(){
        session(null);
        if(isset($_COOKIE[session_name()])){
            setcookie(session_name(),'',time()-3600,'/');
        }
        session_destroy();
        $this->redirect('Index/index');
    }
}

?>
