<?php
declare(strict_types=1);

namespace app\api\model;

use app\internal\model\traits\fetcher\IDFetcher;

final class Province extends \app\internal\model\Province
{
    use IDFetcher;
}