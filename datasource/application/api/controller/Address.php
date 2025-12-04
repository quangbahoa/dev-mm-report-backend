<?php
namespace app\api\controller;
use app\api\validate\Address as AddressValidate;
use app\Service\LockService;
use think\Cache;
use think\Db;
use think\Log;
use function app\internal\phoneNumberCreate;

class Address extends Common{

    /**
     * 用户默认收货地址
     * @param $shop_id，店铺id
     * @param $cate_id，分类id
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function member_address(){
        $needUserToken = input('post.token') ? 1 : 0;
        $tokenRes = $this->checkToken($needUserToken);
        if($tokenRes['status'] == 400){
            datamsg(400,$tokenRes['mess'],$tokenRes['data']);
        }else{
            $userId = $tokenRes['user_id'] ? $tokenRes['user_id'] : 0;
        }

        $shop_id = input('post.shop_id');
        $cate_id = input('post.cate_id');

        if ($userId > 0){
            $table = 'address';
            $where = ['user_id'=>$userId,'is_default'=>1];
        }else{
            $table = 'shop_shdz';
            $where = ['shop_id'=>$shop_id];
        }

        $address = Db::name($table)
            ->field('country,province,address,cty_id,pro_id')
            ->where($where)
            ->find();
        $price = Db::name('delivery')
            ->where(['cid'=>$address['cty_id'],'pid'=>$address['pro_id'],'shop_id'=>$shop_id,'cate_id'=>$cate_id])
            ->value('price');
        if (empty($price)){
            $price = Db::name('delivery')
                ->where(['cid'=>$address['cty_id'],'shop_id'=>$shop_id,'cate_id'=>$cate_id])
                ->value('price');
        }
        $address['price'] = $price;
        datamsg(200, '获取地址信息成功', $address);
    }

    /**
     * 会员地址列表
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function index(){
	    $tokenRes = $this->checkToken();
	    if($tokenRes['status'] == 400){
		    datamsg(400,$tokenRes['mess'],$tokenRes['data']);
	    }
        $userId = $tokenRes['user_id'];

        $addresses = \app\api\model\Address::fetchListByUserID($userId);

        $resultData = array_map(function(\app\api\model\Address $address) {
            $data = $address->toArray();
            $data['datavalue'] = "{$address->country},{$address->province},{$address->city},{$address->area}";
            return $data;
        }, $addresses);

        datamsg(200, '获取地址信息成功', $resultData);

        $address = Db::name('address')
            ->where('user_id',$userId)
            ->order('is_default desc,addtime desc')
            ->select();
        $address = array_map(function($item) {
            $item['datavalue']= $item['country'] .','.$item['province'] .','.$item['city'].','.$item['area'];
            return $item;
        }, $address);
        datamsg(200, '获取地址信息成功', $address);
    }

    /**
     * 根据国家id获取省市区信息
     * @param $country_id，国家id
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function getCountryArea(){
        $tokenRes = $this->checkToken(0);
        if($tokenRes['status'] == 400){
            datamsg(400,$tokenRes['mess']);
        }
        $country_id = input('post.country_id');
        if (!$country_id) {
            datamsg(400, '缺少参数');
        }
        if(!Cache::get('prores')){
            $prores = Db::name('province')->field('id,pro_name,zm,code')
                ->where('checked',1)
                ->where('cid',$country_id)
                ->order('sort asc')
                ->select();
            Cache::set('prores',$prores);
        }else{
            $prores = Cache::get('prores');
        }
        $country_area = [];
        foreach ($prores as $pro_key=>$prore){
            if(Cache::get('cityres_'.$prore['id'])){
                $cityres = Cache::get('cityres_'.$prore['id']);
            }else{
                $cityres = Db::name('city')->where('pro_id',$prore['id'])
                    ->where('checked',1)
                    ->where('city_zs',1)
                    ->field('id,city_name,zm,code')
                    ->order('sort asc, id asc')
                    ->select();
                Cache::set('cityres_'.$prore['id'],$cityres);
            }
            $country_area[$pro_key]['label'] = $prore['pro_name'];
            $country_area[$pro_key]['value'] = $prore['id'];
            foreach ($cityres as $city_key=>$cityre){
                if(Cache::get('areares_'.$cityre['id'])){
                    $areares = Cache::get('areares_'.$cityre['id']);
                }else{
                    $areares = Db::name('area')
                        ->where('city_id',$cityre['id'])
                        ->where('checked',1)
                        ->field('id,area_name,zm,code')
                        ->order('sort asc, id asc')
                        ->select();
                    Cache::set('areares_'.$cityre['id'],$areares);
                }
                $children_area = [];
                foreach ($areares as $area_key=>$areare){
                    $children_area[$area_key]['label'] = $areare['area_name'];
                    $children_area[$area_key]['value'] = $areare['id'];
                }
                $children_city[$city_key]['label'] = $cityre['city_name'];
                $children_city[$city_key]['value'] = $cityre['id'];
                $children_city[$city_key]['children'] = $children_area;
                $country_area[$pro_key]['children'] = $children_city;
            }
        }
        datamsg(200, '获取地址信息成功', $country_area);
    }

    /**
     * 获取省份
     * @param $country_id，国家id
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function getProVince(){
	    $tokenRes = $this->checkToken();
	    if($tokenRes['status'] == 400){
		    datamsg(400,$tokenRes['mess']);
	    }
        $country_id = input('post.country_id');
        if (!$country_id) {
            datamsg(400, '缺少参数');
        }
        $prores = Db::name('province')
            ->field('id,pro_name,zm,code')
            ->where('checked',1)
            ->where('pro_zs',1)
            ->where('cid',$country_id)
            ->order('sort asc')
            ->select();
        foreach ($prores as $k=>$v){
            $proData[$k+1] = $v;
        }
	    datamsg(200, '获取省份信息成功', $prores);
    }

    /**
     * 获取城市
     * @param $pro_id，省份id
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function getcity(){
	    $tokenRes = $this->checkToken();
	    if($tokenRes['status'] == 400){
		    datamsg(400,$tokenRes['mess']);
	    }
        if(input('post.pro_id')){
            $pro_id = input('post.pro_id');
            $cityres = Db::name('city')
                ->where('pro_id',$pro_id)
                ->where('checked',1)
                ->where('city_zs',1)
                ->field('id,city_name,zm,code')
                ->order('sort asc, id asc')
                ->select();
	        datamsg(200, '获取城市信息成功', $cityres);
        }else{
	        datamsg(400, '缺少省份参数', array('status'=>400));
        }
    }

    /**
     * 获取区县
     * @param $city_id，城市id
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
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

    /**
     * 添加地址
     * @param $country_id，国家id
     * @param $pro_id，省份id
     * @param $city_id，城市id
     * @param $area_id，区县id
     * @param $address，地址
     * @param $phonecode，手机区号
     * @param $phone，手机
     * @param $contacts，联系人姓名
     * @param $is_default，是否默认地址
     * @return void
     */
    public function add()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }

        $userID = $tokenRes['user_id'];

        $lock_key = 'address:add:' . $userID;
        LockService::checkLock($lock_key, 3);

        $validate = new AddressValidate();
        if (!$validate->check(input('post.'))) {
            datamsg(400, $validate->getError(), ['status' => 400], false);
        }
        unset($validate);

        $countryID  = (int)input('post.country_id');
        $provinceID = (int)input('post.pro_id');
        $cityID     = (int)input('post.city_id');
        $areaID     = (int)input('post.area_id') ?: null;
        $address    = trim(input('post.address'));
        $contacts   = trim(input('post.contacts'));
        $phone      = trim(input('post.phone'));
        $phoneCode  = trim(input('post.phonecode'));
        $isDefault  = (bool)input('post.is_default/b');

        $country = (function () use ($countryID) {
            $country = \app\api\model\Country::fetchByID($countryID);
            if (empty($country)) {
                datamsg(400, lang("参数错误"), ['status' => 400]);
            }

            return $country;
        })();

        $province = (function () use ($provinceID, $country) {
            $province = \app\api\model\Province::fetchByID($provinceID);
            if (empty($province) || $province['cid'] != $country->id) {
                datamsg(400, lang("参数错误"), ['status' => 400]);
            }

            return $province;
        })();

        $city = (function () use ($cityID, $province) {
            $city = \app\api\model\City::fetchByID($cityID);
            if (empty($city) || $city['pro_id'] != $province->id) {
                datamsg(400, lang("参数错误"), ['status' => 400]);
            }

            return $city;
        })();

        $area = (function () use ($areaID, $city) {
            if (!$areaID) {
                return null;
            }

            $area = \app\api\model\Area::fetchByID($areaID);
            if (empty($area) || $area['city_id'] != $city->id) {
                datamsg(400, lang("参数错误"), ['status' => 400]);
            }

            return $area;
        })();

        $phoneNumber = (function () use ($phone, $phoneCode) {
            try {
                return phoneNumberCreate($phone, $phoneCode);
            } catch (\Exception $e) {
                datamsg(400, lang("参数错误"), ['status' => 400]);
            }
        })();

        // 启动事务
        Db::startTrans();
        try {
            $address = new \app\api\model\Address([
                'user_id'    => $userID,
                'contacts'   => $contacts,
                'code'       => $phoneNumber->countryCode(),
                'phone'      => $phoneNumber->number(),
                'country_id' => $country->id,
                'cty_id'     => $country->id,
                'country'    => $country->country_bname,
                'pro_id'     => $province->id,
                'province'   => $province->pro_name,
                'city_id'    => $city->id,
                'city'       => $city->city_name,
                'area_id'    => $area ? $area->id : 0,
                'area'       => $area ? $area->area_name : '',
                'address'    => $address,
                'is_default' => $isDefault ? \app\api\model\Address::IS_DEFAULT_TRUE : \app\api\model\Address::IS_DEFAULT_FALSE,
            ]);
            $address->save();

            if ($isDefault) {
                // 设置默认地址
                \app\api\model\Address::setUserDefaultAddress($userID, $address->id);
            }

            // 提交事务
            Db::commit();
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            Log::info($e->getTraceAsString());
            datamsg(400, '增加地址失败', array('status' => 400));
        }

        datamsg(200, '增加地址成功', array('status' => 200));
    }

    /**
     * 获取单个地址信息
     * @param $dz_id，地址id
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function getinfo()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $userId = $tokenRes['user_id'];

        $addressID = (int)input('post.dz_id') ?: null;
        if (!$addressID) {
            datamsg(400, '缺少地址信息', ['status' => 400]);
        }
        $address = \app\api\model\Address::fetchUserByID($userId, $addressID);
        if (!$address) {
            datamsg(400, '找不到相关地址信息', ['status' => 400]);
        }

        $addressData = (function () use ($address) {
            $data                = $address->toArray();
            $country             = \app\api\model\Country::fetchByCountryCode($address->code);
            $data['country_img'] = $country ? $country->country_img : '';
            return $data;
        })();

        datamsg(200, '获取地址成功', [
            'address' => $addressData,
        ]);
    }

    /**
     * 编辑地址
     * @param $country_id，国家id
     * @param $pro_id，省份id
     * @param $city_id，城市id
     * @param $area_id，区县id
     * @param $address，地址
     * @param $phonecode，手机区号
     * @param $phone，手机
     * @param $contacts，联系人姓名
     * @param $is_default，是否默认地址
     * @param $dz_id，地址id
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function edit()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $userID = $tokenRes['user_id'];

        $addressID = (int)input('post.dz_id') ?: null;

        $validate = new AddressValidate();
        if (!$validate->check(input('post.'))) {
            datamsg(400, $validate->getError(), ['status' => 400], false);
        }
        unset($validate);

        $countryID  = (int)input('post.country_id');
        $provinceID = (int)input('post.pro_id');
        $cityID     = (int)input('post.city_id');
        $areaID     = (int)input('post.area_id') ?: null;
        $address    = trim(input('post.address'));
        $contacts   = trim(input('post.contacts'));
        $phone      = trim(input('post.phone'));
        $phoneCode  = trim(input('post.phonecode'));
        $isDefault  = (bool)input('post.is_default/b');

        $userAddress = (function () use ($addressID, $userID) {
            if (!$addressID) {
                datamsg(400, '缺少地址信息', array('status' => 400));
            }

            $address = \app\api\model\Address::fetchByID($addressID);
            if (!$address || $address->user_id != $userID) {
                datamsg(400, '找不到相关地址信息', array('status' => 400));
            }

            return $address;
        })();

        $country = (function () use ($countryID) {
            $country = \app\api\model\Country::fetchByID($countryID);
            if (empty($country)) {
                datamsg(400, lang("参数错误"), ['status' => 400]);
            }

            return $country;
        })();

        $province = (function () use ($provinceID, $country) {
            $province = \app\api\model\Province::fetchByID($provinceID);
            if (empty($province) || $province['cid'] != $country->id) {
                datamsg(400, lang("参数错误"), ['status' => 400]);
            }

            return $province;
        })();

        $city = (function () use ($cityID, $province) {
            $city = \app\api\model\City::fetchByID($cityID);
            if (empty($city) || $city['pro_id'] != $province->id) {
                datamsg(400, lang("参数错误"), ['status' => 400]);
            }

            return $city;
        })();

        $area = (function () use ($areaID, $city) {
            if (!$areaID) {
                return null;
            }

            $area = \app\api\model\Area::fetchByID($areaID);
            if (empty($area) || $area['city_id'] != $city->id) {
                datamsg(400, lang("参数错误"), ['status' => 400]);
            }

            return $area;
        })();

        $phoneNumber = (function () use ($phone, $phoneCode) {
            try {
                return phoneNumberCreate($phone, $phoneCode);
            } catch (\Exception $e) {
                datamsg(400, lang("参数错误"), ['status' => 400]);
            }
        })();

        // 启动事务
        Db::startTrans();
        try {
            $userAddress->save([
                'contacts'   => $contacts,
                'code'       => $phoneNumber->countryCode(),
                'phone'      => $phoneNumber->number(),
                'country_id' => $country->id,
                'cty_id'     => $country->id,
                'country'    => $country->country_bname,
                'pro_id'     => $province->id,
                'province'   => $province->pro_name,
                'city_id'    => $city->id,
                'city'       => $city->city_name,
                'area_id'    => $area ? $area->id : 0,
                'area'       => $area ? $area->area_name : '',
                'address'    => $address,
                'is_default' => $isDefault ? \app\api\model\Address::IS_DEFAULT_TRUE : \app\api\model\Address::IS_DEFAULT_FALSE,
            ]);
            if ($isDefault) {
                // 设置默认地址
                \app\api\model\Address::setUserDefaultAddress($userID, $userAddress->id);
            }

            // 提交事务
            Db::commit();
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            Log::info($e->getTraceAsString());
            datamsg(400, '编辑地址失败', array('status' => 400));
        }

        datamsg(200, '编辑地址成功', array('status' => 200));
    }

    /**
     * 设置默认地址
     * @param $dz_id，地址id
     * @param $is_default，是否默认地址
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function setmoren(){
	    $tokenRes = $this->checkToken();
	    if($tokenRes['status'] == 400){
		    datamsg(400,$tokenRes['mess'],$tokenRes['data']);
	    }

        $userId = $tokenRes['user_id'];

        $addressID = (int)input('post.dz_id') ?: null;

        if (!$addressID) {
            datamsg(400, '缺少地址信息', ['status' => 400]);
        }

        $address = \app\api\model\Address::fetchUserByID($userId, $addressID);
        if (!$address) {
            datamsg(400, '找不到相关地址信息', ['status' => 400]);
        }

        if ($address->isDefault()) {
            datamsg(400, '该地址已为默认地址，请勿重复设置', ['status' => 400]);
        }

        try {
            \app\api\model\Address::setUserDefaultAddress($userId, $addressID);
        } catch (\Exception $e) {
            datamsg(400, '设置默认地址失败', ['status' => 400]);
        }
        datamsg(200, '设置默认地址成功', ['status' => 200]);
    }

    /**
     * 删除地址信息
     * @param $dz_id，地址id
     * @return void
     * @throws \think\Exception
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     * @throws \think\exception\PDOException
     */
    public function del()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }

        $userId = $tokenRes['user_id'];

        $addressID = (int)input('post.dz_id') ?: null;
        if (!$addressID) {
            datamsg(400, '缺少地址信息', ['status' => 400]);
        }

        $address = \app\api\model\Address::fetchUserByID($userId, $addressID);
        if (!$address) {
            datamsg(400, '找不到相关地址信息', ['status' => 400]);
        }

        try {
            $address->delete();
        } catch (\Exception $e) {
            Log::notice($e);
            datamsg(400, '删除地址失败', ['status' => 400]);
        }

        datamsg(200, '删除地址成功', ['status' => 200]);
    }
}
