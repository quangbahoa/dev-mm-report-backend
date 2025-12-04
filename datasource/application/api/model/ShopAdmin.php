<?php
declare(strict_types=1);

namespace app\api\model;

use app\internal\model\traits\NewModelQuery;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\exception\DbException;

class ShopAdmin extends \app\internal\model\ShopAdmin
{
    use NewModelQuery;

    /**
     * 商家是否缴纳了自营保证金
     * @param int $shopID
     * @return bool
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function isSelfDepositPaidByShopID(int $shopID): bool
    {
        /** @var self|null $shopAdmin */
        $shopAdmin = (new ShopAdmin)->where('shop_id', $shopID)->find();
        return $shopAdmin && $shopAdmin->isSelfDepositPaid();
    }
}