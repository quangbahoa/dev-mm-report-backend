<?php

namespace app\Service;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;

class BranchService
{
    public static function getSaleDatabaseConfig()
    {
         return [
             'type'        => 'mysql',
             'hostname'    => '127.0.0.1',
             'database'    => 'muamau',
             'username'    => 'muamau',
             'password'    => '123456',
             'hostport'    => '3306',
             'charset'     => 'utf8',
             'prefix'      => 'sp_',
         ];
    }
}
