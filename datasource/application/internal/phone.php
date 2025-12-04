<?php
declare(strict_types=1);

namespace app\internal;

use app\internal\phoneNumber\PhoneNumber;

/**
 * 电话号码创建
 * @param string $phone
 * @param string|null $countryCode
 * @return PhoneNumber
 * @throws \Exception
 */
function phoneNumberCreate(string $phone, ?string $countryCode = null): PhoneNumber
{
    if ($countryCode === null || $countryCode === '') {
        $countryCode = \app\internal\phoneNumber\vnm\PhoneNumber::COUNTRY_CODE;
    }
    switch ($countryCode) {
        case \app\internal\phoneNumber\vnm\PhoneNumber::COUNTRY_CODE:
            return new \app\internal\phoneNumber\vnm\PhoneNumber($phone);
        default:
            throw new \Exception('the country is not supported yet.');
    }
}

/**
 * 规范化电话号码 展示使用
 *
 * @param string $phone
 * @param string|null $countryCode
 * @return string
 */
function phoneNumberNormalize(string $phone, ?string $countryCode = null): string
{
    if ($countryCode === null) {
        $countryCode = \app\internal\phoneNumber\vnm\PhoneNumber::COUNTRY_CODE;
    }

    switch ($countryCode) {
        case \app\internal\phoneNumber\vnm\PhoneNumber::COUNTRY_CODE:
            return \app\internal\phoneNumber\vnm\PhoneNumber::normalizePhoneNumber($phone);
        default:
            return $phone;
    }
}