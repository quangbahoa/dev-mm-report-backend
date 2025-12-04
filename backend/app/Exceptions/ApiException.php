<?php

namespace App\Exceptions;

use Exception;

class ApiException extends Exception
{
    protected $code;
    protected $message;
    protected $data;

    public function __construct($message = '请求失败', $code = 400, $data = [])
    {
        parent::__construct($message, $code);
        $this->data = $data;
    }

    public function getData()
    {
        return $this->data;
    }
}
