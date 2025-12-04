<?php
declare(strict_types=1);

namespace app\admin\controller;


use think\Db;

class ShopMcoinWithdraw extends Common
{
    public function index()
    {
        $list = Db::name('shop_mcoin_withdraws shop_micon_withdraws')
            ->join('sp_shops shops', 'shop_micon_withdraws.shop_id = shops.id', 'LEFT')
            ->join('sp_member member', 'shop_micon_withdraws.shop_id = member.shop_id', 'LEFT')
            ->field('shop_micon_withdraws.*, member.email, shops.shop_name')
            ->order('shop_micon_withdraws.id desc')
            ->paginate(25);

        $this->assign('list', $list);
        return $this->fetch();
    }
}