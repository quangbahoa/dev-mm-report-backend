<?php

namespace app\supplieradmin\controller;

use think\Db;

class Amountlog extends Common
{
    public function lst()
    {
        $starttime = input('starttime/s', '');
        $endtime   = input('endtime/s', '');

        $query = Db::name('supplier_amount_log')->alias('a')
            ->join('member b', 'a.user_id=b.id')
            ->field('a.*,b.email,b.user_name')
            ->order('a.id', 'desc');

        if ($starttime !== '') {
            $query->where('a.created_at', '>=', (new \DateTimeImmutable($starttime))->setTime(0, 0, 0)->format('Y-m-d H:i:s'));
        }

        if ($endtime !== '') {
            $query->where('a.created_at', '<=', (new \DateTimeImmutable($endtime))->setTime(23, 59, 59)->format('Y-m-d H:i:s'));
        }

        $list = $query->paginate(self::DEFAULT_PAGE_SIZE, false, ['query' => request()->param()]);

        $this->assign('list', $list);
        $this->assign('page', $list->render());
        $this->assign('pnum', input('page/d', 1));

        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        }
        return $this->fetch('lst');
    }


    /**
     * @return mixed
     * @throws \think\exception\DbException
     * @deprecated 弃用
     */
    public function lst_old()
    {
        $filter = input('filter');
        if (!$filter || !in_array($filter, [1, 2, 3, 4, 5, 10])) {
            $filter = 10;
        }
        $where = $search = [];
        switch ($filter) {
            case 1:
                $where['a.checked'] = 0;
                break;
            case 2:
                $where['a.checked']  = 1;
                $where['a.complete'] = 0;
                break;
            case 3:
                $where['a.checked']  = 1;
                $where['a.complete'] = 1;
                break;
            case 4:
                $where['a.checked']  = 1;
                $where['a.complete'] = 2;
                break;
            case 5:
                $where['a.checked'] = 2;
                break;
        }

        $keyword = '';
        if (input('post.keyword')) {
            $keyword               = input('post.keyword');
            $search['a.tx_number'] = ['like', '%' . $keyword . '%'];
        }

        $starttime = 0;
        if (input('post.starttime')) {
            $starttime              = input('post.starttime');
            $search['a.created_at'] = ['>', $starttime];
        }
        $endtime = 0;
        if (input('post.endtime')) {
            $endtime                = input('post.endtime');
            $search['a.created_at'] = ['<', $endtime];
            if (input('post.starttime')) {
                $search['a.created_at'] = ['between', [$starttime, $endtime]];
            }
        }

        $list = Db::name('supplier_amount_log')->alias('a')
            ->join('member b', 'a.user_id=b.id')
            ->field('a.*,b.email,b.user_name')
            ->where($where)
            ->where($search)
            ->order('a.id', 'desc')
            ->paginate(25);
        $page = $list->render();

        if (input('page')) {
            $pnum = input('page');
        } else {
            $pnum = 1;
        }
        $this->assign('filter', $filter);
        $this->assign('pnum', $pnum);
        $this->assign('keyword', $keyword);
        $this->assign('starttime', $starttime);
        $this->assign('endtime', $endtime);
        $this->assign('page', $page);// 赋值分页输出
        $this->assign('list', $list);// 赋值数据集
        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        } else {
            return $this->fetch('lst');
        }
    }
}