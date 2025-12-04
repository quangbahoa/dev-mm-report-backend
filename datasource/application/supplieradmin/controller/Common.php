<?php
namespace app\supplieradmin\controller;
use think\Controller;
use think\Db;
use think\Lang;

class Common extends Controller{
    const DEFAULT_PAGE_SIZE = 25;

    public $webconfig;

    Public function _initialize(){
        if(!session('supplieradmin_id') || !session('suppliersh_id')){
            $token = input('get.token');
            if($token){
                $supplierAdminId = db('member_token')->where('token',input('get.token'))->value('supplier_admin_id');
                $suppliershId  = db('supplier_admin')->where('id',$supplierAdminId)->value('supplier_id');
                if($supplierAdminId && $suppliershId){
                    session('supplieradmin_id',$supplierAdminId);
                    session('suppliersh_id',$suppliershId);
                    session('client','mobile');
                }else{
//                    $this->redirect('login/tips');
                    echo "<script>alert('token错误');</script>";
                    die;
                }
            }else{
                $this->redirect('login/index');
            }

        }
        $this->_getconfig();
    }

    public function _getconfig(){
        $_configres = Db::name('config')->field('ename,value')->select();
        $configres = array();
        foreach ($_configres as $v){
            $configres[$v['ename']] = $v['value'];
        }
        $this->webconfig=$configres;
        $this->assign('configres',$configres);
    }

    public function getLangId()
    {
        if (Lang::range() == 'zh-cn') {
            return 0;
        }
        $lang_id = Lang::range() == 'en-us' ? 2 : 12;
        return $lang_id;
    }
}