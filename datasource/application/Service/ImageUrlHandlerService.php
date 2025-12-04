<?php

namespace app\Service;

class ImageUrlHandlerService
{
    // 图片域名配置
    private const ORIGINAL_DOMAIN = 'https://s3.ap-southeast-1.amazonaws.com/global-shop';
    private const CDN_DOMAIN      = 'https://d3w3a8cvujlp1j.cloudfront.net';

    // 客户端类型对应的图片尺寸参数
    private const IMAGE_SIZES = [
        'mobile-web'  => [
            'getHomeGoodsList' => ['format' => 'webp'],
            'goodsInfo' => ['width' => 750],
        ],
        'android-app' => [
            'getHomeGoodsList' => ['format' => 'webp'],
            'goodsInfo' => ['width' => 750],
        ],
        //暂时添加
        'andrioid-app' => [
            'getHomeGoodsList' => ['format' => 'webp'],
            'goodsInfo' => ['width' => 750],
        ],
        'ios-app'     => [
            'getHomeGoodsList' => ['format' => 'webp'],
            'goodsInfo' => ['width' => 750],
        ],
        'pc-web'      => [
            'getHomeGoodsList' => ['format' => 'webp'],
        ],
        'default'     => ['format' => 'webp'],
    ];

    /**
     * 获取调整后的图片URL
     * @param string $originalUrl 原始图片URL
     * @param string $format 客户端类型
     * @return string 处理后的URL
     */
    public static function getAdjustedImageUrl(string $originalUrl, string $format = 'default')
    {
        // 如果本来就是空URL，直接返回
        if (empty($originalUrl)) {
            return $originalUrl;
        }

        $device = input('client_device');
        if (!isset(self::IMAGE_SIZES[$device])) {
            return $originalUrl;
        }
        $imageSizes = self::IMAGE_SIZES[$device];

        // 替换域名
        $newUrl = str_replace(self::ORIGINAL_DOMAIN, self::CDN_DOMAIN, $originalUrl);

        // 添加尺寸参数
        $params = [];
        if ($format == 'default') {
            $params = self::IMAGE_SIZES[$format];
        } else if (isset($imageSizes[$format])) {
            $params = $imageSizes[$format];
        }
        $query  = http_build_query($params);
        $newUrl .= (strpos($newUrl, '?') === false ? '?' : '&') . $query;

        return $newUrl;
    }

    /**
     * 处理接口返回数据中的图片URL
     * @param array $data 接口返回数据
     * @param string $format 客户端类型
     * @param array $imageField 需要处理的图片字段名
     * @return array 处理后的数据
     */
    public static function batchProcessImageUrls(array $data, string $format = 'default', string $imageField = '')
    {
        if (empty($data)) {
            return $data;
        }
        if ($imageField == '') {
            foreach ($data as &$item) {
                $item = self::getAdjustedImageUrl($item, $format);
            }
        } else {
            foreach ($data as &$item) {
                if (isset($item[$imageField])) {
                    $item[$imageField] = self::getAdjustedImageUrl($item[$imageField], $format);
                }
            }
        }
        unset($item);
        return $data;
    }
}
