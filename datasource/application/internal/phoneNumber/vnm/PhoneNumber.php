<?php
declare(strict_types=1);

namespace app\internal\phoneNumber\vnm;

class PhoneNumber implements \app\internal\phoneNumber\PhoneNumber
{
    const COUNTRY_CODE = '84';

    const PATTERN = '/^0?([1-9]\d{8})$/';

    private string $number;

    /**
     * @param string $number
     */
    public function __construct(string $number)
    {
        if (!preg_match(self::PATTERN, $number, $matches)) {
            throw new \InvalidArgumentException('Invalid phone number');
        }
        $this->number = $matches[1];
    }

    /**
     * 国家代码
     * @return string
     */
    public function countryCode(): string
    {
        return self::COUNTRY_CODE;
    }

    /**
     * 号码
     * @return string
     */
    public function number(): string
    {
        return $this->number;
    }

    /**
     * 规范化电话号码
     * @param string $phone
     * @return string
     */
    public static function normalizePhoneNumber(string $phone): string
    {
        if (strlen($phone) === 9) {
            return "0{$phone}";
        }
        return $phone;
    }
}