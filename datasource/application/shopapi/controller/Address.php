<?php
namespace app\shopapi\controller;
use app\shopapi\controller\Common;
use think\Db;

class Address extends Common{

    //获取省份
    public function getpro(){
	    $tokenRes = $this->checkToken();
	    if($tokenRes['status'] == 400){
		    datamsg(400,$tokenRes['mess']);
	    }
        $prores = Db::name('province')->field('id,pro_name,zm,code')->where('checked',1)->where('pro_zs',1)->order('sort asc')->select();
        foreach ($prores as $k=>$v){
            $proData[$k+1] = $v;
        }

	    datamsg(200, '获取省份信息成功', $prores);
    }
    
    //获取城市
    public function getcity(){
	    $tokenRes = $this->checkToken();
	    if($tokenRes['status'] == 400){
		    datamsg(400,$tokenRes['mess']);
	    }

        if(input('post.pro_id')){
            $pro_id = input('post.pro_id');
            $cityres = Db::name('city')->where('pro_id',$pro_id)->where('checked',1)->where('city_zs',1)->field('id,city_name,zm,code')->order('sort asc, id asc')->select();
	        datamsg(200, '获取城市信息成功', $cityres);
        }else{
	        datamsg(400, '缺少省份参数', array('status'=>400));
        }
    }
    
    //获取区县
    public function getarea(){
	    $tokenRes = $this->checkToken();
	    if($tokenRes['status'] == 400){
		    datamsg(400,$tokenRes['mess'],$tokenRes['data']);
	    }
        if(input('post.city_id')){
            $city_id = input('post.city_id');
            $areares = Db::name('area')->where('city_id',$city_id)->where('checked',1)->field('id,area_name,zm,code')->order('sort asc, id asc')->select();
            datamsg(200,'获取区县信息成功',$areares);
        }else{
	        datamsg(400, '缺少城市参数', array('status'=>400));
        }
    }
    


}
