<?php
namespace app\shop\controller;
use app\shop\controller\Common;
use think\Db;

class ShopShdz extends Common{

    public function info(){
        if(request()->isPost()){
            $shop_id = session('shopsh_id');
            $data = input('post.');
            $data['shop_id'] = $shop_id;
            $result = $this->validate($data,'ShopShdz');
            // 因为验证字符串长度用   mb_strlen  所以字符串长度验证要单独写
            if (strlen($data['name']) > 20) {
                $value = array('status' => 0, 'mess' => '收货人姓名最多20个字符');
                return json($value);
            }
            if (strlen($data['address']) > 200) {
                $value = array('status' => 0, 'mess' => '详细地址最多200个字符');
                return json($value);
            }
            if(true !== $result){
                $value = array('status'=>0,'mess'=>$result);
            }else{
                $dizhis = Db::name('shop_shdz')->where('shop_id',$shop_id)->find();
                $country = Db::name('country')->where('id',$data['cty_id'])->value('country_bname');
                $province = Db::name('province')->where('id',$data['pro_id'])->value('pro_name');

                $city_id = $data['city_id'] ?? 0;
                $area_id = $data['area_id'] ?? 0;

                $city_name = $city_id > 0 ? Db::name('city')->where('id', $city_id)->value('city_name') : '';
                $area_name = $area_id > 0 ? Db::name('area')->where('id', $area_id)->value('area_name') : '';

                if($dizhis){
                    $count = Db::name('shop_shdz')->update(array(
                        'name'=>$data['name'],
                        'telephone'=>$data['telephone'],
                        'country'=>$country,
                        'province'=>$province,
                        'city'=>$city_name,
                        'area'=>$area_name,
                        'address'=>$data['address'],
                        'cty_id'=>$data['cty_id'],
                        'pro_id'=>$data['pro_id'],
                        'city_id'=>$city_id,
                        'area_id'=>$area_id,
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
                        'city_id'=>$data['city_id'],
                        'area_id'=>$data['area_id'],
                    ));
                    if($lastId){
                        $value = array('status'=>1,'mess'=>'保存成功');
                    }else{
                        $value = array('status'=>0,'mess'=>'保存失败');
                    }
                }
            }
            return json($value);
        }else{
            $shop_id = session('shopsh_id');
            $dizhis = Db::name('shop_shdz')->where('shop_id',$shop_id)->find();

            $country = Db::name('country')->where(['checked'=>1])->field('id,country_bname')->select();
            $cid = Db::name('country')->where('country_bname',$dizhis['country'])->value('id');
            $province = Db::name('province')->where('cid',$cid)->field('id,pro_name')->select();
            $city = Db::name('city')->where('pro_id',$dizhis['pro_id'])->field('id,city_name')->select();
            $area = Db::name('area')->where('city_id',$dizhis['city_id'])->field('id,area_name')->select();
            $this->assign('country', $country);
            $this->assign('province', $province);
            $this->assign('city', $city);
            $this->assign('area', $area);
            $this->assign('dizhis',$dizhis);
            $this->assign('cid',$cid);
            return $this->fetch();
        }
    }
}
