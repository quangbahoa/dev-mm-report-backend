<?php
declare(strict_types=1);

namespace app\promotion\model\activity\goodsWheel;

final class Goods
{
    private const ATTR_PIC            = 'pic';
    private const ATTR_ORIGINAL_PRICE = 'original_price';
    private const ATTR_DISCOUNT_PRICE = 'discount_price';

    private string $pic           = '';
    private int    $originalPrice = 0;
    private int    $discountPrice = 0;

    public function __construct(string $pic, int $originalPrice, int $discountPrice)
    {
        if (empty($pic)) {
            throw new \InvalidArgumentException('商品图片不能为空');
        }

        if ($originalPrice <= 0) {
            throw new \InvalidArgumentException('商品原价必须大于0');
        }

        if ($discountPrice <= 0) {
            throw new \InvalidArgumentException('商品折扣价必须大于0');
        }

        if ($originalPrice <= $discountPrice) {
            throw new \InvalidArgumentException('商品原价必须大于折扣价');
        }

        $this->pic           = $pic;
        $this->originalPrice = $originalPrice;
        $this->discountPrice = $discountPrice;
    }

    /**
     * @param array $attrs
     * @return self
     * @throws \ReflectionException
     */
    public static function fromAttrs(array $attrs): self
    {
        static $refClass = null;
        if (is_null($refClass)) {
            $refClass = new \ReflectionClass(self::class);
        }

        $obj = $refClass->newInstanceWithoutConstructor();
        if (isset($attrs[self::ATTR_PIC]) && is_string($attrs[self::ATTR_PIC])) {
            $obj->pic = $attrs[self::ATTR_PIC];
        }

        if (isset($attrs[self::ATTR_ORIGINAL_PRICE]) && is_int($attrs[self::ATTR_ORIGINAL_PRICE])) {
            $obj->originalPrice = $attrs[self::ATTR_ORIGINAL_PRICE];
        }

        if (isset($attrs[self::ATTR_DISCOUNT_PRICE]) && is_int($attrs[self::ATTR_DISCOUNT_PRICE])) {
            $obj->discountPrice = $attrs[self::ATTR_DISCOUNT_PRICE];
        }

        return $obj;
    }

    public static function toAttrs(self $obj): array
    {
        return [
            self::ATTR_PIC            => $obj->pic,
            self::ATTR_ORIGINAL_PRICE => $obj->originalPrice,
            self::ATTR_DISCOUNT_PRICE => $obj->discountPrice,
        ];
    }

    public function pic(): string
    {
        return $this->pic;
    }

    public function originalPrice(): int
    {
        return $this->originalPrice;
    }

    public function discountPrice(): int
    {
        return $this->discountPrice;
    }
}