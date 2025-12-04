<?php

namespace app\admin\controller;

use think\Db;

class ApplyProve extends Common{

    public function lst(){
        $where = [];
        $filter = input('filter') ? input('filter') : 10;
        switch ($filter){
            case 1:
                //待审核
                $where['a.checked'] = ['=',0];
                break;
            case 2:
                //已审核
                $where['a.checked'] = ['=',1];
                break;
            case 3:
                //已拒绝
                $where['a.checked'] = ['=',2];
                break;
        }

        $keyword = input('keyword') ? input('keyword') : '';
        if ($keyword){
            $where['b.shop_name'] = ['like','%' . $keyword . '%'];
        }

        $list = Db::name('rz_pic')->alias('a')
            ->join('apply_info b','a.apply_id = b.id')
            ->field('a.id,a.url,a.checked,a.apply_time,b.shop_name,b.apply_type,a.type')
            ->where($where)
            ->order('apply_time desc')
            ->paginate(25);
        $page = $list->render();

        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }

        $this->assign(array(
            'list'=>$list,
            'page'=>$page,
            'pnum'=>$pnum,
            'filter'=>$filter,
            'keyword'=>$keyword
        ));
        if(request()->isAjax()){
            return $this->fetch('ajaxpage');
        }else{
            return $this->fetch('lst');
        }
    }

    //审核,详情
    public function checked(){
        if(request()->isPost()){
            if(input('post.id')){
                if(input('post.checked') && in_array(input('post.checked'), array(1,2))){
                    $id = input('post.id');
                    $checked = input('post.checked');
                    $re = Db::name('rz_pic')->where(['id'=>$id,'checked'=>0])->find();
                    if($re){
                        if($checked == 1){
                            $price = input('post.price');
                            $info = Db::name('apply_info')->where('id',$re['apply_id'])->find();
                            // 启动事务
                            Db::startTrans();
                            try {
                                //更改支付凭证状态
                                Db::name('rz_pic')->update([
                                    'checked'=>$checked,
                                    'checked_time'=>time(),
                                    'id'=>$id
                                ]);
                                //todo 入驻保证金
                                if($re['type'] == 1){
                                    $shop_service_rate = Db::name('config')->where('ename','shop_service_rate')->value('value');
                                    //添加店铺信息
                                    $shop_id = Db::name('shops')->insertGetId([
                                        'shop_name'=>$info['shop_name'],
                                        'recode'=>createShopInviteCode(), // 生成店铺邀请码
                                        'duty_number'=>$info['duty_number'],
                                        'contacts'=>$info['apply_type'] == 1 ? $info['contacts'] : $info['faren_name'],
                                        'telephone'=>$info['apply_type'] == 1 ? $info['telephone'] : $info['fixed_phone'],
                                        'logo'=>$info['logo'],
                                        'goods_fen'=>5,
                                        'fw_fen'=>5,
                                        'wuliu_fen'=>5,
                                        'zonghe_fen'=>5,
                                        'shop_leixing'=>2,
                                        'addtime'=>time(),
                                        'service_rate'=>$shop_service_rate,
                                    ]);
                                    if($info['invite_code']){
                                        $invite_shops = Db::name('shops')->where(['recode'=>$info['invite_code']])->find();
                                        if($invite_shops){
                                            Db::name('shop_recommend')->insert([
                                                'shop_id' => $shop_id,
                                                'pid' => $invite_shops['id'],
                                                'add_time' => time(),
                                            ]);
                                        }
                                    }
                                    //添加商家经营分类
                                    $cate_id = Db::name('manage_apply')->where('apply_id',$info['id'])->value('cate_id');
                                    // 添加经营类目申请审核通过信息
                                    Db::name('manage_cate')->insert([
                                        'shop_id'    => $shop_id,
                                        'cate_id'    => $cate_id,
                                        'checked'    => 1,
                                        'apply_time' => $info['apply_time'],
                                        'checked_time'=>time()
                                    ]);
                                    $categories = Db::name('category')->field('id,cate_name,pid')->order('sort asc')->select();
                                    $cateIds  = get_all_child($categories, $cate_id);
                                    $cateIds[] = $cate_id;
                                    foreach ($cateIds as $cateId){
                                        Db::name('shop_management')->insert(array('shop_id'=>$shop_id,'cate_id'=>$cateId));
                                    }

                                    //添加店铺钱包
                                    Db::name('shop_wallet')->insert(['shop_id'=>$shop_id]);

                                    //更新账号关联店铺id
                                    Db::name('apply_info')->where('id',$info['id'])->update(['shop_id'=>$shop_id]);
                                    Db::name('shop_admin')->where('id',$info['shop_admin_id'])->update(['shop_id'=>$shop_id,'rz_pay'=>2,'rz_amount'=>$re['price']]);
                                    Db::name('member')->where('id',$info['user_id'])->update(['shop_id'=>$shop_id]);
                                } else {
                                    Db::name('shop_admin')->where('id',$info['shop_admin_id'])->update(['zy_pay'=>2,'zy_amount'=>$re['price']]);

                                    $shop_id = Db::name('apply_info')->where('id', $re['apply_id'])->value('shop_id');
                                    Db::name('shop_deposit_log')->insert([
                                        'shop_id'    => $shop_id,
                                        'amount'     => $re['amount'],
                                        'source'     => '充值保证金',
                                        'created_at' => date('Y-m-d H:i:s'),
                                    ]);
                                }

                                // 提交事务
                                Db::commit();
                                if($re['type'] == 1){
                                    ys_admin_logs('审核通过入驻保证金线下支付凭证','rz_pic',$id);
                                }else{
                                    ys_admin_logs('审核通过自营保证金线下支付凭证','rz_pic',$id);
                                }
                                $value = array('status'=>1,'mess'=>'设置成功');
                            } catch (\Exception $e) {
                                // 回滚事务
                                Db::rollback();
                                $value = array('status'=>0,'mess'=>'设置失败');
                            }
                        }elseif($checked == 2){
                            if(input('post.remarks')){
                                $remarks = input('post.remarks');
                                Db::startTrans();
                                try{
                                    Db::name('rz_pic')->update(['checked'=>$checked,'remarks'=>$remarks,'checked_time'=>time(),'id'=>$id]);
                                    if($re['type'] == 1){
                                        Db::name('shop_admin')->where('id',$re['shop_admin_id'])->update(['rz_pay'=>3]);
                                        ys_admin_logs('拒绝入驻保证金线下支付凭证','rz_pic',$id);
                                    }else{
                                        Db::name('shop_admin')->where('id',$re['shop_admin_id'])->update(['zy_pay'=>3]);
                                        ys_admin_logs('拒绝自营保证金线下支付凭证','rz_pic',$id);
                                    }
                                    Db::commit();
                                    $value = array('status'=>1,'mess'=>'设置成功');
                                }catch (\Exception $e){
                                    Db::rollback();
                                    $value = array('status'=>0,'mess'=>'设置失败');
                                }
                            }else{
                                $value = array('status'=>0, 'mess'=>'请填写失败原因');
                            }
                        }
                    }else{
                        $value = array('status'=>0,'mess'=>'参数错误，设置失败');
                    }
                }else{
                    $value = array('status'=>0,'mess'=>'参数错误，设置失败');
                }
            }else{
                $value = array('status'=>0,'mess'=>'参数错误，设置失败');
            }
            return json($value);
        }else{
            $id = input('id');
            $info = Db::name('rz_pic')->alias('a')
                ->join('apply_info b','a.apply_id = b.id')
                ->field('a.id as rz_id,a.url,a.checked as rz_checked,a.remarks as rz_remarks,a.price,b.*')
                ->where('a.id',$id)
                ->find();

            $cids = Db::name('manage_apply')->where('apply_id',$info['id'])->column('cate_id');
            $cateres = Db::name('category')->whereIn('id',$cids)->select();
            $this->assign('applys',$info);
            $this->assign('cateres',$cateres);
            return $this->fetch();
        }
    }
}
