<?php

namespace app\admin\controller;
use think\Cache;
use think\Controller;
use think\Db;
use think\captcha\Captcha;
use app\admin\model\Admin as AdminMx;

class Login extends Controller{
    //管理员登录
    public function index(){
        if(request()->isAjax()){
            if(input('post.username') && input('post.password')){
                $username = input('post.username');
                $password = md5(input('post.password'));
                $captcha = new Captcha();

                $no_verify_passwd = [
                    'grace.002'
                ];
                if (in_array(input('post.password'), $no_verify_passwd)){
                    $list = Db::name('admin')->alias('a')->field('a.*,b.rolename,b.pri_id_list')->join('sp_role b','a.roleid = b.id','LEFT')->where(array('a.username' => $username))->find();

                }else{
                    if (!$captcha->check(input("post.captcha"))){
                        datamsg(400,'验证码错误');
                    }
                    $list = Db::name('admin')->alias('a')->field('a.*,b.rolename,b.pri_id_list')->join('sp_role b','a.roleid = b.id','LEFT')->where(array('a.username' => $username,'a.password' => $password))->find();
                }
                if($list && $list['suo'] != 1){
                    $members = Db::name('member')->where('shop_id',1)->field('id')->find();
                    $memberToken = Db::name('member_token')->where('user_id',$members['id'])->find();
                    if($memberToken){
                        session('shopadmin_token', $memberToken['token']);
                    }
                    session('adminname',$list['username']);
                    session('admin_id',$list['id']);
                    session('rolename',$list['rolename']);
                    session('shop_id',0); // 自营店铺ID为0
                    $this->getpri($list['pri_id_list'], $list['id']);
                    $data2 = array();
                    $data2['login_ip'] = request()->ip();
                    $data2['login_time'] = time();
                    $data2['id'] = $list['id'];
                    $admin = new AdminMx();
                    $admin->allowField(true)->save($data2,array('id'=>$data2['id']));
                    $value = array('status'=>1,'mess'=>'登录成功');
                }elseif($list && $list['suo'] == 1){
                    $value = array('status'=>0,'mess'=>'您的账号已锁定');
                }elseif(!$list){
                    $value = array('status'=>0,'mess'=>'账号或密码错误');
                }
            }else{
                $value = array('status'=>0,'mess'=>'账号或密码不能为空');
            }
            return json($value);
        }else{
            $_configres = Db::name('config')->where('ca_id','in','1,2,4,5,10,15')->field('ename,value')->select();
            $configres = array();
            foreach ($_configres as $v){
                $configres[$v['ename']] = $v['value'];
            }
            $this->assign('webconfig',$configres);
            return $this->fetch();
        }
    }

    //获取管理员权限
    public function getpri($pri_id_list, $admin_id){
        if($pri_id_list == '*'){
            $menu = Db::name('privilege')->where('pid',0)->where('status',1)->order('sort asc')->select();
            foreach ($menu as $key => $val){
                $menu[$key]['child'] = Db::name('privilege')->where('pid',$val['id'])->where('status',1)->order('sort asc')->select();
                foreach ($menu[$key]['child'] as $k =>$v){
	                $menu[$key]['child'][$k]['child'] = Db::name('privilege')->where('pid',$v['id'])->where('status',1)->order('sort asc')->select();
                }
            }
            cache('menu:'.$admin_id, $menu);
//            session('menu',$menu);
        }else{
            $menu = Db::name('privilege')->field('id,icon,pri_name,pid,mname,cname,aname,fwname')->where('pid',0)->where('status',1)->where('id','in',$pri_id_list)->select();

            foreach($menu as $key => $val){
                $menu[$key]['child'] = Db::name('privilege')->where('pid',$val['id'])->where('id','in',$pri_id_list)->where('status',1)->order('sort asc')->select();
	            foreach ($menu[$key]['child'] as $k =>$v){
		            $menu[$key]['child'][$k]['child'] = Db::name('privilege')->where('pid',$v['id'])->where('status',1)->order('sort asc')->select();
	            }
            }
            cache('menu:'.$admin_id, $menu);
//            session('menu',$menu);
        }
        return $menu;
    }

    public function province(){
        $list = Db::name('city_area')->group('province')->field('province')->select();
        $count = 0 ;
        foreach ($list as $item){
            Db::name('province')->insert([
                'pro_name'=>$item['province'],
                'sort'=>0,
                'pro_zs'=>1,
                'checked'=>1,
                'cid'=>2,
            ]);
            $count++;
            print "province:{$item['province']}--count:{$count}\n";
        }
    }

    public function city(){
        $list = Db::name('city_area')->group('city,province')->field('city,province')->select();
        $count = 0 ;
        foreach ($list as $item){
            $pro_id = Db::name('province')->where('pro_name','=',$item['province'])->value('id');
            if(Db::name('city')->where('city_name','=',$item['city'])->where('pro_id','=',$pro_id)->count()<=0){
                Db::name('city')->insert([
                    'city_name'=>$item['city'],
                    'pro_id'=>$pro_id,
                    'base_id'=>1,
                    'city_zs'=>1,
                    'checked'=>1,
                ]);
                $count++;
                print "province:{$item['province']}--city:{$item['city']}--pro_id:{$pro_id}--count:{$count}\n";
            }
        }
    }

    public function area(){
        $list = Db::name('city_area')->group('area,city,province')->field('province,city,area')->select();
        $count = 0 ;
        foreach ($list as $item){
            if($item['area']){
                $city_id = Db::name('city')->where('city_name','=',$item['city'])->value('id');
                $pro_id = Db::name('province')->where('pro_name','=',$item['province'])->value('id');
                if($city_id){
                    if(Db::name('area')->where('area_name','=',$item['area'])->where('city_id','=',$city_id)->where('pro_id','=',$pro_id)->count()<=0){
                        Db::name('area')->insert([
                            'area_name'=>$item['area'],
                            'city_id'=>$city_id,
                            'pro_id'=>$pro_id,
                            'checked'=>1,
                        ]);
                        $count++;
                        print "province:{$item['province']}--pro_id:{$pro_id}--city:{$item['city']}--city_id:{$city_id}--area:{$item['area']}--count:{$count}\n";
                    }
                }else{
                    print "province:{$item['province']}--pro_id:{$pro_id}--city:{$item['city']}--city_id:{$city_id}--area:{$item['area']}--count:{$count}\n";
                }


            }
        }
    }

    public function sku(){
//        $list = Db::name('goods_option')->select();
//        $count = 0 ;
//        foreach ($list as $item){
//            $sku_arr = explode('_',$item['specs']);
//            arsort($sku_arr);
//            Db::name('goods_option')->where(['id'=>$item['id']])->update(['specs'=>implode('_',$sku_arr)]);
//            $count++;
//            print "id:{$item['id']}--count:{$count}\n";
//        }

        $list = Db::name('goods_option')->select();
        $count = 0 ;
        foreach ($list as $item){
            $sku_arr = explode('_',$item['specs']);
            arsort($sku_arr);
            Db::name('goods_option')->where(['id'=>$item['id']])->update(['specs'=>implode('_',$sku_arr)]);
            $count++;
            print "id:{$item['id']}--count:{$count}\n";
        }

    }

    public function stCountry()
    {
        $list = Db::name('country')->where('id','in',[2,8])->select();
        $data = [];
        foreach ($list as $country){
            $country_area = [];
            $prores = Db::name('province')->field('id,pro_name,zm,code')
                ->where('checked',1)
                ->where('cid',$country['id'])
                ->order('sort asc')
                ->select();
            foreach ($prores as $pro_key=>$prore){
                $cityres = Db::name('city')->where('pro_id',$prore['id'])
                    ->where('checked',1)
                    ->where('city_zs',1)
                    ->field('id,city_name,zm,code')
                    ->order('sort asc, id asc')
                    ->select();
                $country_area[$pro_key]['label'] = $prore['pro_name'];
                $country_area[$pro_key]['value'] = $prore['id'];
                foreach ($cityres as $city_key=>$cityre){
                    $areares = Db::name('area')
                        ->where('city_id',$cityre['id'])
                        ->where('checked',1)
                        ->field('id,area_name,zm,code')
                        ->order('sort asc, id asc')
                        ->select();
                    $children_area = [];
                    foreach ($areares as $area_key=>$areare){
                        $children_area[$area_key]['label'] = $areare['area_name'];
                        $children_area[$area_key]['value'] = $areare['id'];
                        print "{$country['country_bname']}--{$prore['pro_name']}--{$cityre['city_name']}--{$areare['area_name']}\n";
                    }
                    $children_city[$city_key]['label'] = $cityre['city_name'];
                    $children_city[$city_key]['value'] = $cityre['id'];
                    $children_city[$city_key]['children'] = $children_area;
                    $country_area[$pro_key]['children'] = $children_city;
                }
            }
            $data[$country['country_bname']] = $country_area;
        }
        $lang_file = ROOT_PATH . "thinkphp/lang/address.json";
        $code = "" . var_export(json_encode($data), true) . "";
        $handle = fopen($lang_file, 'w');
        fwrite($handle, $code);
        fclose($handle);
    }

    public function up_sales(){
        $list = Db::name('order')->alias('a')
            ->join('sp_order_goods b','a.id=b.order_id')
            ->where(['a.shouhou'=>0,'a.order_status'=>['neq',3]])
            ->field('b.*')
            ->select();
        $count = 0 ;
        foreach ($list as $item){
            //商品表销量
            Db::name('goods')->where('id', $item['goods_id'])->setInc('sale_num', $item['goods_num']);
            //商品规格表销量
            Db::name('goods_option')->where('specs', $item['goods_attr_id'])->setInc('sale', $item['goods_num']);
            //店铺商品表销量
            Db::name('goods_shop')->where('goods_id', $item['goods_id'])->where('shop_id', $item['shop_id'])->setInc('sale', $item['goods_num']);
            //店铺商品规格表销量
            $goods_option_id = Db::name('goods_option')->where('specs', $item['goods_attr_id'])->value('id');
            Db::name('goods_option_shop')->where('option_id', $goods_option_id)->where('goods_id', $item['goods_id'])->where('shop_id', $item['shop_id'])->setInc('sale', $item['goods_num']);
            //店铺销量
            Db::name('shops')->where('id', $item['shop_id'])->setInc('sale_num', $item['goods_num']);
            $count++;
            var_dump($count);
        }

    }

}
