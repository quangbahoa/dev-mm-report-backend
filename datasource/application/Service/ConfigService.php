<?php

namespace app\Service;

use think\Cache;
use think\Db;

class ConfigService
{
    public static function getAdminConfig($key)
    {
        $cacheKey    = 'admin:config:' . $key; // 添加前缀
        $cachedValue = cache($cacheKey);
        // if ($cachedValue !== false) {
        //     return $cachedValue;
        // }

        // 从数据库中读取配置
        $config = Db::name('admin_config')->where('key', $key)->find();
        if ($config) {
            // 存入缓存
            cache($cacheKey, $config['value']);
            return $config['value'];
        }

        return null; // 如果没有找到配置，返回 null
    }

    public static function clearAdminConfigCache()
    {

    }

    public static function getpri($pri_id_list, $admin_id)
    {
        if ($pri_id_list == '*') {
            $menu = Db::name('privilege')->where('pid', 0)->where('status', 1)->order('sort asc')->select();
            foreach ($menu as $key => $val) {
                $menu[$key]['child'] = Db::name('privilege')->where('pid', $val['id'])->where('status', 1)->order('sort asc')->select();
                foreach ($menu[$key]['child'] as $k => $v) {
                    $menu[$key]['child'][$k]['child'] = Db::name('privilege')->where('pid', $v['id'])->where('status', 1)->order('sort asc')->select();
                }
            }
            cache('menu:' . $admin_id, $menu);
//            session('menu',$menu);
        } else {
            $menu = Db::name('privilege')->field('id,icon,pri_name,pid,mname,cname,aname,fwname')->where('pid', 0)->where('status', 1)->where('id', 'in', $pri_id_list)->select();

            foreach ($menu as $key => $val) {
                $menu[$key]['child'] = Db::name('privilege')->where('pid', $val['id'])->where('id', 'in', $pri_id_list)->where('status', 1)->order('sort asc')->select();
                foreach ($menu[$key]['child'] as $k => $v) {
                    $menu[$key]['child'][$k]['child'] = Db::name('privilege')->where('pid', $v['id'])->where('status', 1)->order('sort asc')->select();
                }
            }
            cache('menu:' . $admin_id, $menu);
//            session('menu',$menu);
        }
        return $menu;
    }
}
