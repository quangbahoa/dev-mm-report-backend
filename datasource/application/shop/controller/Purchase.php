<?php

namespace app\shop\controller;

use app\Service\GoodsService;
use app\Service\OrderService;
use app\shop\validate\PurchasePayPWD;
use think\Db;
use think\Exception;
use think\Log;
use think\Request;

class Purchase extends Common{

    public $user;

    public function __construct(Request $request = null)
    {
        $shopId = session('shopsh_id');
        //判断是否授权采购平台
        $this->user = Db::name('user')->where('shop_id',$shopId)->find();
        parent::__construct($request);
    }

    //账户信息
    public function info(){
        $shopId = session('shopsh_id');
        if (empty($this->user)){
            return $this->fetch('power');
        }

        if (request()->isPost()) {
            $data['headimgurl'] = input('post.pic_id');
            $data['user_name']  = input('post.user_name');
            Db::name('user')->where('shop_id', $shopId)->update($data);
            return ['status' => 1, 'mess' => lang('修改成功')];
        } else {
            $info = Db::name('user')->where('shop_id', $shopId)->find();
            $this->assign('info', $info);
            return $this->fetch('info');
        }
    }

    /**
     * 修改 bbcb 支付密码
     */
    public function paypwd()
    {
        if (empty($this->user)){
            return $this->fetch('power');
        }

        if (request()->isPost()) {
            $validate = new PurchasePayPWD();
            if (!$validate->check(input('post.'))) {
                return json(['status' => 0, 'mess' => $validate->getError()]);
            }
            unset($validate);

            $checkSmsCode = (new SmsCode())->checkSmsCode(input('post.phonecode'), $this->user['phone'], 5);
            if ($checkSmsCode['status'] !== 1) {
                return json(['status' => 0, 'mess' => $checkSmsCode['mess']]);
            }
            unset($checkSmsCode);

            try {
                $paypwd = trim((string)input('post.paypwd'));
                Db::name('user')->update([
                    'id' => $this->user['id'],
                    'paypwd' => md5($paypwd)
                ]);
                return json(['status' => 1, 'mess' => '修改支付密码成功']);
            } catch (\Exception $e) {
                Log::log($e->getMessage());
                return json(['status' => 0, 'mess' => '修改支付密码失败']);
            }
        }

        $messtime = Db::name('config')->where('ename', 'messtime')->value('value');

        $this->assign('user', $this->user);
        $this->assign('messtime', $messtime);

        return $this->fetch();
    }

    //采购明细(采购订单)
    public function order(){
        $shopId = session('shopsh_id');
        if (empty($this->user)){
            return $this->fetch('power');
        }

        $filter = (int)input('filter') ?: 0;
        $keyword = trim((string) input('keyword')) ?: '';

        $where = [];
        if ($filter > 1) {
            $where['a.fh_status'] = ['=', ($filter - 2)];
        }

        if ($keyword !== '') {
            $where['a.order_number'] = ['like', "%{$keyword}%"];
        }

        $OrderService= new  OrderService();
        $list = Db::name('order_purchase')->alias('a')
            ->join('order_goods b', 'a.order_id=b.order_id', 'LEFT')
            ->field('a.id,a.order_number,a.total_price,a.pay_time,a.fh_status,a.addtime,b.goods_name,b.thumb_url,b.goods_attr_id')
            ->where(['a.shop_id' => $shopId, 'a.state' => 1])
            ->where($where)
            ->order(['a.addtime' => 'desc', 'a.id' => 'desc'])
            ->paginate(10, false, ['query' => request()->param()])->each(function ($item, $key) use ($OrderService) {
                $item=$OrderService->thumbUrlRow($item);
                return $item;
            });
        $page = $list->render();

        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }

        $this->assign('list',$list);
        $this->assign('page',$page);
        $this->assign('pnum',$pnum);
        $this->assign('filter',$filter);
        $this->assign('keyword',$keyword);

        if(request()->isAjax()){
            return $this->fetch('purchase/order/ajaxpage');
        }else{
            return $this->fetch('purchase/order/lst');
        }
    }

    //订单详情
    public function order_info(){
        if(input('id')){
            $shop_id = session('shop_id');
            $id = input('id');
            $orders = Db::name('order_purchase')->alias('a')
                ->join('order b','a.order_id = b.id','LEFT')
                ->join('member c','b.user_id = c.id','LEFT')
                ->field('c.user_name,c.phone,b.*')
                ->where('a.id',$id)
                ->find();
            if($orders){
                $order_purchase = Db::name('order_purchase')->where('id',$id)->find();
                $order_goodres = Db::name('order_goods')->where('order_id',$orders['id'])->select();
                foreach ($order_goodres as $k => $v){
                    $order_goodres[$k]['dan_price'] = sprintf("%.2f", $order_purchase['price']*$v['goods_num']);
                }
                $psres = Db::name('logistics')->where('is_show',1)->field('id,log_name')->order('sort asc')->select();

                $wulius = Db::name('order_wuliu')->where('order_id',$orders['id'])->find();

                if($wulius){
                    $log_name = Db::name('logistics')->where('id',$wulius['ps_id'])->value('log_name');
                }else{
                    $log_name = '';
                }
                $openSourceGoods = get_config_value('open_source_goods');


                $stock_log = Db::name('shop_stock_log')
                    ->where('purchase_id', $order_purchase['id'])
                    ->order('id asc')
                    ->select();

                foreach ($stock_log as &$item) {
                    $item['num'] = abs($item['num']);
                    $item['sku'] = Db::name('goods_option')->where('id', $item['option_id'])->value('title');
                    if ($item['sku'] == null) {
                        $item['sku'] = lang('默认');
                    }
                    $shop_stock = Db::name('shop_stock')->where('id', $item['stock_id'])->find();
                    $item['goods_name'] = Db::name('goods')->where('id', $shop_stock['goods_id'])->value('goods_name');
                    $item['source'] = lang($item['source']);
                }

                $orders['contacts'] = mb_substr($orders['contacts'], 0, 1).'***'.mb_substr($orders['contacts'], -1);
                $orders['user_name'] = mb_substr($orders['user_name'], 0, 1).'***'.mb_substr($orders['user_name'], -1);
                $orders['telephone'] = mb_substr($orders['telephone'], 0, 1).'******'.mb_substr($orders['telephone'], -1);
                $orders['phone'] = mb_substr($orders['phone'], 0, 1).'******'.mb_substr($orders['phone'], -1);

                $this->assign('open_source_goods',$openSourceGoods);
                $this->assign('psres',$psres);
                $this->assign('orders',$orders);
                $this->assign('order_goodres',$order_goodres);
                $this->assign('wulius',$wulius);
                $this->assign('log_name',$log_name);
                $this->assign('order_purchase',$order_purchase);
                $this->assign('stock_log',$stock_log);
                return $this->fetch('purchase/order/info');
            }else{
                $this->error(lang('订单信息错误'));
            }
        }else{
            $this->error(lang('缺少订单信息'));
        }
    }

    //货款明细
    public function balance(){
        $shopId = session('shopsh_id');
        if (empty($this->user)){
            return $this->fetch('power');
        }

        $filter = (int)input('filter') ?: 0;
        $type = (int)input('type') ?: 10;
        $start = trim((string) input('start')) ?: '';
        $end = trim((string) input('end')) ?: '';

        $where = [];
        if ($filter > 0) {
            $where['status'] = $filter;
        }

        if ($type != 10) {
            $where['type'] = $type;
        }

        if ($start !== '') {
            $start                = strtotime($start.' 00:00:00');
            $where['create_time'] = ['>', $start];
        }

        if ($end !== '') {
            $end                  = strtotime($end.' 23:59:59');
            $where['create_time'] = ['<', $end];
        }

        if ($start && $end) {
            $where['create_time'] = ['between', [$start, $end]];
        }

        $uid = Db::name('user')->where('shop_id',$shopId)->value('id');

        $list = Db::name('user_balance')
            ->where('uid',$uid)
            ->where($where)
            ->order(['create_time'=>'desc','id'=>'desc'])
            ->paginate(10, false, ['query' => request()->param()]);

        $page = $list->render();

        $this->assign('list', $list);
        $this->assign('page', $page);
        $this->assign('pnum', (int)input('page')?:1);
        $this->assign('filter', $filter);
        $this->assign('type', $type);
        $this->assign('start', $start);
        $this->assign('end', $end);

        if (request()->isAjax()) {
            return $this->fetch('purchase/balance/ajaxpage');
        }

        return $this->fetch('purchase/balance/lst');

    }

    /**
     * 有问题 没有判断 余额大于体现金额
     * @return array|mixed
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    //货款提现
    public function withdraw(){
        $shopId = session('shopsh_id');
        if (empty($this->user)){
            return $this->fetch('power');
        }

        if(request()->isPost()){
            $data['card_id'] = input('post.bank_id');
            $data['card_number'] = input('post.card_number');
            $data['zs_name'] = input('post.zs_name');
            $data['amount'] = input('post.price');
            $data['uid'] = Db::name('user')->where('shop_id',$shopId)->value('id');
            $data['bank_name'] = Db::name('bank')->where('id',$data['card_id'])->value('title');
            $data['cash_currency_symbol'] = '₫';
            $data['cash_currency_amount'] = $data['amount'];
            $data['tx_number'] = 'TX'.date('YmdHis').substr(implode(NULL, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8);
            $data['type'] = 1;
            $data['pay_type'] = 1;
            $data['create_time'] = time();
            // 启动事务
            Db::startTrans();
            try {
                //增加提现记录
                Db::name('user_withdraw')->insert($data);

                //扣除用户余额
                Db::name('user')->where('id',$data['uid'])->setDec('balance',$data['amount']);

                // 提交事务
                Db::commit();
                return ['status'=>1,'mess'=>lang('提交成功')];
            } catch (\Exception $e) {
                // 回滚事务
                Db::rollback();
                return ['status'=>0,'mess'=>lang('提交失败').$e->getMessage()];
            }

        }else{
            $balance = Db::name('user')->where('shop_id',$shopId)->value('balance');
            $bank = Db::name('bank')->select();
            $this->assign('balance',$balance);
            $this->assign('bank',$bank);
            return $this->fetch('withdraw');
        }
    }

    //确认授权
    public function power()
    {
        $shopId = session('shopsh_id');
        if (!empty($this->user)) {
            return ['status' => 0, 'mess' => lang('已授权')];
        }

        $info = Db::name('shop_admin')->alias('a')
            ->join('member b', 'a.user_id=b.id', 'LEFT')
            ->field('a.id,a.country_code,a.phone,a.password,a.paypwd,b.user_name,b.email')
            ->where('a.shop_id', $shopId)
            ->find();

        $user = Db::name('user')->where('country_code', (string)$info['country_code'])->where('phone', $info['phone'])->find();
        if ($user !== null && (int)$user['shop_id'] !== 0) {
            return ['status' => 0, 'mess' => lang('绑定手机号失败')];
        }

        if ($user !== null) {
            Db::name('user')
                ->where('id', $user['id'])
                ->update([
                    'shop_id'       => $shopId,
                    'shop_admin_id' => $info['id'],
                ]);

            return ['status' => 1, 'mess' => lang('授权成功')];
        }

        // 判断 email 是否已经存在
        $email = Db::name('user')->where('email', $info['email'])->count() > 0
            ? ''
            : $info['email'];

        // 创建采购平台用户
        $re = Db::name('user')->insert([
            'user_name'     => $info['user_name'],
            'email'         => $email,
            'country_code'  => $info['country_code'],
            'phone'         => $info['phone'],
            'password'      => $info['password'],
            'paypwd'        => $info['paypwd'],
            'shop_id'       => $shopId,
            'shop_admin_id' => $info['id'],
            'regtime'       => time(),
        ]);
        if ($re) {
            return ['status' => 1, 'mess' => lang('授权成功')];
        }
        return ['status' => 0, 'mess' => lang('授权失败')];
    }

    // 跳转至 bbcb
    public function bbcb()
    {
        if ($this->user == null) {
            $this->error(lang('失败'), '/');
        }
        $token = Db::name('member_token')->where('supplier_id', $this->user['id'])->value('token');
        if (empty($token)) {
            $token = settoken();
            //新增token
            Db::name('member_token')->insert(['token' => $token, 'supplier_id' => $this->user['id']]);
            //更新登录状态
            Db::name('user')->where('id', $this->user['id'])->update(['login_ip' => request()->ip(), 'login_time' => time()]);
            $this->redirect('https://vn.bbcubest.com/?token=' . $token);
        } else {
            $this->redirect('https://vn.bbcubest.com/?token=' . $token);
        }
    }
}