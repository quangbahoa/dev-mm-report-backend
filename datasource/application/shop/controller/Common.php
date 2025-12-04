<?php

namespace app\shop\controller;

use think\Controller;
use think\Db;
use think\Lang;

class Common extends Controller
{
    const DEFAULT_PAGE_SIZE = 25;

    protected int $shopID;
    protected int $langID;

    public $webconfig;
    public $currency;

    public function _initialize()
    {
        if (!session('shopadmin_id') || !session('shopsh_id')) {
            $token = input('get.token');
            if ($token) {
                $shopadminId = db('member_token')->where('token', input('get.token'))->value('shop_admin_id');
                $shopshId    = db('shop_admin')->where('id', $shopadminId)->value('shop_id');
                if ($shopadminId && $shopshId) {
                    session('shopadmin_id', $shopadminId);
                    session('shopsh_id', $shopshId);
                    session('client', 'mobile');
                } else {
                    echo "<script>alert('token错误');</script>";
                    die;
                }
            } else {
                $this->redirect('login/index');
            }
        }
        $this->shopID = session('shopsh_id');



        $method = request()->action();

        if ($method == 'lst') {
            $page = input('page');
            if ($page > 1) {
                $this->assign('admin_page', $page);
                session('admin_page', $page);
            } else {
                session('admin_page', 1);
            }
        }

        $page = session('admin_page');
        $this->assign('admin_page', $page);

        $this->_getconfig();

        $this->currency = input('currency', '₫');
    }

    public function _getconfig()
    {
        $_configres = Db::name('config')->field('ename,value')->select();
        $configres  = array();
        foreach ($_configres as $v) {
            $configres[$v['ename']] = $v['value'];
        }
        $this->webconfig = $configres;
        $this->assign('configres', $configres);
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