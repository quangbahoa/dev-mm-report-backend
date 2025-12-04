<?php

namespace app\Service;

use think\Db;
use think\Log;

class ExportService
{
    public static function createTask($method, $admin_id, $file_name, $data, $client = 'admin')
    {
        $id = Db::name('export_files')->insertGetId([
            'admin_id'   => $admin_id,
            'method'     => $method,
            'file_name'  => $file_name,
            'data'       => json_encode($data),
            'created_at' => date('Y-m-d H:i:s'),
            'client'     => $client,
        ]);
        shell_exec('php ' . ROOT_PATH . 'think export ' . $id);
    }

    public static function checkTimeDifference($data, $day = 90)
    {
        if (!isset($data['starttime']) || !isset($data['endtime']) || $data['starttime'] == '' || $data['endtime'] == '') {
            header('Content-Type: application/json');
            echo json_encode(['status' => 0, 'mess' => '请选择时间']);
            die;
        }

        $startTime = strtotime($data['starttime']);
        $endTime   = strtotime($data['endtime']);

        // 检查结束时间是否大于开始时间
        if ($endTime < $startTime) {
            header('Content-Type: application/json');
            echo json_encode(['status' => 0, 'mess' => '结束时间不能小于开始时间']);
            die;
        }

        // 计算两者的时间差
        $diff = $endTime - $startTime;

        // 检查时间差是否超过x天
        if ($diff > $day * 24 * 60 * 60) {
            header('Content-Type: application/json');
            echo json_encode(['status' => 0, 'mess' => '时间间隔不能超过' . $day . '天']);
            die;
        }
    }
}
