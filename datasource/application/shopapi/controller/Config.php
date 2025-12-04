<?php

namespace app\shopapi\controller;

use think\Db;


class Config extends Common
{
    /*
     * 获取过审配置信息
     */
    public function getShowConfig()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId  = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }
        $configModel = new ConfigModel();
        $examineInfo = $configModel->getExamine();
        datamsg(200, '获取配置信息', $examineInfo);
    }

    /**
     * 获取配置信息
     */
    public function getConfig()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId  = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }
        $ename   = [
            'web_url_type',
            'web_url',
        ];
        $getList = Db::name("config")->whereIn("ename", $ename)->select();
        foreach ($getList as $key => $value) {
            $getList[$value['ename']] = $value;
        }
        $responseResult = [];
        foreach ($ename as $k => $v) {
            if (!isset($getList[$v]['value'])) {
                $vlue = false;
            } else {
                if ($getList[$v]['value'] == '0') {
                    $value = false;
                } else {
                    $value = $getList[$v]['value'];
                }
            }
            $responseResult[$v] = $value;
        }
        datamsg(200, '获取成功', $responseResult);//$responseResult
    }

    //公共配置
    public function lst()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }

        $list['apply_explain'] = Db::name('config')->where('ename', 'apply_explain')->value('value');
        $list['apply_img']     = Db::name('config')->where('ename', 'apply_img')->value('value');

        // 客服链接
        $list['customer_service_link'] = (string)Db::name('config')->where('ename', 'web_link')->value('value');

        datamsg(200, '获取成功', $list);
    }

    //协议列表
    public function policy()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }
        $langId = Db::name('lang')->where('lang_code', $this->langCode)->value('id');
        if (empty($langId)) {
            datamsg(400, '语种不存在');
        }

        $list = Db::name('policy')->where('lang_id', $langId)->select();
        datamsg(200, '成功', $list);
    }

    public function getNewsDetail()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }
        $langId = Db::name('lang')->where('lang_code', $this->langCode)->value('id');
        if (empty($langId)) {
            datamsg(400, '语种不存在');
        }
        $detail = Db::name('news_lang')->where('news_id', input('post.id'))
            ->where('lang_id', $langId)
            ->field('ar_title', 'ar_content')
            ->find();
        datamsg(200, 'success', $detail);
    }
}