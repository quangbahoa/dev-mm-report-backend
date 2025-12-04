<?php
declare(strict_types=1);

namespace app\internal\model\traits;

use app\internal\model\Exceptions\OrderNumberGenerationException;
use think\Model;

/**
 * @mixin Model
 */
trait OrderNumberGenerator
{
    /**
     * 生成订单号
     *
     * @param string $orderNumberField 订单号字段
     * @param string $numberPrefix 订单号前缀
     * @param int $tryTimes 生成订单号尝试次数
     * @return string 生成的订单号
     * @throws OrderNumberGenerationException
     */
    protected static function generateOrderNumber(string $orderNumberField, string $numberPrefix = '', int $tryTimes = 5): string
    {
        for ($i = 0; $i < $tryTimes; $i++) {
            $number = generateOrderNumber($numberPrefix);

            $exists = (new static)->where($orderNumberField, $number)->value(1);
            if (!$exists) {
                return $number;
            }
        }

        throw new OrderNumberGenerationException();
    }
}
