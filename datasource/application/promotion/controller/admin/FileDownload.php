<?php
declare(strict_types=1);

namespace app\promotion\controller\admin;

use app\admin\controller\Common;

class FileDownload extends Common
{
    public function download(string $filename)
    {
        if (!file_exists($filename)) {
            $this->error('文件不存在');
        }
        header('Content-Description: File Transfer');
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . basename($filename) . '"');
        header('Expires: 0');
        header('Cache-Control: must-revalidate');
        header('Pragma: public');
        header('Content-Length: ' . filesize($filename));
        readfile($filename);
    }
}