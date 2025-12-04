<?php

namespace app\admin\controller;

use app\Service\AppUpdateService;
use think\Db;

class AppUpdate extends Common
{
    public function lst()
    {
        $pnum = input('page', 1);
        $list = Db::name('app_update_config')
            ->order('id desc')
            ->paginate(25)
            ->each(function ($item) {
                $item['is_open']       = AppUpdateService::getIsOpenText($item['is_open']);
                $item['show_popup']    = AppUpdateService::getShowPopupText($item['show_popup']);
                $item['force_update']  = AppUpdateService::getForceUpdateText($item['force_update']);
                $item['update_method'] = AppUpdateService::getUpdateMethodText($item['update_method']);
                $item['client']        = AppUpdateService::getClientText($item['client']);
                return $item;
            });

        $page = $list->appends(request()->param())->render();
        $this->assign([
            'pnum' => $pnum,
            'page' => $page,
            'list' => $list,
        ]);
        return $this->fetch();
    }

    public function add()
    {
        if (request()->isGet()) {
            $this->assign([
                'isOpen'       => AppUpdateService::IS_OPEN,
                'showPopup'    => AppUpdateService::SHOW_POPUP,
                'forceUpdate'  => AppUpdateService::FORCE_UPDATE,
                'updateMethod' => AppUpdateService::UPDATE_METHOD,
                'client'       => AppUpdateService::CLIENT,
            ]);
            return $this->fetch();
        }

        $data = input('post.');
        $this->validateData($data);

        // 创建记录
        try {
            $data['created_at'] = date('Y-m-d H:i:s');
            Db::name('app_update_config')->insert($data);
            datamsg(1, '添加成功');
        } catch (\Exception $e) {
            datamsg(400, '添加失败: ' . $e->getMessage());
        }
    }

    public function edit()
    {
        $id   = input('id');
        $info = Db::name('app_update_config')->where('id', $id)->find();

        if (!$info) {
            datamsg(400, '配置不存在');
        }

        if (request()->isGet()) {
            // 处理更新内容展示
            $info['update_content'] = json_decode($info['update_content'], true);

            $this->assign([
                'isOpen'       => AppUpdateService::IS_OPEN,
                'showPopup'    => AppUpdateService::SHOW_POPUP,
                'forceUpdate'  => AppUpdateService::FORCE_UPDATE,
                'updateMethod' => AppUpdateService::UPDATE_METHOD,
                'client'       => AppUpdateService::CLIENT,
                'data'         => $info,
            ]);
            return $this->fetch();
        }

        $data = input('post.');
        $this->validateData($data, $id);

        // 更新记录
        try {
            Db::name('app_update_config')->where('id', $id)->update($data);
            datamsg(1, '更新成功');
        } catch (\Exception $e) {
            datamsg(400, '更新失败: ' . $e->getMessage());
        }
    }

    public function delete()
    {
        $id     = input('id');
        $config = Db::name('app_update_config')->where('id', $id)->find();

        if (!$config) {
            datamsg(400, '配置不存在');
        }

        try {
            Db::name('app_update_config')->where('id', $id)->delete();
            datamsg(1, '删除成功');
        } catch (\Exception $e) {
            datamsg(400, '删除失败: ' . $e->getMessage());
        }
    }

    // 验证逻辑
    private function validateData(&$data, $id = null)
    {
        if (!in_array($data['is_open'], array_keys(AppUpdateService::IS_OPEN))) {
            datamsg(400, '无效的开放类型');
        }

        if (!in_array($data['show_popup'], array_keys(AppUpdateService::SHOW_POPUP))) {
            datamsg(400, '无效的弹窗设置');
        }

        if (!in_array($data['force_update'], array_keys(AppUpdateService::FORCE_UPDATE))) {
            datamsg(400, '无效的更新方式');
        }

        if (empty($data['platform'])) {
            datamsg(400, '平台不能为空');
        }

        if (!in_array($data['update_method'], array_keys(AppUpdateService::UPDATE_METHOD))) {
            datamsg(400, '无效的更新方式');
        }

        if (!is_numeric($data['version_code']) || $data['version_code'] < 0) {
            datamsg(400, '版本号必须为正整数');
        }

        if (empty($data['version_name']) || empty($data['version_display'])) {
            datamsg(400, '版本名称与展示版本号不能为空');
        }

        if (empty($data['download_url'])) {
            datamsg(400, '下载地址不能为空');
        }

        if (!is_numeric($data['popup_cooldown']) || $data['popup_cooldown'] < 0) {
            datamsg(400, '弹窗冷却时间必须为正整数');
        }

        if (!in_array($data['client'], array_keys(AppUpdateService::CLIENT))) {
            datamsg(400, '客户端无效');
        }

        // 多语言内容处理
        $content = [];
        foreach ($data as $key => $value) {
            if (strpos($key, 'update_content_') === 0) {
                $lang = substr($key, 15);
                if (empty(trim($value))) {
                    datamsg(400, "{$lang}语言的更新内容不能为空");
                }
                $content[$lang] = trim($value);
                unset($data[$key]);
            }
        }

        if (empty($content)) {
            datamsg(400, '至少需要提供一种语言的更新内容');
        }
        $data['update_content'] = json_encode($content, JSON_UNESCAPED_UNICODE);


        $query = Db::name('app_update_config')->where('platform', $data['platform'])->where('version_code', $data['version_code']);

        if ($id != null) {
            $query->where('id', '<>', $id);
        }
        $appUpdate = $query->find();
        if ($appUpdate != null) {
            datamsg(400, '版本号已存在');
        }
    }
}