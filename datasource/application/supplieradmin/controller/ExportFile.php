<?php

namespace app\supplieradmin\controller;

use think\Controller;
use think\Db;

class ExportFile extends Controller
{
    public function lst()
    {
        $admin_id = session('supplieradmin_id');
        $list     = Db::name('export_files')
            ->where('admin_id', $admin_id)
            ->where('client', 'bbcb')
            ->order('id desc')
            ->paginate(10);
        $count    = Db::name('export_files')->where('admin_id', $admin_id)->count();
        $page     = $list->render();

        if (input('page')) {
            $pnum = input('page');
        } else {
            $pnum = 1;
        }
        $this->assign([
            'list'  => $list,
            'page'  => $page,
            'pnum'  => $pnum,
            'count' => $count,
        ]);
        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        } else {
            return $this->fetch('lst');
        }
    }

    public function download()
    {
        $admin_id = session('supplieradmin_id');
        $file     = Db::name('export_files')->where('id', input('id'))->where('admin_id', $admin_id)->find();
        $filePath = ROOT_PATH . 'runtime/export/' . $file['file_name'];

        // 检查文件是否存在
        if (!file_exists($filePath)) {
            abort(404);
        }

        // 设置下载头部信息
        header('Content-Description: File Transfer');
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $file['file_name'] . '"');
        header('Expires: 0');
        header('Cache-Control: must-revalidate');
        header('Pragma: public');
        header('Content-Length: ' . filesize($filePath));

        // 清除输出缓冲区
        ob_clean();
        flush();

        // 读取文件并输出到响应中
        readfile($filePath);

        exit;
    }
}
