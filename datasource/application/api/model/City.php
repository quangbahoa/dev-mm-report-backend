<?php
declare(strict_types=1);

namespace app\api\model;

use app\internal\model\traits\fetcher\IDFetcher;

class City extends \app\internal\model\City
{
    use IDFetcher;
}