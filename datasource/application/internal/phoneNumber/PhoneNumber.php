<?php
declare(strict_types=1);

namespace app\internal\phoneNumber;

interface PhoneNumber
{
    /**
     * @return string
     */
    public function countryCode(): string;

    /**
     * @return string
     */
    public function number(): string;
}