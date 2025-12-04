<?php
// +----------------------------------------------------------------------
// | ThinkPHP [ WE CAN DO IT JUST THINK ]
// +----------------------------------------------------------------------
// | Copyright (c) 2006-2016 http://thinkphp.cn All rights reserved.
// +----------------------------------------------------------------------
// | Licensed ( http://www.apache.org/licenses/LICENSE-2.0 )
// +----------------------------------------------------------------------
// | Author: yunwuxin <448901948@qq.com>
// +----------------------------------------------------------------------

return [
    'app\Console\Commands\Test',
    'app\Console\Commands\ExportFile',
    'app\promotion\command\ExportMemberRegistered',
    'app\promotion\command\SessionPruneExpired',
    'app\Console\Commands\AutoComment',
    'app\Console\Commands\AfterSaleOvertimeTask',
    'app\Console\Commands\ThirdOrderToAutoTask',
    'app\Console\Commands\GoodsStockToWarning',
    'app\Console\Commands\GoodsAutoUnpublish',
    'app\Console\Commands\AffiliateCommissionSettlement',
    'app\Console\Commands\GoodsMinPriceUpdate',
    'app\Console\Commands\OrderAutoPayTimeOutCancel',
];
