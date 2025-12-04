<?php

namespace app\Service;

class FacebookService
{
    private $redirectUri;
    private $apiVersion;

    public function __construct($redirectUri = '', $apiVersion = 'v18.0')
    {
        $this->redirectUri = $redirectUri;
        $this->apiVersion  = $apiVersion;
    }

    // 生成 Facebook 授权登录 URL
    public function getAuthUrl($scopes = ['email'])
    {
        $scope    = implode(',', $scopes);
        $loginUrl = "https://www.facebook.com/{$this->apiVersion}/dialog/oauth?client_id={$this->appId}&redirect_uri=" . urlencode($this->redirectUri) . "&scope={$scope}";
        return $loginUrl;
    }

    // 获取访问令牌
    public function getAccessToken($code)
    {
        $tokenUrl = "https://graph.facebook.com/{$this->apiVersion}/oauth/access_token?client_id={$this->appId}&redirect_uri=" . urlencode($this->redirectUri) . "&client_secret={$this->appSecret}&code={$code}";

        $response       = file_get_contents($tokenUrl);
        $responseParams = json_decode($response, true);

        return isset($responseParams['access_token']) ? $responseParams['access_token'] : null;
    }

    // 使用访问令牌获取用户信息
    public function getUserInfo($accessToken, $fields = ['id', 'name', 'email', 'picture']): array
    {
        $fieldsStr = implode(',', $fields);
        $graphUrl  = "https://graph.facebook.com/me?access_token={$accessToken}&fields={$fieldsStr}";

        $response = file_get_contents($graphUrl);
        $userInfo = json_decode($response, true);
        $picture = $userInfo['picture'] ?? null;
        if (is_array($picture) && isset($picture['data']['url'])){
            $picture = $picture['data']['url'];
        }
        return [
            'id'      => $userInfo['id'],
            'name'    => $userInfo['name'],
            'email'   => $userInfo['email'] ?? '',
            'picture' => $picture, // 确保头像是可选的
        ];
    }

    // 验证 access_token 的方法
    public function verifyAccessToken($accessToken): array
    {
        try {
            // 调用 debug_token API 来验证 access_token 是否有效
            $appAccessToken = $this->appId . '|' . $this->appSecret;
            $debugUrl = "https://graph.facebook.com/debug_token?input_token={$accessToken}&access_token={$appAccessToken}";

            $response = file_get_contents($debugUrl);
            $responseData = json_decode($response, true);

            if (isset($responseData['data']['is_valid']) && $responseData['data']['is_valid']) {
                return $responseData['data']; // 返回令牌信息
            } else {
                throw new \Exception("Invalid access token");
            }
        } catch (\Exception $e) {
            throw new \Exception("Failed to verify access token: " . $e->getMessage());
        }
    }
}
