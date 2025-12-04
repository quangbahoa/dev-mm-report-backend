<?php
namespace app\supplieradmin\controller;

use think\Db;

class AdminShdz extends Common{

    public function info(){
        if(request()->isPost()){
            $data = input('post.');
            $data['shop_id'] = 0;
            $dizhis = Db::name('shop_shdz')->where('shop_id',0)->find();
            $country = Db::name('country')->where('id',$data['cty_id'])->value('country_bname');
            $province = Db::name('province')->where('id',$data['pro_id'])->value('pro_name');
            if($dizhis){
                $count = Db::name('shop_shdz')->update(array(
                    'name'=>$data['name'],
                    'telephone'=>$data['telephone'],
                    'country'=>$country,
                    'province'=>$province,
                    'city'=>$data['city'],
                    'area'=>$data['area'],
                    'address'=>$data['address'],
                    'cty_id'=>$data['cty_id'],
                    'pro_id'=>$data['pro_id'],
                    'id'=>$dizhis['id'],
                ));
                if($count !== false){
                    $value = array('status'=>1,'mess'=>'保存成功');
                }else{
                    $value = array('status'=>0,'mess'=>'保存失败');
                }
            }else{
                $lastId = Db::name('shop_shdz')->insert(array(
                    'name'=>$data['name'],
                    'telephone'=>$data['telephone'],
                    'country'=>$country,
                    'province'=>$province,
                    'city'=>$data['city'],
                    'area'=>$data['area'],
                    'address'=>$data['address'],
                    'shop_id'=>$data['shop_id'],
                    'cty_id'=>$data['cty_id'],
                    'pro_id'=>$data['pro_id'],
                ));
                if($lastId){
                    $value = array('status'=>1,'mess'=>'保存成功');
                }else{
                    $value = array('status'=>0,'mess'=>'保存失败');
                }
            }
            return json($value);
        }else{
            $dizhis = Db::name('shop_shdz')->where('shop_id',0)->find();

            $country = Db::name('country')->field('id,country_bname')->select();
            $cid = Db::name('country')->where('country_bname',$dizhis['country'])->value('id');
            $province = Db::name('province')->where('cid',$cid)->field('id,pro_name')->select();

            $this->assign('country', $country);
            $this->assign('province', $province);
            $this->assign('dizhis',$dizhis);
            $this->assign('cid',$cid);
            return $this->fetch();
        }
    }
}