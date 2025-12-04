<?php
declare(strict_types=1);

namespace app\api\model;

class ShopVacation extends \app\internal\model\ShopVacation
{
    /**
     * 商家是否在休假期
     * @param int $shopID
     * @return bool
     */
    public static function isInVacationByShopID(int $shopID): bool {
        $currentData = (new \DateTimeImmutable())->setTime(0,0);
        return (bool)(new self)
            ->where('shop_id', $shopID)
            ->where('start', '<=', $currentData->getTimestamp())
            ->where('end', '>=', $currentData->getTimestamp())
            ->where('is_end', '=', self::IS_END_FALSE)
            ->value('1');
    }
}