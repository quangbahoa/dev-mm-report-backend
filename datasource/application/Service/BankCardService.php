<?php

namespace app\Service;

use app\api\model\GoodsOption;
use app\api\model\Goods as GoodsModel;
use think\Collection;
use think\Db;

class BankCardService
{
    const CLIENT_USER = 'user';
    const CLIENT_SELLER = 'seller';
    const CLIENT_BBCB = 'bbcb';


    public static function getBankList($client)
    {
        return Db::name('bank')->where('client', 'like', '%' . $client . '%')
            ->field('id,title,number_limit')
            ->select();
    }

    public static function checkCardNumber($card_number, $bank)
    {
        if ($bank['number_limit'] > 0 && strlen($card_number) != $bank['number_limit']) {
            return lang('银行卡号位数必须是') . $bank['number_limit'];
        }
        return true;
    }
}
