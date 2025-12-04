<?php
declare(strict_types=1);

namespace app\internal\validate;

use function app\internal\phoneNumberCreate;

trait phoneNumber
{
    /**
     * @param $value
     * @param $rule
     * @param $data
     * @return bool|string
     */
    public function phone($value, $rule, $data)
    {
        $countryCode = (string)$data[$rule] ?? null;

        try {
            phoneNumberCreate($value, $countryCode);
            return true;
        } catch (\Exception $e) {
            return '电话号码格式错误';
        }
    }
}