<?php

namespace app\supplierapi\controller;

use app\Service\LockService;
use think\Db;

class Address extends Common{
    //我的收货地址
    public function address(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $uid = $tokenRes['supplier_id'];
        }

        $size = input('param.size',10);
        $page = input('param.page',1);
        if(!is_numeric($size)){
            datamsg(400,'长度类型错误');
        }

        $list = Db::name('user_address')
            ->where('uid', $uid)
            ->order(['is_default' => 'desc', 'addtime' => 'desc'])
            ->paginate(['page' => $page, 'list_rows' => $size])
            ->each(function ($v) {
                $v['datavalue'] = $v['country'] . ',' . $v['province'] . ',' . $v['city'] . ',' . $v['area'];
                return $v;
            });


        datamsg(200, '成功', $list);
    }

    public function edit(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $uid = $tokenRes['supplier_id'];
        }

        $lock_key = 'address:edit:'.$uid;
        LockService::checkLock($lock_key, 10);

        $phone = trim(input('post.phone'));
        $phoneCheck = phoneCheck($phone, input('post.country_code'));
        if($phoneCheck===false){
            datamsg(400, "电话号码格式错误");
        }


        $data['uid'] = $uid;
        $data['datavalue'] = '';

        if (!input('post.contacts') || !input('post.phone') || !input('post.address')){
            datamsg(400,'缺少参数');
        }
        $data['contacts'] = input('post.contacts');
        $data['phone'] = $phoneCheck;
        $data['address'] = input('post.address');

        $data['country_code'] = input('post.country_code') ? input('post.country_code') : '';
        $data['cty_id'] = input('post.cty_id') ? input('post.cty_id') : 0;
        $data['pro_id'] = input('post.pro_id') ? input('post.pro_id') : 0;
        $data['city_id'] = input('post.city_id') ? input('post.city_id') : 0;
        $data['area_id'] = input('post.area_id') ? input('post.area_id') : 0;
        $data['is_default'] = input('post.is_default') ? input('post.is_default') : 0;
        if ($data['cty_id'] > 0){
            $data['country'] = Db::name('country')->where('id',$data['cty_id'])->value('country_bname');
            if (empty($data['country'])){
                datamsg(400,'信息错误');
            }
        }
        if ($data['pro_id'] > 0){
            $data['province'] = Db::name('province')->where('id',$data['pro_id'])->value('pro_name');
            if (empty($data['country'])){
                datamsg(400,'信息错误');
            }
            $data['datavalue'] .= $data['province'];
        }
        if ($data['city_id'] > 0){
            $data['city'] = Db::name('city')->where('id',$data['city_id'])->value('city_name');
            if (empty($data['country'])){
                datamsg(400,'信息错误');
            }
            $data['datavalue'] .= $data['city'];
        }
        if ($data['area_id'] > 0){
            $data['area'] = Db::name('area')->where('id',$data['area_id'])->value('area_name');
            if (empty($data['country'])){
                datamsg(400,'信息错误');
            }
            $data['datavalue'] .= $data['area'];
        }

        if (input('post.id')){
            Db::name('user_address')->where(['id'=>input('post.id'),'uid'=>$uid])->update($data);
            Db::name('user_address')->where('uid',$uid)->where('is_default',1)->where('id','neq',input('post.id'))->update(array('is_default'=>0));
        }else{
            $data['addtime'] = time();
            //是否第一次新增地址
            $re = Db::name('user_address')->where('uid',$uid)->find();
            if (empty($re)){
                $data['is_default'] = 1;//第一次新增地址为默认地址
            }
            Db::name('user_address')->insert($data);
        }
        datamsg(200, '成功');
    }

    //设为默认地址
    public function set(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $uid = $tokenRes['supplier_id'];
        }

        if (!input('post.id')){
            datamsg(400,'缺少参数');
        }
        Db::name('user_address')->where(['uid'=>$uid,'is_default'=>1])->update(['is_default'=>0]);
        Db::name('user_address')->where(['id'=>input('post.id'),'uid'=>$uid])->update(['is_default'=>1]);
        datamsg(200, '成功');
    }

    //删除收货地址
    public function delete(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $uid = $tokenRes['supplier_id'];
        }

        if (!input('post.id')){
            datamsg(400,'缺少参数');
        }
        Db::name('user_address')->where(['id'=>input('post.id'),'uid'=>$uid])->delete();
        datamsg(200,'成功');
    }

    //获取国家
    public function country(){
        $tokenRes = $this->checkToken();
        if($tokenRes['status'] == 400){
            datamsg(400,$tokenRes['mess']);
        }
        $list = Db::name('country')->field('id,country_bname')->where('checked',1)->select();
        datamsg(200, '获取国家信息成功', $list);
    }

    //获取省份
    public function province(){
	    $tokenRes = $this->checkToken();
	    if($tokenRes['status'] == 400){
		    datamsg(400,$tokenRes['mess']);
	    }
        if (input('post.cty_id')){
            $cid = input('post.cty_id');
            $prores = Db::name('province')->field('id,pro_name')
                ->where(['checked'=>1,'cid'=>$cid])->order('sort asc')->select();
            datamsg(200, '获取省份信息成功', $prores);
        }else{
            datamsg(400, '缺少国家参数', array('status'=>400));
        }
    }
    
    //获取城市
    public function city(){
	    $tokenRes = $this->checkToken();
	    if($tokenRes['status'] == 400){
		    datamsg(400,$tokenRes['mess']);
	    }
        if(input('post.pro_id')){
            $pro_id = input('post.pro_id');
            $cityres = Db::name('city')->field('id,city_name')
                ->where(['pro_id'=>$pro_id,'checked'=>1])->order('sort asc, id asc')->select();
	        datamsg(200, '获取城市信息成功', $cityres);
        }else{
	        datamsg(400, '缺少省份参数', array('status'=>400));
        }
    }
    
    //获取区县
    public function area(){
	    $tokenRes = $this->checkToken();
	    if($tokenRes['status'] == 400){
		    datamsg(400,$tokenRes['mess'],$tokenRes['data']);
	    }
        if(input('post.city_id')){
            $city_id = input('post.city_id');
            $areares = Db::name('area')->field('id,area_name')
                ->where(['city_id'=>$city_id,'checked'=>1])->order('sort asc, id asc')->select();
            datamsg(200,'获取区县信息成功',$areares);
        }else{
	        datamsg(400, '缺少城市参数', array('status'=>400));
        }
    }

}
