<?php

namespace app\admin\controller;

use app\Service\PopupService;
use think\Db;

class Popup extends Common
{
    public function lst()
    {
        $pnum = input('page', 1);
        $list = Db::name('popup_config')
            ->order('id desc')
            ->paginate(25)->each(function ($item) {
                $item['platform']   = PopupService::getPlatformText($item['platform']);
                $item['frequency']  = PopupService::getFrequencyText($item['frequency']);
                $item['show_page']  = PopupService::getShowPageText($item['show_page']);
                $item['start_time'] = date('Y-m-d H:i:s', $item['start_time']);
                $item['end_time']   = date('Y-m-d H:i:s', $item['end_time']);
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
                'platforms'   => PopupService::PLATFORMS,
                'frequencies' => PopupService::FREQUENCIES,
                'show_pages'  => PopupService::SHOW_PAGES,
            ]);
            return $this->fetch();
        }

        $data = request()->only([
            'platform', 'show_page', 'start_time', 'end_time',
            'frequency', 'image_url', 'redirect_url', 'is_show',
        ]);

        // 参数校验
        if ($data['show_page'] == null || $data['image_url'] == null || $data['redirect_url'] == null || $data['is_show'] == null) {
            datamsg(400, '参数错误');
        }
        if (!in_array($data['platform'], array_keys(PopupService::PLATFORMS))) {
            datamsg(400, '无效的平台');
        }
        if (!in_array($data['frequency'], array_keys(PopupService::FREQUENCIES))) {
            datamsg(400, '无效的频率');
        }
        if (strtotime($data['start_time']) >= strtotime($data['end_time'])) {
            datamsg(400, '开始时间不能大于结束时间');
        }
        if (PopupService::hasTimeConflict($data['platform'], $data['start_time'], $data['end_time'])) {
            datamsg(400, '时间冲突');
        }

        $data['created_at'] = date('Y-m-d H:i:s');
        $data['start_time'] = strtotime($data['start_time']);
        $data['end_time']   = strtotime($data['end_time']);

        Db::name('popup_config')->insert($data);
        datamsg(1, 'success');
    }

    public function edit()
    {
        $popupConfig = Db::name('popup_config')->where('id', input('id'))->find();
        if (request()->isGet()) {
            $popupConfig['start_time'] = date('Y-m-d H:i:s', $popupConfig['start_time']);
            $popupConfig['end_time']   = date('Y-m-d H:i:s', $popupConfig['end_time']);
            $this->assign([
                'platforms'   => PopupService::PLATFORMS,
                'frequencies' => PopupService::FREQUENCIES,
                'show_pages'  => PopupService::SHOW_PAGES,
                'data'        => $popupConfig,
            ]);
            return $this->fetch();
        }

        $data = request()->only([
            'platform', 'show_page', 'start_time', 'end_time',
            'frequency', 'image_url', 'redirect_url', 'is_show',
        ]);

        if ($popupConfig == null) {
            datamsg(400, '数据不存在');
        }

        // 参数校验
        if ($data['show_page'] == null || $data['image_url'] == null || $data['redirect_url'] == null || $data['is_show'] == null) {
            datamsg(400, '参数错误');
        }
        if (!in_array($data['platform'], array_keys(PopupService::PLATFORMS))) {
            datamsg(400, '无效的平台');
        }
        if (!in_array($data['frequency'], array_keys(PopupService::FREQUENCIES))) {
            datamsg(400, '无效的频率');
        }
        if (strtotime($data['start_time']) >= strtotime($data['end_time'])) {
            datamsg(400, '开始时间不能大于结束时间');
        }
        if (PopupService::hasTimeConflict($data['platform'], $data['start_time'], $data['end_time'], $popupConfig['id'])) {
            datamsg(400, '时间冲突');
        }

        $data['start_time'] = strtotime($data['start_time']);
        $data['end_time']   = strtotime($data['end_time']);

        Db::name('popup_config')->where('id', $popupConfig['id'])->update($data);
        datamsg(1, 'success');
    }

    public function delete()
    {
        Db::name('popup_config')->where('id', input('id'))->delete();
        datamsg(1, 'success');
    }
}