<?php
/**
 * Created by PhpStorm.
 * User: Administrator
 * Date: 2017/8/13
 * Time: 15:20
 */

namespace app\docapi\controller;

use think\Controller;

/**
 * Class Index
 * @package app\doc\controller
 */
class Index extends Controller {
    public function index() {
        $str = '<ul>';
        $path = '../application/api/controller/';
        $dir = opendir($path);
        $api_array = [
            'Register' => ['name'=>'注册接口'],
            'Login' => ['name'=>'登录接口'],
            'EmailCode' => ['name'=>'邮箱接口'],
            'Shops' => ['name'=>'店铺接口'],
            'Coupon' => ['name'=>'优惠券接口'],
            'Search' => ['name'=>'搜索接口'],
            'Ad' => ['name'=>'广告接口'],
            'Country' => ['name'=>'国家接口'],
            'Goods' => ['name'=>'商品接口'],
            'MemberInfo' => ['name'=>'会员接口'],
            'Cart' => ['name'=>'购物车接口'],
            'Comment' => ['name'=>'评价接口'],
            'PcIndex' => ['name'=>'web端首页接口'],
            'Order' => ['name'=>'订单接口'],
            'Payment' => ['name'=>'支付接口'],
            'Address' => ['name'=>'地址接口'],
            'MemberOrder' => ['name'=>'会员订单接口'],
            'ThApply' => ['name'=>'售后订单接口'],
            'Wallet' => ['name'=>'我的钱包接口'],
            'BankCard' => ['name'=>' 银行卡接口'],
            'Withdraw' => ['name'=>' 提现接口'],
            'ApplyInfo' => ['name'=>' 入驻申请接口'],
            'Upload' => ['name'=>' 上传接口'],
            'SmsCode' => ['name'=>' 手机验证码接口'],
            'Category' => ['name'=>' 分类接口'],
            'Live' => ['name'=>' 直播接口'],
        ];
        while (($file = readdir($dir)) !== false) {    //readdir()返回打开目录句柄中的一个条目
            $sub_dir = $path . DIRECTORY_SEPARATOR . $file;    //构建子目录路径
            if ($file == '.' || $file == '..' || is_dir($sub_dir)) {
                continue;
            } else {
                //如果是文件,直接输出
                $controllerName = str_replace('.php', '', $file);
                if(key_exists($controllerName,$api_array)){
                    $api_array[$controllerName]['str'] = '<li>'.$api_array[$controllerName]['name'].'：<a href="' . url('api', array('name' => str_replace('.php', '', $file))) . '">' . $file . '</a></li>';
                }
            }
        }
        ksort($api_array);
        foreach ($api_array as $item){
            $str .= $item['str'];
        }
        $str .= '</ul>';

        return $str;
    }

    public function api($name) {
        $rc = new \ReflectionClass("app\\api\\controller\\{$name}");
        $list = array();
        $parser = new \DocParser();
        foreach ($rc->getMethods() as $method) {
            if (!$method->isPublic()) continue;
            if (!strrpos($method->class, $name)) continue;
            if(!$method->getDocComment()) continue;
            $comments = $parser->parse($method->getDocComment());
            if (count($comments) == 0) continue;
            if (!array_key_exists('long_description', $comments)) {
                $comment = $comments['description'];
            } else {
                if($comments['description']){
                    $comment = $comments['long_description'];
                }else{
                    $comment = $comments['long_description'];
                }
            }
            $item = array('name' => $method->name, 'params' => array(), 'comment' => $comment);
            if($method->getParameters()){
                foreach ($method->getParameters() as $parameter) {
                    $item['params'][] = $parameter->name;
                }
            }else{
                $param = [];
                $this->getParams($comments['param'],$param);
                $item['params'] = $param;
            }
            $list[] = $item;
        }
        $obj = array('name' => ($rc->getShortName()), 'methods' => $list);
        $this->assign('list', $obj);
        return view();
    }

    public function getParams($data,&$res)
    {
        if($data){
            if(is_array($data)){
                foreach ($data as $item){
                    if(is_array($item)){
                        $this->getParams($item,$res);
                    }else{
                        $res[count($res)] = str_replace('()','',$item);
                    }
                }
            }else{
                $res[count($res)] = str_replace('()','',$data);
            }
        }
    }
}
