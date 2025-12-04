<?php
declare(strict_types=1);

namespace app\api\model;

use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\exception\DbException;

class ShopContent extends \app\internal\model\ShopContent
{
    /**
     * @throws ModelNotFoundException
     * @throws DbException
     * @throws DataNotFoundException
     */
    public static function FetchByShopId(int $shop_id): ?self
    {
        return (new ShopContent)->where('shop_id', $shop_id)->find();
    }
}