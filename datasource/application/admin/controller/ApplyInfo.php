<?php
namespace app\admin\controller;

use app\admin\controller\Common;
use app\api\controller\Common as CommonController;
use app\Service\MailService;
use think\Db;

class ApplyInfo extends Common
{
    public function lst()
    {
        $where     = [];
        $filter    = input('filter') ? input('filter') : 10;
        $keyword   = input('keyword') ? input('keyword') : '';
        $starttime = input('starttime') ? input('starttime') : '';
        $endtime   = input('endtime') ? input('endtime') : '';
        switch ($filter) {
            case 1:
                //待审核
                $where['checked'] = ['=', 0];
                break;
            case 2:
                //已审核
                $where['checked'] = ['=', 1];
                break;
            case 3:
                //已拒绝
                $where['checked'] = ['=', 2];
                break;
        }


        if ($keyword) {
            $where['shop_name'] = ['like', '%' . $keyword . '%'];
        }

        $where_time = '';
        if ($starttime != '' && $endtime != '') {
            $starttime = strtotime($starttime);
            $endtime   = strtotime($endtime);
            if ($starttime >= $endtime) {
                datamsg(400, '开始时间需小于结束时间');
            }
            $where_time = "(apply_time >= {$starttime} AND apply_time <= {$endtime}) OR (checked_time >= {$starttime} AND checked_time <= {$endtime})";
        } elseif ($starttime != '' && $endtime == '') {
            $starttime  = strtotime($starttime);
            $where_time = "apply_time >= $starttime OR checked_time >= $starttime";
        } elseif ($starttime == '' && $endtime != '') {
            $endtime    = strtotime($endtime);
            $where_time = "apply_time <= {$endtime} OR checked_time <= $endtime";
        }

        $list = Db::name('apply_info')
            ->where($where)
            ->where($where_time)
            ->order('apply_time desc')
            ->paginate(25)
            ->each(function ($v) {
                $v['cate_name'] = Db::name('manage_apply')->alias('a')
                    ->join('sp_category_lang b', 'a.cate_id = b.cate_id', 'LEFT')
                    ->field('b.cate_name')
                    ->where('a.apply_id', $v['id'])
                    ->where('b.lang_id', 12)
                    ->column('cate_name');
                $v['cate_name'] = implode(',', $v['cate_name']);
                return $v;
            });
        $page = $list->render();

        if (input('page')) {
            $pnum = input('page');
        } else {
            $pnum = 1;
        }

        $this->assign([
            'list'      => $list,
            'page'      => $page,
            'pnum'      => $pnum,
            'filter'    => $filter,
            'keyword'   => $keyword,
            'starttime' => $starttime,
            'endtime'   => $endtime,
        ]);
        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        } else {
            return $this->fetch('lst');
        }
    }

    //审核,详情
    public function checked()
    {
        if (request()->isPost()) {
            if (input('post.id') === null) {
                return json(['status' => 0, 'mess' => '参数错误，设置失败']);
            }

            if (input('post.checked') === null || !in_array(input('post.checked'), [1, 2])) {
                return json(['status' => 0, 'mess' => '参数错误，设置失败']);
            }

            $apply_info = Db::name('apply_info')
                ->where('id', (int)input('post.id'))
                ->where('checked', 0)
                ->find();
            if (!$apply_info) {
                return json(['status' => 0, 'mess' => '参数错误，设置失败']);
            }

            $checked = (int)input('post.checked');
            if ($checked === 1) {
                // 查看是否设置了店铺入驻保证金
                $apply_config      = Db::name('apply_config')->where(['id' => 1, 'status' => 1])->find();
                $shop_service_rate = Db::name('config')->where('ename', 'shop_service_rate')->value('value');
                // 启动事务
                Db::startTrans();
                try {
                    if ($apply_config === null || (int)$apply_config['amount'] === 0) {
                        // 保证金未设置或者为0,通过审核直接创建店铺


                        // 添加店铺信息
                        $shop_id = Db::name('shops')->insertGetId([
                            'shop_name'    => $apply_info['shop_name'],
                            'duty_number'  => $apply_info['duty_number'],
                            'recode'       => createShopInviteCode(), // 生成邀请码
                            'contacts'     => (int)$apply_info['apply_type'] === 1 ? $apply_info['contacts'] : $apply_info['faren_name'],
                            'telephone'    => (int)$apply_info['apply_type'] === 1 ? $apply_info['telephone'] : $apply_info['fixed_phone'],
                            'logo'         => $apply_info['logo'],
                            'goods_fen'    => 5,
                            'fw_fen'       => 5,
                            'wuliu_fen'    => 5,
                            'zonghe_fen'   => 5,
                            'shop_leixing' => 2,
                            'addtime'      => time(),
                            'service_rate' => $shop_service_rate,
                        ]);

                        if ($apply_info['invite_code'] !== '') {
                            $invite_shops = Db::name('shops')->where('recode', $apply_info['invite_code'])->find();
                            if ($invite_shops !== null) {
                                Db::name('shop_recommend')->insert([
                                    'shop_id'  => $shop_id,
                                    'pid'      => $invite_shops['id'],
                                    'add_time' => time(),
                                ]);
                            }
                        }


                        // 添加商家经营分类
                        $cate_id = Db::name('manage_apply')->where('apply_id', $apply_info['id'])->value('cate_id');
                        // 添加经营类目申请审核通过信息
                        Db::name('manage_cate')->insert([
                            'shop_id'      => $shop_id,
                            'cate_id'      => $cate_id,
                            'checked'      => 1,
                            'apply_time'   => $apply_info['apply_time'],
                            'checked_time' => time(),
                        ]);
                        $categories = Db::name('category')->field('id,cate_name,pid')->order('sort asc')->select();
                        $cateIds    = get_all_child($categories, $cate_id);
                        $cateIds[]  = $cate_id;
                        foreach ($cateIds as $cateId) {
                            Db::name('shop_management')->insert(['shop_id' => $shop_id, 'cate_id' => $cateId]);
                        }

                        // 添加店铺钱包
                        Db::name('shop_wallet')->insert(['shop_id' => $shop_id]);

                        // 更新审核信息
                        Db::name('apply_info')
                            ->where('id', $apply_info['id'])
                            ->update([
                                'shop_id'      => $shop_id,
                                'checked'      => $checked,
                                'checked_time' => time(),
                            ]);
                        // 更新买家账号关联店铺id
                        Db::name('shop_admin')
                            ->where('id', $apply_info['shop_admin_id'])
                            ->update([
                                'shop_id'   => $shop_id,
                                'rz_pay'    => 2,
                                'rz_amount' => 0,
                            ]);
                        // 更新买家账号关联店铺id
                        Db::name('member')
                            ->where('id', $apply_info['user_id'])
                            ->update(['shop_id' => $shop_id]);
                    } else {
                        //设置了店铺保证金,更改入驻审核状态
                        Db::name('apply_info')->update([
                            'checked'      => $checked,
                            'checked_time' => time(),
                            'id'           => $apply_info['id'],
                        ]);
                    }
                    // 提交事务
                    Db::commit();
                    ys_admin_logs('审核通过商家申请', 'apply_info', $apply_info['id']);

                    //发送邮件
                    MailService::sellerApproved($apply_info['user_id']);
                    return json(['status' => 1, 'mess' => '设置成功']);
                } catch (\Exception $e) {
                    // 回滚事务
                    Db::rollback();

                    return json(['status' => 0, 'mess' => '设置失败', ['msg' => $e->getMessage()]]);
                }
            } else {
                if (input('post.remarks') === null) {
                    return json(['status' => 0, 'mess' => '请填写失败原因']);
                }

                $count = Db::name('apply_info')
                    ->update([
                        'checked'      => $checked,
                        'remarks'      => (string)input('post.remarks'),
                        'checked_time' => time(),
                        'id'           => $apply_info['id'],
                    ]);
                if ($count > 0) {
                    ys_admin_logs('拒绝商家申请', 'apply_info', $apply_info['id']);
                    //发送邮件
                    MailService::sellerRejected($apply_info['user_id'], (string)input('post.remarks'));
                    return json(['status' => 1, 'mess' => '设置成功']);
                } else {
                    return json(['status' => 0, 'mess' => '设置失败']);
                }
            }
        } else {
            $id   = input('apply_id');
            $info = Db::name('apply_info')->where('id', $id)->find();

            $cids    = Db::name('manage_apply')->where('apply_id', $id)->column('cate_id');
            $cateres = Db::name('category')->whereIn('id', $cids)->select();
            foreach ($cateres as &$item) {
                $item['cate_name'] = Db::name('category_lang')->where('cate_id', $item['id'])->where('lang_id', 12)->value('cate_name');
            }
            $this->assign('applys', $info);
            $this->assign('cateres', $cateres);

            return $this->fetch();
        }
    }

    //添加入驻申请
    public function comapply()
    {
        if (request()->isPost()) {
            $data = input('post.');
            if ($data['apply_type'] == 1) {
                $result = $this->validate($data, 'ComapplyInfo.user');
            } else {
                $result = $this->validate($data, 'ComapplyInfo.company');
            }
            if (true !== $result) {
                return json(['status' => 0, 'mess' => $result]);
            }

            $user_info = Db::name('member')->where('phone', $data['mobile'])->whereOr('email', $data['email'])->find();
            $shop_info = Db::name('shop_admin')->where('phone', $data['mobile'])->find();
            if (!empty($user_info) || !empty($shop_info)) {
                return json(['status' => 0, 'mess' => '手机号或邮箱已存在']);
            }

            //分类
            $cid = array_unique($data['goods_id']);
            foreach ($cid as $v) {
                $cates = Db::name('category')->where(['id' => $v, 'pid' => 0, 'is_show' => 1])->field('id')->find();
                if (!$cates) {
                    return json(['status' => 0, 'mess' => '经营类目信息有误，申请失败']);
                }
            }

            // 启动事务
            Db::startTrans();
            try {
                $shop_service_rate = Db::name('config')->where('ename', 'shop_service_rate')->value('value');
                //创建店铺
                $shop_id = Db::name('shops')->insertGetId([
                    'shop_name'    => $data['shop_name'],
                    'duty_number'  => $data['duty_number'],
                    'recode'       => createShopInviteCode(), // 生成邀请码
                    'contacts'     => $data['apply_type'] == 1 ? $data['contacts'] : $data['faren_name'],
                    'telephone'    => $data['apply_type'] == 1 ? $data['telephone'] : $data['fixed_phone'],
                    'logo'         => $data['logo'],
                    'goods_fen'    => 5,
                    'fw_fen'       => 5,
                    'wuliu_fen'    => 5,
                    'zonghe_fen'   => 5,
                    'shop_leixing' => 2,
                    'addtime'      => time(),
                    'service_rate' => $shop_service_rate,
                ]);
                if ($data['invite_code']) {
                    $invite_shops = Db::name('shops')->where(['recode' => $data['invite_code']])->find();
                    if ($invite_shops) {
                        Db::name('shop_recommend')->insert([
                            'shop_id'  => $shop_id,
                            'pid'      => $invite_shops['id'],
                            'add_time' => time(),
                        ]);
                    }
                }
                //添加店铺钱包
                Db::name('shop_wallet')->insert(['shop_id' => $shop_id]);

                //创建商家管理员
                $shop_admin_id = Db::name('shop_admin')->insertGetId([
                    'phone'     => $data['mobile'],
                    'shop_id'   => $shop_id,
                    'password'  => md5(md5($data['password'])),
                    'paypwd'    => md5(md5($data['password'])),
                    'addtime'   => time(),
                    'user_name' => $data['mobile'],
                    'rz_pay'    => 2,
                    'rz_amount' => 0,
                ]);

                //创建用户
                $user_id = Db::name('member')->insertGetId([
                    'user_name'     => 'M' . date('Ymd') . rand(1000, 9999),
                    'recode'        => createMemberInviteCode(), // 生成邀请码
                    'email'         => $data['email'],
                    'phone'         => $data['mobile'],
                    'password'      => md5(md5($data['password'])),
                    'paypwd'        => md5(md5($data['password'])),
                    'shop_id'       => $shop_id,
                    'shop_admin_id' => $shop_admin_id,
                    'regtime'       => time(),
                    'register_type' => 6,
                    'qrcodeurl'     => '',
                    'last_login_ip' => getIP(),
                ]);
                Db::name('member_token')->insert(['token' => settoken(), 'user_id' => $user_id]);
                Db::name('wallet')->insert(['price' => 0, 'user_id' => $user_id]);
                Vendor('phpqrcode.phpqrcode');
                //生成二维码图片
                $object = new \QRcode();
                $imgrq  = date('Ymd', time());
                if (!is_dir("./uploads/memberqrcode/" . $imgrq)) {
                    mkdir("./uploads/memberqrcode/" . $imgrq);
                }
                $weburl      = Db::name('config')->where('ca_id', 5)->where('ename', 'weburl')->field('value')->find();
                $url         = $weburl['value'] . "/index/mobile/index.html?member_recode=" . settoken();
                $imgfilepath = "./uploads/memberqrcode/" . $imgrq . "/qrcode_" . $user_id . ".jpg";
                $object->png($url, $imgfilepath, 'L', 10, 2);
                $imgurlfile = "uploads/memberqrcode/" . $imgrq . "/qrcode_" . $user_id . ".jpg";
                Db::name('member')->update(['qrcodeurl' => $imgurlfile, 'headimgurl' => url_format(''), 'id' => $user_id]);

                //绑定商家和用户
                Db::name('shop_admin')->where('id', $shop_admin_id)->update(['user_id' => $user_id]);

                if ($data['apply_type'] == 1) {
                    $apply_id = Db::name('apply_info')->insertGetId([
                        'shop_name'     => $data['shop_name'],
                        'duty_number'   => $data['duty_number'],
                        'logo'          => $data['logo'],
                        'apply_type'    => $data['apply_type'],
                        'contacts'      => $data['contacts'],
                        'telephone'     => $data['telephone'],
                        'sfz_num'       => $data['sfz_num'],
                        'sfzz_pic'      => $data['sfzz_pic'],
                        'sfzb_pic'      => $data['sfzb_pic'],
                        'checked'       => 1,
                        'apply_time'    => time(),
                        'checked_time'  => time(),
                        'user_id'       => $user_id,
                        'shop_admin_id' => $shop_admin_id,
                        'shop_id'       => $shop_id,
                    ]);
                } else {
                    $apply_id = Db::name('apply_info')->insertGetId([
                        'shop_name'     => $data['shop_name'],
                        'duty_number'   => $data['duty_number'],
                        'logo'          => $data['logo'],
                        'apply_type'    => $data['apply_type'],
                        'com_name'      => $data['com_name'],
                        'faren_name'    => $data['faren_name'],
                        'fixed_phone'   => $data['fixed_phone'],
                        'zhizhao'       => $data['zhizhao'],
                        'zhizhao_two'   => $data['zhizhao_two'],
                        'checked'       => 1,
                        'apply_time'    => time(),
                        'checked_time'  => time(),
                        'user_id'       => $user_id,
                        'shop_admin_id' => $shop_admin_id,
                        'shop_id'       => $shop_id,
                    ]);
                }

                foreach ($cid as $val) {
                    Db::name('manage_apply')->insert(['cate_id' => $val, 'apply_id' => $apply_id, 'apply_time' => time()]);
                }

                //添加商家经营分类
                $cate_id = Db::name('manage_apply')->where('apply_id', $apply_id)->value('cate_id');
                // 添加经营类目申请审核通过信息
                Db::name('manage_cate')->insert([
                    'shop_id'      => $shop_id,
                    'cate_id'      => $cate_id,
                    'checked'      => 1,
                    'apply_time'   => time(),
                    'checked_time' => time(),
                ]);
                $categories = Db::name('category')->field('id,cate_name,pid')->order('sort asc')->select();
                $cateIds    = get_all_child($categories, $cate_id);
                $cateIds[]  = $cate_id;
                foreach ($cateIds as $cateId) {
                    Db::name('shop_management')->insert(['shop_id' => $shop_id, 'cate_id' => $cateId]);
                }

                // 提交事务
                Db::commit();
                $value = ['status' => 1, 'mess' => '创建成功'];
            } catch (\Exception $e) {
                // 回滚事务
                Db::rollback();
                $value = ['status' => 0, 'mess' => '创建失败'];
            }
            return json($value);
        } else {
            return $this->fetch();
        }
    }

    public function getcitylist()
    {
        if (request()->isPost()) {
            $pro_id = input('post.pro_id');
            if ($pro_id) {
                $cityres = Db::name('city')->where('pro_id', $pro_id)->field('id,city_name,zm')->order('sort asc')->select();
                if (empty($cityres)) {
                    $cityres = 0;
                }
                return $cityres;
            }
        }
    }

    public function getarealist()
    {
        if (request()->isPost()) {
            $city_id = input('post.city_id');
            if ($city_id) {
                $areares = Db::name('area')->where('city_id', $city_id)->field('id,area_name,zm')->order('sort asc')->select();
                if (empty($areares)) {
                    $areares = 0;
                }
                return $areares;
            }
        }
    }

    public function qht()
    {
        if (request()->isPost()) {
            if (input('post.id')) {
                if (in_array(input('post.qht'), [0, 1])) {
                    $id     = input('post.id');
                    $qht    = input('post.qht');
                    $applys = Db::name('apply_info')->where('id', $id)->where('checked', 1)->where('qht', 0)->where('state', 0)->where('complete', 0)->find();
                    if ($applys) {
                        if ($qht == 1) {
                            $shop_is_earnest = $this->webconfig['shop_is_earnest'] == "1" ? 0 : 2;         //店铺是否需要缴纳保证金 等于2不需要缴纳保证金
                            $count           = Db::name('apply_info')->update(['qht' => $qht, 'qht_time' => time(), 'id' => $id, 'state' => $shop_is_earnest]);
                        } else {
                            $count = Db::name('apply_info')->update(['qht' => $qht, 'id' => $id]);
                        }

                        if ($count !== false) {
                            if ($qht == 1) {
                                ys_admin_logs('编辑商家已签合同', 'apply_info', $id);
                            } else {
                                ys_admin_logs('编辑商家未签合同', 'apply_info', $id);
                            }
                            $value = ['status' => 1, 'mess' => '设置成功'];
                        } else {
                            $value = ['status' => 0, 'mess' => '设置失败'];
                        }
                    } else {
                        $value = ['status' => 0, 'mess' => '参数错误，设置失败'];
                    }
                } else {
                    $value = ['status' => 0, 'mess' => '参数错误，设置失败'];
                }
            } else {
                $value = ['status' => 0, 'mess' => '参数错误，设置失败'];
            }
            return json($value);
        } else {
            if (input('apply_id') && input('filter')) {
                if (in_array(input('filter'), [1, 2, 3, 4, 5, 6, 10])) {
                    $id     = input('apply_id');
                    $applys = Db::name('apply_info')->alias('a')->field('a.*,b.industry_name,c.pro_name,d.city_name,u.area_name')->join('sp_industry b', 'a.indus_id = b.id', 'LEFT')->join('sp_province c', 'a.pro_id = c.id', 'LEFT')->join('sp_city d', 'a.city_id = d.id', 'LEFT')->join('sp_area u', 'a.area_id = u.id', 'LEFT')->where('a.id', $id)->where('a.checked', 1)->where('a.qht', 0)->where('a.state', 0)->where('a.complete', 0)->find();
                    if ($applys) {
                        $manageres = Db::name('manage_apply')->where('apply_id', $applys['id'])->field('cate_id')->select();
                        $managearr = [];
                        foreach ($manageres as $v) {
                            $managearr[] = $v['cate_id'];
                        }
                        $managearr    = implode(',', $managearr);
                        $cateres      = Db::name('category')->where('id', 'in', $managearr)->where('pid', 0)->field('id,cate_name')->order('sort asc')->select();
                        $ziliaopicres = Db::name('apply_ziliaopic')->where('apply_id', $applys['id'])->select();
                        if (input('s')) {
                            $this->assign('search', input('s'));
                        }
                        $this->assign('pnum', input('page'));
                        $this->assign('filter', input('filter'));
                        $this->assign('applys', $applys);
                        $this->assign('cateres', $cateres);
                        $this->assign('ziliaopicres', $ziliaopicres);
                        return $this->fetch();
                    } else {
                        $this->error('参数错误');
                    }
                } else {
                    $this->error('参数错误');
                }
            } else {
                $this->error('缺少参数');
            }
        }
    }

    public function complete()
    {
        if (request()->isPost()) {
            if (input('post.id')) {
                if (in_array(input('post.complete'), [0, 1])) {
                    $id       = input('post.id');
                    $complete = input('post.complete');
                    $applys   = Db::name('apply_info')->where('id', $id)->where('checked', 1)->where('qht', 1)->where('complete', 0)->find();
                    if ($applys) {
                        $is_earnest = $this->webconfig['shop_is_earnest'];//标记后台是否开启了保证金
                        if ($is_earnest == "1") {
                            $rzorders = Db::name('rz_order')->where('apply_id', $applys['id'])->where('user_id', $applys['user_id'])->field('id,state')->find();
                            if (empty($rzorders) && $applys['state'] == 2) {   //后台有可能前面没有开启缴纳保证金设置,这时用户已经提交了申请
                                $rzorders['state'] = 1;
                            }
                        } else {
                            $rzorders['state'] = 1;
                        }
//                         $rzorders = Db::name('rz_order')->where('apply_id',$applys['id'])->where('user_id',$applys['user_id'])->field('id,state')->find();
                        $manageres = Db::name('manage_apply')->where('apply_id', $applys['id'])->field('cate_id,apply_time')->select();
                        if ($rzorders && $rzorders['state'] == 1 && $manageres) {

                            $members = Db::name('member')->where('id', $applys['user_id'])->where('checked', 1)->field('id,phone,email,password')->find();
                            if ($members) {

                                if (empty($members['phone']) && empty($members['email'])) {
                                    return json(['status' => 0, 'mess' => '用户手机号和邮箱都为空']);
                                }

                                if ($complete == 1) {
                                    // 启动事务
                                    Db::startTrans();
                                    try {
                                        $shop_id = Db::name('shops')->insertGetId([
                                            'shop_name'       => $applys['shop_name'],
                                            'logo'            => $applys['logo'],
                                            'indus_id'        => $applys['indus_id'],
                                            'recode'          => createShopInviteCode(), // 生成店铺邀请码
                                            'contacts'        => $applys['contacts'],
                                            'telephone'       => $applys['telephone'],
                                            'shop_desc'       => $applys['shop_desc'],
                                            'pro_id'          => $applys['pro_id'],
                                            'city_id'         => $applys['city_id'],
                                            'area_id'         => $applys['area_id'],
                                            'shengshiqu'      => $applys['shengshiqu'],
                                            'address'         => $applys['address'],
                                            'settlement_date' => $applys['settlement_date'],
                                            'service_rate'    => $applys['service_rate'],
                                            'open_status'     => 1,
                                            'addtime'         => time(),
                                            'agent_id'        => $applys['agent_id'],
                                        ]);

                                        if ($shop_id) {
                                            foreach ($manageres as $v) {
                                                Db::name('manage_cate')->insert([
                                                    'shop_id'      => $shop_id, 'cate_id' => $v['cate_id'],
                                                    'checked'      => 1, 'apply_time' => $v['apply_time'],
                                                    'checked_time' => time(),
                                                ]);
                                            }
                                            Db::name('shop_wallet')->insert([
                                                'price' => 0, 'shop_id' => $shop_id,
                                            ]);

                                            if ($members['phone']) {
                                                $shop_admin_where['phone'] = $members['phone'];
                                                $user_name                 = $shop_admin_where['phone'];
                                            } else {
                                                $shop_admin_where['user_name'] = $members['email'];
                                                $user_name                     = $shop_admin_where['user_name'];
                                            }

                                            if ($members['phone']) {
                                                if (Db::name('shop_admin')->where('phone',
                                                    $members['phone'])->find()) {
                                                    return json([
                                                        'status' => 0,
                                                        'mess'   => "该用户【{$applys['user_id']}】的手机号【{$members['phone']}】已申请开通过店铺，申请店铺手机为【{$applys['telephone']}】",
                                                    ]);
                                                }
                                            } else {
                                                if (Db::name('shop_admin')->where('user_name',
                                                    $user_name)->find()) {
                                                    return json([
                                                        'status' => 0, 'mess' => "用户【{$user_name}】已开通过店铺",
                                                    ]);
                                                }
                                            }

                                            Db::name('shop_admin')->insert([
                                                'phone'       => $members['phone'],
                                                'password'    => !empty($members['password']) ? $members['password'] : md5('123456'),
                                                'xieyi'       => 1,
                                                'addtime'     => time(),
                                                'open_status' => 1,
                                                'shop_id'     => $shop_id,
                                                'user_name'   => $user_name,
                                            ]);
                                            // 把商家id更新到关联的用户表里面
                                            Db::name('member')->update([
                                                'shop_id' => $shop_id, 'id' => $members['id'],
                                            ]);
                                            // Db::name('rz_order')->update(array('shop_id'=>$shop_id,'id'=>$rzorders['id']));
                                            Db::name('apply_info')->update([
                                                'complete' => $complete, 'complete_time' => time(),
                                                'shop_id'  => $shop_id, 'id' => $id,
                                            ]);
                                        }
                                        // 提交事务
                                        Db::commit();
                                        ys_admin_logs('编辑商家已开通', 'apply_info', $id);
                                        $value = ['status' => 1, 'mess' => '设置成功'];
                                    } catch (\Exception $e) {
                                        // 回滚事务
                                        Db::rollback();
                                        $value = [
                                            'status' => 0, 'mess' => '设置失败，错误信息：' . $e->getMessage(),
                                        ];
                                    }
                                } else {
                                    $count = Db::name('apply_info')->update(['complete' => $complete, 'id' => $id]);
                                    if ($count !== false) {
                                        ys_admin_logs('编辑商家未开通', 'apply_info', $id);
                                        $value = ['status' => 1, 'mess' => '设置成功'];
                                    } else {
                                        $value = ['status' => 0, 'mess' => '设置失败'];
                                    }
                                }
                            } else {
                                $value = ['status' => 0, 'mess' => '参数错误，设置失败'];
                            }
                        } else {
                            $value = ['status' => 0, 'mess' => '参数错误，设置失败'];
                        }

                    } else {
                        $value = ['status' => 0, 'mess' => '参数错误，设置失败'];
                    }
                } else {
                    $value = ['status' => 0, 'mess' => '参数错误，设置失败'];
                }
            } else {
                $value = ['status' => 0, 'mess' => '参数错误，设置失败'];
            }
            return json($value);
        } else {
            if (input('apply_id') && input('filter')) {
                if (in_array(input('filter'), [1, 2, 3, 4, 5, 6, 10])) {
                    $id     = input('apply_id');
                    $applys = Db::name('apply_info')->alias('a')->field('a.*,b.industry_name,c.pro_name,d.city_name,u.area_name')->join('sp_industry b', 'a.indus_id = b.id', 'LEFT')->join('sp_province c', 'a.pro_id = c.id', 'LEFT')->join('sp_city d', 'a.city_id = d.id', 'LEFT')->join('sp_area u', 'a.area_id = u.id', 'LEFT')->where('a.id', $id)->where('a.checked', 1)->where('a.qht', 1)->where('a.complete', 0)->find();
                    if ($applys) {
                        $manageres = Db::name('manage_apply')->where('apply_id', $applys['id'])->field('cate_id')->select();
                        $managearr = [];
                        foreach ($manageres as $v) {
                            $managearr[] = $v['cate_id'];
                        }
                        $managearr    = implode(',', $managearr);
                        $cateres      = Db::name('category')->where('id', 'in', $managearr)->where('pid', 0)->field('id,cate_name')->order('sort asc')->select();
                        $ziliaopicres = Db::name('apply_ziliaopic')->where('apply_id', $applys['id'])->select();
                        if (input('s')) {
                            $this->assign('search', input('s'));
                        }
                        $this->assign('pnum', input('page'));
                        $this->assign('filter', input('filter'));
                        $this->assign('applys', $applys);
                        $this->assign('cateres', $cateres);
                        $this->assign('ziliaopicres', $ziliaopicres);
                        return $this->fetch();
                    } else {
                        $this->error('参数错误');
                    }
                } else {
                    $this->error('参数错误');
                }
            } else {
                $this->error('缺少参数');
            }
        }
    }


    public function info()
    {
        if (input('apply_id')) {
            $id     = input('apply_id');
            $applys = Db::name('apply_info')->alias('a')->field('a.*,b.industry_name,c.pro_name,d.city_name,u.area_name')->join('sp_industry b', 'a.indus_id = b.id', 'LEFT')->join('sp_province c', 'a.pro_id = c.id', 'LEFT')->join('sp_city d', 'a.city_id = d.id', 'LEFT')->join('sp_area u', 'a.area_id = u.id', 'LEFT')->where('a.id', $id)->find();
            if ($applys) {
                $manageres = Db::name('manage_apply')->where('apply_id', $applys['id'])->field('cate_id')->select();
                $managearr = [];
                foreach ($manageres as $v) {
                    $managearr[] = $v['cate_id'];
                }
                $managearr    = implode(',', $managearr);
                $cateres      = Db::name('category')->where('id', 'in', $managearr)->where('pid', 0)->field('id,cate_name')->order('sort asc')->select();
                $ziliaopicres = Db::name('apply_ziliaopic')->where('apply_id', $applys['id'])->select();
                $this->assign('applys', $applys);
                $this->assign('cateres', $cateres);
                $this->assign('ziliaopicres', $ziliaopicres);
//                dump($applys);die;
                return $this->fetch();
            } else {
                $this->error('参数错误');
            }
        } else {
            $this->error('缺少参数');
        }
    }

    public function delfile()
    {
        if (session('user_id')) {
            if (input('post.zspic_id')) {
                $userId   = session('user_id');
                $zspic_id = input('post.zspic_id');
                $img_url  = Db::name('apply_zspic')->where('id', $zspic_id)->where('user_id', $userId)->value('img_url');
                if ($img_url) {
                    $count = Db::name('apply_zspic')->delete($zspic_id);
                    if ($count > 0) {
                        if ($img_url && file_exists('./' . $img_url)) {
                            if (unlink('./' . $img_url)) {
                                $value = 1;
                            } else {
                                $value = 0;
                            }
                        } else {
                            $value = 0;
                        }
                    } else {
                        $value = 0;
                    }
                } else {
                    $value = 0;
                }
            } else {
                $value = 0;
            }
        } else {
            $value = 0;
        }
        return json($value);
    }

    //验证商家名称唯一性
    public function checkShopname()
    {
        if (request()->isAjax()) {
            if (input('post.shop_name')) {
                $shop_name = Db::name('shops')->where(['shop_name' => input('post.shop_name')])->find();
                if ($shop_name) {
                    echo 'false';
                } else {
                    echo 'true';
                }
            } else {
                echo 'false';
            }
        }
    }

    public function waitchecked()
    {
        if (session('user_id')) {
            $userId     = session('user_id');
            $applyinfos = Db::name('apply_info')->where('user_id', $userId)->field('id,checked,qht,state,complete')->order('apply_time desc')->find();
            if ($applyinfos && $applyinfos['checked'] == 0 && $applyinfos['qht'] == 0 && $applyinfos['state'] == 0 && $applyinfos['complete'] == 0) {
                return $this->fetch();
            } else {
                $this->redirect('index/index');
            }
        } else {
            $this->redirect('login/index');
        }
    }

    public function jujue()
    {
        if (session('user_id')) {
            $userId     = session('user_id');
            $applyinfos = Db::name('apply_info')->where('user_id', $userId)->field('id,checked,qht,state,complete,remarks')->order('apply_time desc')->find();
            if ($applyinfos && $applyinfos['checked'] == 2 && $applyinfos['qht'] == 0 && $applyinfos['state'] == 0 && $applyinfos['complete'] == 0) {
                $this->assign('remarks', $applyinfos['remarks']);
                return $this->fetch();
            } else {
                $this->redirect('index/index');
            }
        } else {
            $this->redirect('login/index');
        }
    }

    public function waitqht()
    {
        if (session('user_id')) {
            $userId     = session('user_id');
            $applyinfos = Db::name('apply_info')->where('user_id', $userId)->field('id,checked,qht,state,complete,remarks')->order('apply_time desc')->find();
            if ($applyinfos && $applyinfos['checked'] == 1 && $applyinfos['qht'] == 0 && $applyinfos['state'] == 0 && $applyinfos['complete'] == 0) {
                $this->assign('remarks', $applyinfos['remarks']);
                return $this->fetch();
            } else {
                $this->redirect('index/index');
            }
        } else {
            $this->redirect('login/index');
        }
    }


    public function waitpaybzj()
    {
        if (session('user_id')) {
            $userId     = session('user_id');
            $applyinfos = Db::name('apply_info')->where('user_id', $userId)->field('id,indus_id,checked,qht,state,complete')->order('apply_time desc')->find();
            if ($applyinfos && $applyinfos['checked'] == 1 && $applyinfos['qht'] == 1 && $applyinfos['state'] == 0 && $applyinfos['complete'] == 0) {
                $rzorders = Db::name('rz_order')->where('user_id', $userId)->where('apply_id', $applyinfos['id'])->field('id,state')->find();
                if (!$rzorders || $rzorders['state'] == 0) {
                    $industrys = Db::name('industry')->where('id', $applyinfos['indus_id'])->where('is_show', 1)->field('id,industry_name,ser_price,remind')->find();
                    if ($industrys) {
                        $this->assign('industrys', $industrys);
                        return $this->fetch();
                    } else {
                        $this->redirect('index/index');
                    }
                } else {
                    $this->redirect('index/index');
                }
            } else {
                $this->redirect('index/index');
            }
        } else {
            $this->redirect('login/index');
        }
    }

    public function waitcomplete()
    {
        if (session('user_id')) {
            $userId     = session('user_id');
            $applyinfos = Db::name('apply_info')->where('user_id', $userId)->field('id,checked,qht,state,complete')->order('apply_time desc')->find();
            if ($applyinfos && $applyinfos['checked'] == 1 && $applyinfos['qht'] == 1 && $applyinfos['state'] == 1 && $applyinfos['complete'] == 0) {
                return $this->fetch();
            } else {
                $this->redirect('index/index');
            }
        } else {
            $this->redirect('login/index');
        }
    }


    public function addorder()
    {
        if (request()->isPost()) {
            if (session('user_id')) {
                $userId     = session('user_id');
                $applyinfos = Db::name('apply_info')->where('user_id', $userId)->order('apply_time desc')->find();
                if ($applyinfos) {
                    if ($applyinfos['checked'] == 1 && $applyinfos['qht'] == 1 && $applyinfos['state'] == 0 && $applyinfos['complete'] == 0) {
                        $rzorders = Db::name('rz_order')->where('user_id', $userId)->where('apply_id', $applyinfos['id'])->field('id,state')->find();
                        if ($rzorders) {
                            if ($rzorders['state'] == 0) {
                                $value = ['status' => 1, 'mess' => '成功'];
                            } elseif ($rzorders['state'] == 1) {
                                $value = ['status' => 0, 'mess' => '信息错误，提交订单失败'];
                            }
                        } else {
                            $industrys = Db::name('industry')->where('id', $applyinfos['indus_id'])->where('is_show', 1)->field('id,ser_price')->find();
                            if ($industrys) {
                                $ordernumber = 'R' . date('Ymd') . substr(implode(NULL, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8);
                                $dingdan     = Db::name('rz_order')->where('ordernumber', $ordernumber)->find();
                                if (!$dingdan) {
                                    $lastId = Db::name('rz_order')->insert([
                                        'ordernumber' => $ordernumber,
                                        'contacts'    => $applyinfos['contacts'],
                                        'telephone'   => $applyinfos['telephone'],
                                        'shop_name'   => $applyinfos['shop_name'],
                                        'total_price' => $industrys['ser_price'],
                                        'pro_id'      => $applyinfos['pro_id'],
                                        'city_id'     => $applyinfos['city_id'],
                                        'area_id'     => $applyinfos['area_id'],
                                        'state'       => 0,
                                        'user_id'     => $userId,
                                        'apply_id'    => $applyinfos['id'],
                                        'indus_id'    => $industrys['id'],
                                        'addtime'     => time(),
                                    ]);
                                    if ($lastId) {
                                        $value = ['status' => 1, 'mess' => '提交订单成功'];
                                    } else {
                                        $value = ['status' => 0, 'mess' => '提交订单失败'];
                                    }
                                } else {
                                    $value = ['status' => 0, 'mess' => '提交订单失败'];
                                }
                            } else {
                                $value = ['status' => 0, 'mess' => '提交订单失败'];
                            }
                        }
                    } else {
                        $value = ['status' => 0, 'mess' => '资料审核尚未通过'];
                    }
                } else {
                    $value = ['status' => 0, 'mess' => '请先提交申请资料'];
                }
            } else {
                $value = ['status' => 2, 'mess' => '身份已过期，请重新登录'];
            }
            return json($value);
        }
    }

}

?>

