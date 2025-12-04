<?php
declare(strict_types=1);

namespace app\Service;

use app\internal\model\Logistics;
use GuzzleHttp\Client;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\exception\DbException;
use think\Log;

final class LogisticsTracking
{
    const FIVE_ONE_TRACKING_API_KEY    = '13gd740m-gsnn-lsnx-4w9d-lweh2f552ym8';
    const YF_URL                       = 'https://api.fanoq.com/api/trackingInfo/search';
    const FIVE_ONE_TRACKING_GET_URL    = 'https://api.51Tracking.com/v4/trackings/get';
    const FIVE_ONE_TRACKING_CREATE_URL = 'https://api.51Tracking.com/v4/trackings/create';
    private Client $httpClient;
    private string $fiveOneApiKey;

    private function __construct(Client $httpClient, string $fiveOneApiKey)
    {
        $this->httpClient    = $httpClient;
        $this->fiveOneApiKey = $fiveOneApiKey;
    }

    /**
     * 获取实例
     *
     * @return self
     */
    public static function instance(): self
    {
        static $instance = null;
        if ($instance === null) {
            $instance = new self(
                new Client(['timeout' => 10, 'verify' => false]),
                self::FIVE_ONE_TRACKING_API_KEY
            );
        }
        return $instance;
    }

    /**
     * 获取物流信息
     *
     * @throws DbException
     * @throws ModelNotFoundException
     * @throws DataNotFoundException
     */
    public static function tracking(string $number, string $company, string $phone): array
    {
        return self::instance()->getTracking($number, $company, $phone);
    }

    /**
     * 获取快递信息
     *
     * @param string $number
     * @param string $company
     * @param string $phone
     * @return array<string, mixed>
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function getTracking(string $number, string $company, string $phone): array
    {
        if (stripos($number, 'YF') === 0) {
            return $this->getYFTracking($number);
        }

        return $this->get51Tracking($number, $company, $phone);

    }

    /**
     * 获取 YF 物流信息
     *
     * @param string $code
     * @return array
     */
    public function getYFTracking(string $code): array
    {
        try {
            $resp = $this->httpClient->get(self::YF_URL, ['query' => ['code' => $code]]);
            $body = json_decode($resp->getBody()->getContents(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Exception $e) {
            Log::notice($e);
            return [];
        }

        if ($body['code'] !== 200 || !isset($body['data']['info']['trackingInfo']) || !is_array($body['data']['info']['trackingInfo'])) {
            return [];
        }

        return array_map(
            fn($item) => [
                'dateTime' => $item['planTime'] ?? '',
                'message'  => isset($item['message']) ? self::translateTrackingMSG((string)$item['message']) : ''
            ],
            $body['data']['info']['trackingInfo']
        );
    }

    /**
     * 获取 51 物流信息
     *
     * @param string $number
     * @param string $company
     * @param string $phone
     * @return array
     */
    public function get51Tracking(string $number, string $company, string $phone): array
    {
        $headers = [
            'Tracking-Api-Key' => $this->fiveOneApiKey,
        ];

        try {
            $resp = $this->httpClient->get(self::FIVE_ONE_TRACKING_GET_URL, [
                'headers' => $headers,
                'query'   => ['tracking_numbers' => $number]
            ]);
            $body = json_decode($resp->getBody()->getContents(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Exception $e) {
            Log::notice($e);
            return [];
        }

        if (isset($body['data']['rejected'][0]['rejectedCode']) && (int)$body['data']['rejected'][0]['rejectedCode'] === 4102) {
            try {
                $logistics = $this->getLogisticsByCompany($company);
            } catch (DbException $e) {
                Log::notice($e);
                return [];
            }

            if (is_null($logistics) || empty($logistics->kdniao_code)) {
                return [];
            }

            try {
                $created     = $this->httpClient->post(
                    self::FIVE_ONE_TRACKING_CREATE_URL,
                    [
                        'headers'     => $headers,
                        'json'        => [
                            'tracking_number'      => $number,
                            'courier_code'         => $logistics->kdniao_code,
                            'tracking_postal_code' => substr($phone, -4)
                        ],
                        'http_errors' => false
                    ]
                );
                $createdBody = json_decode($created->getBody()->getContents(), true, 512, JSON_THROW_ON_ERROR);
            } catch (\Exception $e) {
                Log::notice($e);
                return [];
            }
            if (isset($createdBody['meta']['code']) && in_array((int)$createdBody['meta']['code'], [200, 4101])) {

                try {
                    $resp = $this->httpClient->get(self::FIVE_ONE_TRACKING_GET_URL, [
                        'headers' => $headers,
                        'query'   => ['tracking_numbers' => $number]
                    ]);
                    $body = json_decode($resp->getBody()->getContents(), true, 512, JSON_THROW_ON_ERROR);
                } catch (\Exception $e) {
                    Log::notice($e);
                    return [];
                }
            }
        }

        if (isset($body['data']['success'][0]['origin_info']['trackinfo']) && is_array($body['data']['success'][0]['origin_info']['trackinfo'])) {
            return array_map(
                function ($item) {
                    $data['dateTime'] = isset($item['checkpoint_date']) ? date('Y-m-d H:i:s', strtotime($item['checkpoint_date'])) : '';
                    $message          = ($item['tracking_detail'] ?? '') . ($item['location'] ?? '');
                    $data['message']  = $message ? self::translateTrackingMSG($message) : '';
                    return $data;
                },
                $body['data']['success'][0]['origin_info']['trackinfo']
            );
        }

        return [];
    }

    /**
     * @throws DbException
     * @throws ModelNotFoundException
     * @throws DataNotFoundException
     */
    private function getLogisticsByCompany(string $company): ?Logistics
    {
        return Logistics::fetchByLogName($company);
    }

    /**
     * 翻译物流信息
     *
     * @param string $message
     * @return string
     */
    private static function translateTrackingMSG(string $message): string
    {
        return translateExpress($message);
    }

    /**
     * 获取物流待处理信息(发货后未填单号)
     *
     * @return array
     */
    public static function getLogisticsPendingInfo($time = 0)
    {
        return [
            [
                'dateTime' => $time ? date('Y-m-d H:i:s', $time) : '',
                'message' => lang('发件人正在准备货物'),
            ]
        ];
    }
}