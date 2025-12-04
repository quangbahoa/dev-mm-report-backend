<?php
declare(strict_types=1);

namespace app\promotion\common;

final class MURL
{
    const BASE_URL = 'https://m.muamau.com';
    const SHOP_URL = self::BASE_URL . '/pagesC/shop/storeDetails';

    private function __construct()
    {
    }

    public static function instance(): self
    {
        static $instance = null;
        if ($instance === null) {
            $instance = new self();
        }
        return $instance;
    }

    public function home(): string
    {
        return self::BASE_URL;
    }

    public function shop(int $shopID): string
    {
        return self::SHOP_URL . "?shop_id={$shopID}";
    }
}