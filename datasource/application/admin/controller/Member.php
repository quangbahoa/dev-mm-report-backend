<?php

namespace app\admin\controller;

use app\Service\ExportService;
use think\Db;
use app\admin\model\Member as MemberMx;

class Member extends Common
{
    //会员列表
    public function lst()
    {
        $id       = (int)input('id');
        $username = trim(input('username'));
        $phone    = trim(input('phone'));
        $email    = trim(input('email'));



        $query = Db::name('member')
            ->field('id,balance,user_name,headimgurl,phone,email,regtime,checked,register_client,register_type,is_cancel,last_login_ip,live,auth_phone_country_code,auth_phone')
            ->order('regtime desc');

        if ($id) {
            $query->where('id', $id);
        }

        if ($username) {
            $query->where('user_name', 'like', "%{$username}%");
        }

        if ($phone) {
            $query->where('auth_phone', 'like', "%{$phone}%");
        }

        if ($email) {
            $query->where('email', 'like', "%{$email}%");
        }

        $list = $query->paginate(10)
            ->each(function ($item, $k) {
                $item['headimgurl'] = head_img_url($item['headimgurl']);
                return $item;
            });

        $count = Db::name('member')->count();

        $this->assign([
            'list'  => $list,
            'page'  => $list->render(),
            'pnum'  => input('page', 1),
            'count' => $count,
        ]);

        return request()->isAjax()
            ? $this->fetch('ajaxpage')
            : $this->fetch('lst');
    }

    //修改状态
    public function gaibian()
    {
        $id    = input('post.id');
        $name  = input('post.name');
        $value = input('post.value');
        if ($name == 'live') {
            $value = input('post.value') == 1 ? 2 : 1;
        }
        $data[$name] = $value;
        $data['id']  = $id;
        $count       = Db::name('member')->update($data);
        if ($count > 0) {
            $result = 1;
        } else {
            $result = 0;
        }
        return $result;
    }

    //搜索
    public function search()
    {
        $where = [];
        if (input('post.phone') != null){
            $where['auth_phone'] = input('post.phone');
            $this->assign('phone', input('post.phone'));
        }
        if (input('post.email') != null){
            $where['email'] = input('post.email');
            $this->assign('email', input('post.email'));
        }

        $list  = Db::name('member')
            ->field('id,balance,user_name,headimgurl,phone,email,integral,oauth,regtime,checked,register_client,register_type,is_cancel,last_login_ip,live, auth_phone_country_code,auth_phone')
            ->where($where)
            ->order('regtime desc')
            ->paginate(10, false, ['query' => request()->param()])
            ->each(function ($item, $k) {
                $item['headimgurl'] = head_img_url($item['headimgurl']);
                return $item;
            });
        $count = Db::name('member')->count();

        $page = $list->render();
        if (input('page')) {
            $pnum = input('page');
        } else {
            $pnum = 1;
        }
        $search = 1;

        $this->assign('search', $search);
        $this->assign('pnum', $pnum);
        $this->assign('list', $list);// 赋值数据集
        $this->assign('page', $page);// 赋值分页输出
        $this->assign('count', $count);
        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        } else {
            return $this->fetch('lst');
        }
    }

    // 添加用户
    public function add()
    {
        if (request()->isAjax()) {
            $data   = input('post.');
            $result = $this->validate($data, 'Member.useradd');
            if ($result !== true) {
                return json(['status' => 0, 'mess' => $result]);
            }

            // 验证 邮箱是否已存在
            if (Db::name('member')->where('email', input('post.email'))->count() > 1) {
                return json(['status' => 0, 'mess' => lang('该邮箱已存在')]);
            }

            $token = settoken();
            $rxs   = Db::name('member_token')->where('token', $token)->find();
            if ($rxs) {
                return json(['status' => 400, 'mess' => '注册失败，请重试', 'data' => ['status' => 400]]);
            }

            // 启动事务
            Db::startTrans();
            try {
                $recode = createMemberInviteCode(); // 生成用户邀请码
                $userId = Db::name('member')->insertGetId([
                    // 'phone'      => $data['phone'], member 不能修改手机号
                    'user_name'  => $data['user_name'],
                    'email'      => $data['email'],
                    'recode'     => $recode, // 生成用户邀请码
                    'password'   => md5(md5($data['password'])),
                    'paypwd'     => md5(md5($data['paypwd'])),
                    'headimgurl' => $data['headimgurl'],
                    'xieyi'      => 1,
                    'qrcodeurl'  => '',
                    'regtime'    => time(),
                ]);

                if ($userId) {
                    Db::name('member_token')->insert(['token' => $token, 'user_id' => $userId]);
                    Db::name('wallet')->insert(['price' => 0, 'user_id' => $userId]);

                    Vendor('phpqrcode.phpqrcode');
                    //生成二维码图片
                    $object = new \QRcode();
                    $imgrq  = date('Ymd', time());
                    if (!is_dir("./uploads/memberqrcode/" . $imgrq)) {
                        mkdir("./uploads/memberqrcode/" . $imgrq);
                    }
                    $weburl      = Db::name('config')->where('ca_id', 5)->where('ename', 'weburl')->field('value')->find();
                    $url         = $weburl['value'] . "/index/mobile/index.html?member_recode=" . $recode;
                    $imgfilepath = "./uploads/memberqrcode/" . $imgrq . "/qrcode_" . $userId . ".jpg";
                    $object->png($url, $imgfilepath, 'L', 10, 2);
                    $imgurlfile = "uploads/memberqrcode/" . $imgrq . "/qrcode_" . $userId . ".jpg";
                    Db::name('member')->update(['qrcodeurl' => $imgurlfile, 'id' => $userId]);
                }

                // 提交事务
                Db::commit();
                ys_admin_logs('增加用户', 'member', $userId);
                return json(['status' => 1, 'mess' => '增加成功']);
            } catch (\Exception $e) {
                // 回滚事务
                Db::rollback();
                return json(['status' => 0, 'mess' => $e->getMessage()]);
            }
        }

        return $this->fetch();
    }

    // 检测用户名
    public function checkUsername()
    {
        if (request()->isAjax()) {
            return Db::name('member')->where('user_name', input('post.user_name'))->find() ? 'false' : 'true';
        }
    }

    // // 检测用户手机号
    // public function checkPhone()
    // {
    //     if (request()->isAjax()) {
    //         $arr = Db::name('member')->where('phone', input('post.phone'))->find();
    //         if ($arr) {
    //             echo 'false';
    //         } else {
    //             echo 'true';
    //         }
    //     }
    // }

    // 检测邮箱
    public function checkEmail()
    {
        if (request()->isAjax()) {
            return Db::name('member')->where('phone', input('post.phone'))->find() ? 'false' : 'true';
        }
    }

    // 编辑用户
    public function edit()
    {
        if (request()->isAjax()) {
            if (empty(input('post.id'))) {
                return json(['status' => 0, 'mess' => '请选择要编辑的用户']);
            }

            $data   = input('post.');
            $result = $this->validate($data, 'Member.useredit');
            if ($result !== true) {
                return json(['status' => 0, 'mess' => $result]);
            }

            $user = Db::name('member')->where('id', $data['id'])->find();
            if ($user === null) {
                return json(['status' => 0, 'mess' => '找不到相关信息，编辑失败']);
            }

            // 验证 邮箱是否已存在
            if (Db::name('member')->where('id', '<>', $data['id'])->where('email', input('post.email'))->count() > 1) {
                datamsg(400, lang('该邮箱已存在'));
            }

            if (empty($data['password'])) {
                unset($data['password']);
            } else {
                $data['password'] = md5(md5($data['password']));
            }

            if (empty($data['paypwd'])) {
                unset($data['paypwd']);
            } else {
                $data['paypwd'] = md5(md5($data['paypwd']));
            }

            Db::startTrans();
            try {
                $count = (new MemberMx())->allowField(true)->save($data, ['id' => $data['id']]);
                Db::commit();
                if ($count !== false) {
                    ys_admin_logs('编辑用户', 'member', $data['id']);
                    return json(['status' => 1, 'mess' => '编辑成功']);
                } else {
                    return json(['status' => 0, 'mess' => '编辑失败']);
                }
            } catch (\Exception $e) {
                Db::rollback();
                return json(['status' => 0, 'mess' => '编辑失败']);
            }
        }

        if (empty(input('id'))) {
            $this->error('缺少参数');
        }

        $user = Db::name('member')->find(input('id'));
        if ($user === null) {
            $this->error('找不到相关信息');
        }

        $this->assign('user', $user);
        return $this->fetch();
    }

    //设置收货地址
    public function address()
    {
        if (request()->isAjax()) {
            $data = input('post.');
            // 启动事务
            Db::startTrans();
            try {
                if (empty($data['id'])) {
                    $data['pro_id']     = 0;
                    $data['city_id']    = 0;
                    $data['area_id']    = 0;
                    $data['addtime']    = time();
                    $data['is_default'] = 0;
                    $data['datavalue']  = 0;
                    db('address')->insertGetId($data);
                } else {
                    db('address')->update($data);
                }
                // 提交事务
                Db::commit();
                $value = ['status' => 1, 'mess' => '操作成功'];
            } catch (\Exception $e) {
                // 回滚事务
                Db::rollback();
                dump($e->getMessage());
                die;
                $value = ['status' => 0, 'mess' => '操作失败'];
            }
            return json($value);

        } else {
            $userId = input('user_id');
            if (empty($userId)) {
                $this->error('缺少用户信息');
            }
            $address = db('address')
                ->where('user_id', $userId)
                ->find();
            $this->assign('address', $address);
            $this->assign('user_id', $userId);
            return $this->fetch();
        }
    }

    //用户银行卡列表
    public function bank()
    {
        $where    = [];
        $keywords = input('post.keyword');
        if (input('post.keyword') != '') {
            $keywords                     = input('post.keyword');
            $where['b.user_name|b.email'] = ['like', "%{$keywords}%"];
        }

        if (input('post.user_id') != ''){
            $where['a.user_id'] = input('post.user_id');
            $this->assign('user_id', input('post.user_id'));
        }

        $list  = Db::name('bank_card')->alias('a')
            ->join('member b', 'a.user_id = b.id')
            ->field('a.name,a.card_number,a.bank_name,b.user_name,b.email,a.user_id')
            ->where($where)
            ->paginate(25);
        $count = Db::name('bank_card')->count();
        $page  = $list->render();

        if (input('page')) {
            $pnum = input('page');
        } else {
            $pnum = 1;
        }
        $this->assign([
            'list'    => $list,
            'page'    => $page,
            'pnum'    => $pnum,
            'count'   => $count,
            'keyword' => $keywords,
        ]);
        if (request()->isAjax()) {
            return $this->fetch('member/bank/ajaxpage');
        } else {
            return $this->fetch('member/bank/lst');
        }
    }

    //用户收货地址列表
    public function address_lst()
    {
        $userID  = (int)input('user_id');
        $contacts = trim(input('contacts'));
        $phone   = trim(input('phone'));
        $keyword = trim(input('post.keyword'));

        $query = Db::name('address')->alias('a')
            ->join('member b', 'a.user_id = b.id')
            ->field('a.contacts,a.phone,a.country,a.province,a.address,a.user_id,b.user_name,addtime');

        if ($userID) {
            $query->where('b.id', $userID);
        }
        if ($contacts) {
            $query->where('a.contacts', 'like', "%{$contacts}%");
        }
        if ($phone) {
            $query->where('a.phone', 'like', "%{$phone}%");
        }
        if ($keyword) {
            $query->where('b.user_name|b.email', 'like', "%{$keyword}%");
        }

        $list = $query->order('a.id', 'desc')->paginate(25);

        $count = Db::name('address')->count();

        $this->assign([
            'list'    => $list,
            'page'    => $list->render(),
            'pnum'    => input('page', 1),
            'count'   => $count,
            'user_id' => $userID,
        ]);

        return request()->isAjax()
            ? $this->fetch('member/address/ajaxpage')
            : $this->fetch('member/address/lst');
    }

    public function login_log()
    {
        $where = [];
        if (input('keyword') != '') {
            $keywords          = input('keyword');
            $where['username'] = ['like', "%{$keywords}%"];
        }

        $list  = Db::name('log_login')->where($where)->paginate(25);
        $count = Db::name('log_login')->count();
        $page  = $list->appends(request()->param())->render();

        if (input('page')) {
            $pnum = input('page');
        } else {
            $pnum = 1;
        }
        $this->assign([
            'list'    => $list,
            'page'    => $page,
            'pnum'    => $pnum,
            'count'   => $count,
            'keyword' => $keywords,
        ]);
        if (request()->isAjax()) {
            return $this->fetch('member/login/ajaxpage');
        } else {
            return $this->fetch('member/login/lst');
        }
    }

    public function export()
    {
        $data      = input('post.');
        $admin_id  = session('admin_id');
        $file_name = 'member_' . date('YmdHis') . '.csv';
        ExportService::createTask('exportMember', $admin_id, $file_name, $data);
        return json(['status' => 1, 'mess' => '操作成功']);
    }

    public function exportAddress()
    {
        $data      = input('post.');
        $admin_id  = session('admin_id');
        $file_name = 'address_' . date('YmdHis') . '.csv';
        ExportService::createTask('exportAddress', $admin_id, $file_name, $data);
        return json(['status' => 1, 'mess' => '操作成功']);
    }
}
