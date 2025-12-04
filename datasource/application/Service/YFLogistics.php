<?php

namespace app\Service;

use think\Db;

class YFLogistics
{
    const BASE_URL = 'https://api.logistics.com';
    protected $authorization = '';

    public function login()
    {
        $apiService          = new ApiService();
        $apiService->baseUrl = self::BASE_URL;
        $action              = 'api/user/login';
        $data                = [
            'username' => '',
            'pwd'      => '',
        ];
        $res                 = $apiService->postJson($action, $data);
        $this->_handleResult($res);
        $this->authorization = $res['token'];
    }

    public function storeOrder($orderCode, $orderType = 1)
    {
        $apiService          = new ApiService();
        $apiService->baseUrl = self::BASE_URL;
        $action              = 'api/tracking/add';
        $data                = [
            'orderCode'   => $orderCode,
            'orderType'   => $orderType,
        ];
        $res                 = $apiService->postJson($action, $data, [
            'token' => $this->authorization,
        ]);
        $this->_handleResult($res);
        $this->authorization = $res['token'];
    }

    private function _handleResult($res)
    {
        if (!isset($res['code']) && $res['code'] != 200) {
            if ($res['msg'] == 'token无效'){
                $this->login();
            }
            return api_throw($res['msg']);
        }
    }
}
