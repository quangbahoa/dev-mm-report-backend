<?php
declare(strict_types=1);

namespace app\internal\phoneNumber;

class CommonPhoneNumber implements PhoneNumber
{
    private string $number;
    private string $countryCode;

    public function __construct(string $number, string $countryCode)
    {

        $this->number      = $number;
        $this->countryCode = $countryCode;
    }

    public function countryCode(): string
    {
        return $this->countryCode;
    }

    public function number(): string
    {
        return $this->number;
    }
}
