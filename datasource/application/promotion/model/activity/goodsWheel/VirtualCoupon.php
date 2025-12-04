<?php
declare(strict_types=1);

namespace app\promotion\model\activity\goodsWheel;

final class VirtualCoupon
{
    private const ATTR_NEEDS_PRICE    = 'needs_price';
    private const ATTR_DISCOUNT_PRICE = 'discount_price';

    private int $needsPrice    = 0;
    private int $discountPrice = 0;

    public function __construct(int $needsPrice, int $discountPrice)
    {
        if ($needsPrice <= 0) {
            throw new \InvalidArgumentException('优惠券所需金额必须大于0');
        }

        if ($discountPrice <= 0) {
            throw new \InvalidArgumentException('优惠券折扣金额必须大于0');
        }

        if ($needsPrice < $discountPrice) {
            throw new \InvalidArgumentException('优惠券折扣金额不能大于所需金额');
        }

        $this->needsPrice    = $needsPrice;
        $this->discountPrice = $discountPrice;
    }

    public static function fromAttrs(array $attrs): array
    {
        static $refClass = null;
        if (is_null($refClass)) {
            $refClass = new \ReflectionClass(self::class);
        }

        $obj = $refClass->newInstanceWithoutConstructor();
        if (isset($attrs[self::ATTR_NEEDS_PRICE]) && is_int($attrs[self::ATTR_NEEDS_PRICE])) {
            $obj->needsPrice = $attrs[self::ATTR_NEEDS_PRICE];
        }

        if (isset($attrs[self::ATTR_DISCOUNT_PRICE]) && is_int($attrs[self::ATTR_DISCOUNT_PRICE])) {
            $obj->discountPrice = $attrs[self::ATTR_DISCOUNT_PRICE];
        }
    }

    public static function toAttrs(self $obj): array
    {
        return [
            'needs_price'    => $obj->needsPrice,
            'discount_price' => $obj->discountPrice,
        ];
    }

    public function __toString(): string
    {
        return "所需金额：{$this->needsPrice}元，优惠金额：{$this->discountPrice}元";
    }

    public function needsPrice(): int
    {
        return $this->needsPrice;
    }

    public function discountPrice(): int
    {
        return $this->discountPrice;
    }
}