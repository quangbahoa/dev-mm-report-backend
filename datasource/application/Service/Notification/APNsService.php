<?php

namespace app\Service\Notification;

use app\Service\ApiService;
use Firebase\JWT\JWT;
use Google\Client;
use Exception;

class APNsService
{
    private $keyPath;
    private $teamId;
    private $keyId;
    private $bundleId;

    public function __construct($keyPath, $teamId, $keyId, $bundleId)
    {
        $this->keyPath  = $keyPath;
        $this->teamId   = $teamId;
        $this->keyId    = $keyId;
        $this->bundleId = $bundleId;
    }

    /**
     * 发送APNs通知
     *
     * @param string $token 设备注册令牌
     * @param string $title 通知标题
     * @param string $body 通知内容
     * @param array $data 附加数据
     * @return bool 响应
     * @throws Exception
     */
    public function sendApnsPushWithJWT($token, $title, $body, $data = [])
    {
        $url = "https://api.sandbox.push.apple.com/3/device/{$token}"; // 开发环境
        // $url = "https://api.push.apple.com/3/device/{$token}"; // 生产环境
        $jwtToken = $this->generateJWT();

        $headers = [
            'apns-topic: ' . $this->bundleId,
            'apns-push-type: alert',
            'authorization: bearer ' . $jwtToken,
        ];


        //{
        //  "aps": {
        //    "alert": {
        //      "title": "通知标题",
        //      "subtitle": "通知副标题",
        //      "body": "通知内容"
        //    },
        //    "sound": "default",
        //    "badge": 1,
        //    "category": "message",
        //    "mutable-content": 1,
        //    "content-available": 1
        //  },
        //  "custom_data": {
        //    "user_id": 12345,
        //    "order_id": "A001"
        //  }
        //}

        $payload = [
            'aps' => [
                'alert' => [
                    'title'    => $title,
//                    'subtitle' => "通知副标题",
                    'body'     => $body,
                ],
                'sound' => 'default',
            ],
        ];
        if (count($data) > 0){
            $payload['aps']['data'] = $data;
        }

        $payload = json_encode($payload);

        //服务器上php关联curl版本用不了http2, 改为使用shell发送
        // 把 headers 拼接成 curl 格式
        $headerStr = '';
        foreach ($headers as $h) {
            $headerStr .= ' -H ' . escapeshellarg($h);
        }

        // 构建 curl 命令
        $cmd = 'curl --http2 -X POST' .
            $headerStr .
            ' -d ' . escapeshellarg($payload) .
            ' --url ' . escapeshellarg($url) .
            ' --silent --show-error --fail --compressed';
        // 执行 curl 命令
        $response = shell_exec($cmd);

//        $ch = curl_init($url);
//        curl_setopt_array($ch, [
//            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_2_0,
//            CURLOPT_POST => true,
//            CURLOPT_HTTPHEADER => $headers,
//            CURLOPT_POSTFIELDS => $payload,
//            CURLOPT_RETURNTRANSFER => true,
//            CURLOPT_SSL_VERIFYPEER => true
//        ]);
//
//        $response = curl_exec($ch);
        // dd($response);
//        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
//        curl_close($ch);
//        if ($httpCode != 200){
//            throw new \Exception('APNs push failed');
//        }
        return true;
    }

    public function generateJWT()
    {
        $header = [
            'alg' => 'ES256',
            'kid' => $this->keyId,
        ];

        $payload = [
            'iss' => $this->teamId,
            'iat' => time(),
        ];

        $privateKey = openssl_pkey_get_private(file_get_contents($this->keyPath));

        return JWT::encode($payload, $privateKey, 'ES256', null, $header);
    }
}