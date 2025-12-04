<?php
declare(strict_types=1);

namespace app\promotion\controller\admin\records;


use app\admin\controller\Common;
use app\promotion\model\record\ExportFile;

class Registered extends Common
{
    public function index()
    {
        $registerAtStart = input('register_at_start/s', '');
        $registerAtEnd   = input('register_at_end/s', '');
        $promotionKey    = input('promotion_key/s', '');

        $query = (new \app\promotion\model\record\MemberRegistered())->order('id', 'desc');
        if ($registerAtStart !== '') {
            $query = $query->where('registered_at', '>=', (new \DateTimeImmutable($registerAtStart))->setTime(0, 0, 0)->format('Y-m-d H:i:s'));
        }

        if ($registerAtEnd !== '') {
            $query = $query->where('registered_at', '<=', (new \DateTimeImmutable($registerAtEnd))->setTime(23, 59, 59)->format('Y-m-d H:i:s'));
        }

        if ($promotionKey !== '') {
            $query = $query->where('promotion_key', 'like', "%$promotionKey%");
        }

        $list = $query->paginate(25, false, ['query' => request()->param()]);

        return $this->fetch('', compact('list'));
    }

    public function exports()
    {
        $query = (new ExportFile())
            ->where('record_type', ExportFile::RECORD_TYPE_MEMBER_REGISTERED)
            ->whereNotNull('ended_at');
        $list  = $query->order('id', 'desc')->paginate(25, false, ['query' => request()->param()]);

        return $this->fetch('', compact('list'));
    }
}