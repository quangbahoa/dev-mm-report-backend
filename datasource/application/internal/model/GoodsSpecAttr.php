<?php
declare(strict_types=1);

namespace app\internal\model;

/**
 * 商品 规格 属性 模型
 * 值对象
 */
final class GoodsSpecAttr
{
    const SPEC_ITEM_STR_SEPARATOR = '_';

    private array $specItemIDs;

    private function __construct(int ...$specItemIDs)
    {
        $specItemIDs = self::normalizeSpecItemIDs(...$specItemIDs);

        if (empty($specItemIDs)) {
            throw new \InvalidArgumentException('specification items cannot be empty');
        }

        $this->specItemIDs = $specItemIDs;
    }

    /**
     * 创建规格属性
     *
     * @param int ...$specItemIDs
     * @return self|null
     */
    public static function fromSpecItemIDs(int ...$specItemIDs): ?self
    {
        if (empty($specItemIDs)) {
            return null;
        }

        return new self(...$specItemIDs);
    }

    /**
     * 创建规格属性
     *
     * @param string $specItemStr
     * @param string $separator
     * @return self|null
     */
    public static function fromSpecItemIDsStr(string $specItemStr, string $separator = self::SPEC_ITEM_STR_SEPARATOR): ?self
    {
        $specItemStr = trim($specItemStr);

        if (empty($specItemStr)) {
            return null;
        }

        if ($separator === '') {
            throw new \InvalidArgumentException('separator cannot be empty');
        }

        $specItemIDs = array_map('intval', explode($separator, $specItemStr));

        return new self(...$specItemIDs);
    }

    /**
     * 转换为数组
     * @return array
     */
    public function specItemIDs(): array
    {
        return $this->specItemIDs;
    }

    /**
     * 转换为字符串
     *
     * @param string $separator
     * @return string
     */
    public function toString(string $separator = self::SPEC_ITEM_STR_SEPARATOR): string
    {
        if ($separator === '') {
            throw new \InvalidArgumentException('separator cannot be empty');
        }

        return implode($separator, $this->specItemIDs);
    }

    /**
     * 规范化规格项ID数组
     *
     * @param int ...$specItemIDS
     * @return array
     */
    private static function normalizeSpecItemIDs(int ...$specItemIDS): array
    {
        $specItemIDS = array_filter($specItemIDS);
        sort($specItemIDS);

        return $specItemIDS;
    }
}