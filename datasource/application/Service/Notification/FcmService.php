<?php

namespace app\Service\Notification;

use app\Service\ApiService;
use Google\Client;
use Exception;
use think\Log;

class FcmService
{
    private $serviceAccountPath;
    private $projectId;

    public function __construct($serviceAccountPath, $projectId)
    {
        $this->serviceAccountPath = $serviceAccountPath;
        $this->projectId = $projectId;
    }

    /**
     * 发送FCM通知
     *
     * @param string $token 设备注册令牌
     * @param string $title 通知标题
     * @param string $body 通知内容
     * @param array $data 附加数据
     * @return array FCM响应
     * @throws Exception
     */
    public function send($token, $title, $body, $data = [])
    {
        // 初始化Google Client
        $client = new Client();
        $client->setAuthConfig($this->serviceAccountPath);
        $client->addScope('https://www.googleapis.com/auth/firebase.messaging');

        // 获取访问令牌
        $accessToken = $client->fetchAccessTokenWithAssertion()['access_token'];

        // FCM API URL
        $action = "projects/{$this->projectId}/messages:send";

        // 构建消息体
        $message = [
            'message' => [
                'token' => $token,
                'notification' => [
                    'title' => $title,
                    'body' => $body,
                ],
//                'data' => [
//                    'page' => '/pagesC/goods/goodsDetails',
//                    'id' => '6545',
//                    'shop_id' => '261',
//                    'goods_id' => '5174'
//                ],
            ],
        ];
        if (count($data) > 0){
            $message['message']['data'] = $data;
        }

        try {
            $apiService = new ApiService();
            $apiService->baseUrl = 'https://fcm.googleapis.com/v1';
            $res = $apiService->postJson($action, $message, [
                'Authorization' => 'Bearer ' . $accessToken,
            ]);

            if (isset($res['error'])) {
                Log::error('FCM Error: ' . $res['error']['message']);
            }

            return $res;
        }catch (Exception $e){
            Log::error('Api Request Error: ' . $e->getMessage());
            return false;
        }
    }
}