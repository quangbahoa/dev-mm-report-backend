<?php

namespace app\admin\controller;

use think\Db;

class Policy extends Common{

    public function lst(){
        $langs = Db::name('lang')->alias('a')
            ->join('country b','a.id=b.lang_id')
            ->where('b.checked=1')
            ->field('a.*')
            ->order('b.id asc')
            ->select();

        $user = Db::name('policy')->where('type',1)->select();
        $privacy = Db::name('policy')->where('type',2)->select();
        $pay_server = Db::name('policy')->where('type',3)->select();
        $pay_privacy = Db::name('policy')->where('type',4)->select();
        $shop_apply = Db::name('policy')->where('type',5)->select();
        $privacy_protect = Db::name('policy')->where('type',6)->select();
        $filing_terms = Db::name('policy')->where('type',7)->select();
        $operating_regulations = Db::name('policy')->where('type',8)->select();

        $this->assign('user',$user);
        $this->assign('privacy',$privacy);
        $this->assign('pay_server',$pay_server);
        $this->assign('pay_privacy',$pay_privacy);
        $this->assign('shop_apply',$shop_apply);
        $this->assign('privacy_protect',$privacy_protect);
        $this->assign('filing_terms',$filing_terms);
        $this->assign('operating_regulations',$operating_regulations);
        $this->assign('langs', $langs);
        return $this->fetch();
    }

    public function save(){
        $data = input('post.');
        $langs = Db::name('lang')->alias('a')
            ->join('country b','a.id=b.lang_id')
            ->where('b.checked=1')
            ->field('a.*')
            ->order('b.id asc')
            ->select();
        // 启动事务
        Db::startTrans();
        try {
            foreach ($langs as $v){
                //判断多语言协议是否存在
                $user = Db::name('policy')->where(['type'=>1,'lang_id'=>$v['id']])->find();
                if (empty($user)){
                    Db::name('policy')->insert(['type'=>1,'lang_id'=>$v['id'],'content'=>$data['user_'.$v['lang_code']]]);
                }else{
                    Db::name('policy')->where(['type'=>1,'lang_id'=>$v['id']])->update(['content'=>$data['user_'.$v['lang_code']]]);
                }

                $privacy = Db::name('policy')->where(['type'=>2,'lang_id'=>$v['id']])->find();
                if (empty($privacy)){
                    Db::name('policy')->insert(['type'=>2,'lang_id'=>$v['id'],'content'=>$data['privacy_'.$v['lang_code']]]);
                }else{
                    Db::name('policy')->where(['type'=>2,'lang_id'=>$v['id']])->update(['content'=>$data['privacy_'.$v['lang_code']]]);
                }

                $pay_server = Db::name('policy')->where(['type'=>3,'lang_id'=>$v['id']])->find();
                if (empty($pay_server)){
                    Db::name('policy')->insert(['type'=>3,'lang_id'=>$v['id'],'content'=>$data['pay_server_'.$v['lang_code']]]);
                }else{
                    Db::name('policy')->where(['type'=>3,'lang_id'=>$v['id']])->update(['content'=>$data['pay_server_'.$v['lang_code']]]);
                }

                $pay_privacy = Db::name('policy')->where(['type'=>4,'lang_id'=>$v['id']])->find();
                if (empty($pay_privacy)){
                    Db::name('policy')->insert(['type'=>4,'lang_id'=>$v['id'],'content'=>$data['pay_privacy_'.$v['lang_code']]]);
                }else{
                    Db::name('policy')->where(['type'=>4,'lang_id'=>$v['id']])->update(['content'=>$data['pay_privacy_'.$v['lang_code']]]);
                }

                $shop_apply = Db::name('policy')->where(['type'=>5,'lang_id'=>$v['id']])->find();
                if (empty($shop_apply)){
                    Db::name('policy')->insert(['type'=>5,'lang_id'=>$v['id'],'content'=>$data['shop_apply_'.$v['lang_code']]]);
                }else{
                    Db::name('policy')->where(['type'=>5,'lang_id'=>$v['id']])->update(['content'=>$data['shop_apply_'.$v['lang_code']]]);
                }

                $privacy_protect = Db::name('policy')->where(['type'=>6,'lang_id'=>$v['id']])->find();
                if (empty($privacy_protect)){
                    Db::name('policy')->insert(['type'=>6,'lang_id'=>$v['id'],'content'=>$data['privacy_protect_'.$v['lang_code']]]);
                }else{
                    Db::name('policy')->where(['type'=>6,'lang_id'=>$v['id']])->update(['content'=>$data['privacy_protect_'.$v['lang_code']]]);
                }

                $filing_terms = Db::name('policy')->where(['type'=>7,'lang_id'=>$v['id']])->find();
                if (empty($filing_terms)){
                    Db::name('policy')->insert(['type'=>7,'lang_id'=>$v['id'],'content'=>$data['filing_terms_'.$v['lang_code']]]);
                }else{
                    Db::name('policy')->where(['type'=>7,'lang_id'=>$v['id']])->update(['content'=>$data['filing_terms_'.$v['lang_code']]]);
                }

                $operating_regulations = Db::name('policy')->where(['type'=>8,'lang_id'=>$v['id']])->find();
                if (empty($operating_regulations)){
                    Db::name('policy')->insert(['type'=>8,'lang_id'=>$v['id'],'content'=>$data['filing_terms_'.$v['lang_code']]]);
                }else{
                    Db::name('policy')->where(['type'=>8,'lang_id'=>$v['id']])->update(['content'=>$data['filing_terms_'.$v['lang_code']]]);
                }
            }

            // 提交事务
            Db::commit();
            ys_admin_logs('修改系统协议','policy','');
            $value = array('status'=>1, 'mess'=>'保存成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            $value = array('status'=>0,'mess'=>'保存失败');
        }

        return json($value);
    }
}
