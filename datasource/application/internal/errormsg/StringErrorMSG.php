<?php
declare(strict_types=1);

namespace app\internal\errormsg;

class StringErrorMSG implements ErrorMSG
{
    private string $str;

    public function __construct(string $str)
    {
        $this->str = $str;
    }

    public function __toString(): string
    {
        return $this->str;
    }
}