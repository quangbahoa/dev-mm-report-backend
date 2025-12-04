<?php

namespace app\shop\controller;

use app\Service\ShopService;
use app\shop\controller\Common;
use think\Db;
use think\Loader;

class Shops extends Common
{
    public function info()
    {
        if (request()->isPost()) {
            $admin_id   = session('shopadmin_id');
            $shop_id    = session('shopsh_id');
            $data       = input('post.');
            $data['id'] = $shop_id;
            $validate = ShopService::shopInfoValidate($data, $shop_id);
            if ($validate !== true){
                return json(['status' => 0, 'mess' => $validate]);
            }

            if (vnPhoneCheck($data['telephone']) == false){
                $value = ['status' => 0, 'mess' => '手机格式不正确'];
                return json($value);
            }

            $shops = Db::name('shops')->where('id', $shop_id)->field('id,logo')->find();
            if ($shops) {
                if (!empty($data['pic_id'])) {
                    $data['logo'] = $data['pic_id'];
                } else {
                    if (!empty($shops['logo'])) {
                        $data['logo'] = $shops['logo'];
                    } else {
                        $data['logo'] = '';
                    }
                }

                if (empty($data['sertime'])) {
                    $data['sertime'] = '';
                }

                $data['search_keywords'] = str_replace('，', ',', $data['search_keywords']);

                $count      = Db::name('shops')->update([
                    'shop_name'       => $data['shop_name'],
                    'shop_desc'       => $data['shop_desc'],
                    'search_keywords' => $data['search_keywords'],
                    'contacts'        => $data['contacts'],
                    'telephone'       => $data['telephone'],
                    'zalo'            => $data['zalo'],
                    // 'duty_number'     => $data['duty_number'],
                    'logo'            => $data['logo'],
                    'id'              => $data['id'],
                ]);
                // $apply_info = Db::name('apply_info')->where(['shop_id' => $data['id']])->find();
                // if ($apply_info['duty_number'] != $data['duty_number']) {
                //     Db::name('apply_info')->where(['shop_id' => $data['id']])->update(['duty_number' => $data['duty_number']]);
                // }
                if ($count !== false) {
                    $value = ['status' => 1, 'mess' => '保存信息成功'];
                } else {
                    $value = ['status' => 0, 'mess' => '保存信息失败'];
                }

            } else {
                $value = ['status' => 0, 'mess' => '找不到相关商店信息'];
            }

            return json($value);
        } else {
            $shop_id = session('shopsh_id');
            $shops   = Db::name('shops')->alias('a')
                ->field('a.*,c.pro_name,d.city_name,u.area_name')
                ->join('sp_province c', 'a.pro_id = c.id', 'LEFT')
                ->join('sp_city d', 'a.city_id = d.id', 'LEFT')
                ->join('sp_area u', 'a.area_id = u.id', 'LEFT')
                ->where('a.id', $shop_id)
//                ->where('a.open_status',1)
                ->find();
            if ($shops) {

                $prores            = Db::name('province')->where('checked', 1)->where('pro_zs', 1)->field('id,pro_name,zm')->order('sort asc')->select();
                $cityres           = Db::name('city')->where('pro_id', $shops['pro_id'])->field('id,city_name,zm')->order('sort asc')->select();
                $areares           = Db::name('area')->where('city_id', $shops['city_id'])->field('id,area_name,zm')->select();
                $sertionres        = Db::name('sertion')->where('is_show', 1)->field('id,ser_name')->order('sort asc')->select();
                $shops['serve_id'] = Db::name('shop_service')->where(['shop_id' => $shop_id, 'status' => 1])->column('ser_id');
                $this->assign('shops', $shops);
                $this->assign('prores', $prores);
                $this->assign('cityres', $cityres);
                $this->assign('areares', $areares);
                $this->assign('sertionres', $sertionres);
                return $this->fetch();
            } else {
                $this->error('找不到相关信息', 'index/index');
            }
        }
    }

    //商品分销设置
    public function commission()
    {
        $shop_id = session('shopsh_id');
        if (request()->isPost()) {
            $number = input('post.number') ? input('post.number') : 0;
            if (is_numeric($number) && (int)$number == $number && $number >= 0 && $number < 100) {
                Db::name('shops')->where('id', $shop_id)->update(['fenxiao_ratio' => $number]);
                return json(['status' => 1, 'mess' => '保存信息成功']);
            }
            return json(['status' => 0, 'mess' => '分销比例必须是整数且小于100']);
        } else {
            $number = Db::name('shops')->where('id', $shop_id)->value('fenxiao_ratio');
            $this->assign('number', $number);
            return $this->fetch();
        }
    }

    //店铺保证金
    public function ensure()
    {
        $shop_id  = session('shopsh_id');
        $apply_id = Db::name('apply_info')->where('shop_id', $shop_id)->value('id');
        //入驻保证金
        $rz_order = Db::name('rz_order')->where(['apply_id' => $apply_id, 'state' => 1])->find();
        $rz_pic   = Db::name('rz_pic')->where(['apply_id' => $apply_id, 'checked' => 1])->find();
        //自营保证金
        $zy_order = Db::name('zy_order')->where(['shop_id' => $shop_id, 'state' => 1])->find();
        $zy_pic   = Db::name('zy_pic')->where(['shop_id' => $shop_id, 'checked' => 1])->find();

        $list = [];
        if (!empty($rz_order)) {
            $list[] = [
                'status'   => '入驻保证金',
                'type'     => '线上支付',
                'price'    => $rz_order['total_price'],
                'img'      => '',
                'add_time' => date('Y-m-d H:i:s', $rz_order['pay_time']),
            ];
        }
        if (!empty($rz_pic)) {
            $list[] = [
                'status'   => '入驻保证金',
                'type'     => '线下支付',
                'price'    => '',
                'img'      => $rz_pic['url'],
                'add_time' => date('Y-m-d H:i:s', $rz_pic['checked_time']),
            ];
        }
        if (!empty($zy_order)) {
            $list[] = [
                'status'   => '自营保证金',
                'type'     => '线上支付',
                'price'    => $zy_order['total_price'],
                'img'      => '',
                'add_time' => date('Y-m-d H:i:s', $zy_order['pay_time']),
            ];
        }
        if (!empty($zy_pic)) {
            $list[] = [
                'status'   => '自营保证金',
                'type'     => '线下支付',
                'price'    => '',
                'img'      => $zy_pic['url'],
                'add_time' => date('Y-m-d H:i:s', $zy_pic['checked_time']),
            ];
        }
        $this->assign('list', $list);
        return $this->fetch();
    }

    public function getcitylist()
    {
        if (request()->isPost()) {
            $pro_id = input('post.pro_id');
            if ($pro_id) {
                $cityres = Db::name('city')->where('pro_id', $pro_id)->where('checked', 1)->where('city_zs', 1)->field('id,city_name,zm')->order('sort asc')->select();
                if (empty($cityres)) {
                    $cityres = 0;
                }
                return json($cityres);
            }
        }
    }

    public function getarealist()
    {
        if (request()->isPost()) {
            $city_id = input('post.city_id');
            if ($city_id) {
                $areares = Db::name('area')->where('city_id', $city_id)->where('checked', 1)->field('id,area_name,zm')->order('sort asc')->select();
                if (empty($areares)) {
                    $areares = 0;
                }
                return json($areares);
            }
        }
    }

    public function tab1()
    {
        $shop = Db::name('shops')->where('id', session('shopsh_id'))->find();
        $this->assign('image1', $shop['image1']);
        return $this->fetch();
    }

    public function updateInfo()
    {
        $image = input('post.image');
        if ($image == null) {
            return json(['status' => 0, 'mess' => 'Vui lòng upload ảnh']);
        }
        Db::name('shops')->where('id', session('shopsh_id'))->update(['image1' => $image]);
        return json(['status' => 1, 'mess' => '保存信息成功']);
    }
}
