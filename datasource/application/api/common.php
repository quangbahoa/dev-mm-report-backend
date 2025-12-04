<?php
/**
 * 计算运费
 *
 * @param int $shopID 商家ID
 * @param int $countryID 国家ID
 * @param int $provinceID 省份ID
 * @param int $categoryID 分类ID
 * @param float $unitWeight 单位重量
 * @param int $quantity 数量
 * @return float
 * @throws \think\db\exception\DataNotFoundException
 * @throws \think\db\exception\ModelNotFoundException
 * @throws \think\exception\DbException
 */
function computeShippingFee(int $shopID, int $countryID, int $provinceID, int $categoryID, float $unitWeight, int $quantity = 1): float
{
    // $totalWeight = (float)bcmul($unitWeight, $quantity, 2);
    // 总重量 为 0， 返回 0。
    // if ($totalWeight <= 0) {
    //     return 0;
    // }
    // 总重量 为 0， 返回 首重价格。

    /** @var array<string, app\api\model\Delivery|null> $deliveryIndices */
    static $deliveryIndices = [];

    $deliveryProvider = function (int $shopID, int $countryID, int $provinceID, int $categoryID) use (&$deliveryProvider, &$deliveryIndices): ?app\api\model\Delivery {
        $indexKey = implode(';', [$shopID, $countryID, $provinceID, $categoryID]);

        // 如果缓存中已存在结果，直接返回
        if (array_key_exists($indexKey, $deliveryIndices)) {
            return $deliveryIndices[$indexKey];
        }

        // 获取分类信息
        $category = app\api\model\Category::fetchByID($categoryID);
        if (!$category) {
            return null;
        }

        // 获取当前分类的省份运费配置
        $delivery = app\api\model\Delivery::getByShopCountryProvinceCategory($shopID, $countryID, $provinceID, $category->id);

        if ($delivery) {
            $deliveryIndices[$indexKey] = $delivery;
            return $delivery;
        }

        // 获取上级分类的省份运费配置。
        $delivery = app\api\model\Delivery::getByShopCountryProvinceCategory($shopID, $countryID, $provinceID, $category->pid);
        if ($delivery) {
            $deliveryIndices[$indexKey] = $delivery;
            return $delivery;
        }

        // 获取当前分类的国家运费配置
        $delivery = app\api\model\Delivery::getByShopCountryProvinceCategory(
            $shopID, $countryID, null, $category->id
        );
        if ($delivery) {
            $deliveryIndices[$indexKey] = $delivery;
            return $delivery;
        }

        // 获取上级分类的省份运费配置。
        $delivery = app\api\model\Delivery::getByShopCountryProvinceCategory(
            $shopID, $countryID, null, $category->pid
        );
        if ($delivery) {
            $deliveryIndices[$indexKey] = $delivery;
            return $delivery;
        }

        // 获取上级分类的运费配置。
        $delivery                   = $deliveryProvider($shopID, $countryID, $provinceID, $category->pid);
        $deliveryIndices[$indexKey] = $delivery;
        return $delivery;
    };

    // 调用递归函数获取运费配置
    $delivery = $deliveryProvider($shopID, $countryID, $provinceID, $categoryID);

    // 单价 * 数量
    return $delivery ? (float)bcmul((string)$delivery->calculateCost($unitWeight), (string)$quantity) : 0;
}

/**
 * 计算采购运费
 *
 * @param int $countryID
 * @param int $provinceID
 * @param int $categoryID
 * @param float $unitWeight
 * @param int $quantity
 * @return void
 * @throws \think\db\exception\DataNotFoundException
 * @throws \think\db\exception\ModelNotFoundException
 * @throws \think\exception\DbException
 */
function computePurchaseShippingFee(int $countryID, int $provinceID, int $categoryID, float $unitWeight, int $quantity = 1): float
{
    return computeShippingFee(0, $countryID, $provinceID, $categoryID, $unitWeight, $quantity);
}

// 旧


function time_ago($posttime)
{
    //当前时间的时间戳
    $nowtimes = strtotime(date('Y-m-d H:i:s'), time());
    //之前时间参数的时间戳
    $posttimes = strtotime($posttime);
    //相差时间戳
    $counttime = $nowtimes - $posttimes;
    //进行时间转换
    if ($counttime <= 10) {
        return lang('刚刚');
    } else if ($counttime > 10 && $counttime <= 30) {
        return lang('刚才');
    } else if ($counttime > 30 && $counttime <= 60) {
        return lang('刚一会');
    } else if ($counttime > 60 && $counttime <= 120) {
        return lang('1分钟前');
    } else if ($counttime > 120 && $counttime <= 180) {
        return lang('2分钟前');
    } else if ($counttime > 180 && $counttime < 3600) {
        return intval(($counttime / 60)) . lang('分钟前');
    } else if ($counttime >= 3600 && $counttime < 3600 * 24) {
        return intval(($counttime / 3600)) . lang('小时前');
    } else if ($counttime >= 3600 * 24 && $counttime < 3600 * 24 * 2) {
        return lang('昨天');
    } else if ($counttime >= 3600 * 24 * 2 && $counttime < 3600 * 24 * 3) {
        return lang('前天');
    } else if ($counttime >= 3600 * 24 * 3 && $counttime <= 3600 * 24 * 20) {
        return intval(($counttime / (3600 * 24))) . lang('天前');
    } else {
        return $posttime;
    }
}


/*
Utf-8、gb2312都支持的汉字截取函数
cut_str(字符串, 截取长度, 开始长度, 编码);
编码默认为 utf-8
开始长度默认为 0
*/
function cut_str($str, $len, $suffix = "...")
{
    if (function_exists('mb_substr')) {
        if (strlen($str) > $len) {
            $str = mb_substr($str, 0, $len, 'utf-8') . $suffix;
        }
        return $str;
    } else {
        if (strlen($str) > $len) {
            $str = substr($str, 0, $len, 'utf-8') . $suffix;
        }
        return $str;
    }
}


// /**
//  * @func 获取当前域名地址和https
//  */
// function domain($domianname)
// {
// //    $type = ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] == 'on') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] == 'https')) ? 'https://' : 'http://';
// //    if(empty($type)){
// //        $type = "https://";
// //    }
// //    $domain = $type.$_SERVER['SERVER_NAME'].'/';
//     return $domianname;
// }


/**
 * 获取唯一房间号
 */
function getRefereeId()
{
    $code      = rand(10000, 99999999);
    $userinfor = db('live')->where(['room' => $code])->find();
    if (!empty($userinfor)) {
        return getRefereeId(); //存在  就再运行
    } else {
        return $code;
    }
}
