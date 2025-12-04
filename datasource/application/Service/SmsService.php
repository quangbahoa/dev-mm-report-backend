<?php

namespace app\Service;

class SmsService
{
//    protected $otpTemplateCode = 'OTPTEST';

    public function getAccessToken()
    {
        $apiService          = new ApiService();
        $apiService->baseUrl = 'https://omni.incom.vn';
        $action              = 'api/Authenticate/GetAccessToken';
        $data                = [
            'username' => $this->username,
            'password' => $this->password,
        ];
        $res                 = $apiService->postJson($action, $data);
        return $res;
    }

    public function refreshAccessToken()
    {
        $apiService          = new ApiService();
        $apiService->baseUrl = 'https://omni.incom.vn';
        $action              = 'api/Authenticate/RefreshAccessToken';
        $data                = [
            'username' => $this->username,
            'password' => $this->password,
        ];
        $res                 = $apiService->postJson($action, $data);
        return $res;
    }

    public function getTemplate()
    {
        $apiService          = new ApiService();
        $apiService->baseUrl = 'https://omni.incom.vn';
        $action              = 'api/TemplateOmni/GetTemplate';
        $data                = [
            'username'  => $this->username,
            'password'  => $this->password,
            'itemcount' => 10,
            'page'      => 1,
        ];
        $res                 = $apiService->postJson($action, $data);
        return $res;
    }

    public function sendOtp($phone, $code)
    {
        $apiService          = new ApiService();
        $apiService->baseUrl = 'https://omni.incom.vn';
        $action              = 'api/OmniMessage/SendMessage';
        $data                = [
            'username'     => $this->username,
            'password'     => $this->password,
            'phonenumber'  => $phone,
            'routerule'    => [
                3,
            ],
            'templatecode' => $this->otpTemplateCode,
            'list_param'   => [
                'otp' => $code,
            ],
        ];
        $res                 = $apiService->postJson($action, $data);
        if ($res['status'] != '1') {
            return api_throw($res['code']);
        }
        return $res;
    }

    public static function userWithdrawFail($phone, $date)
    {
        $apiService          = new ApiService();
        $smsService          = new SmsService();
        $apiService->baseUrl = 'https://omni.incom.vn';
        $action              = 'api/OmniMessage/SendMessage';
        $data                = [
            'username'     => $smsService->username,
            'password'     => $smsService->password,
            'phonenumber'  => $phone,
            'routerule'    => [
                3,
            ],
            'templatecode' => $smsService->userWithdrawFailTemplateCode,
            'list_param'   => [
                'day' => $date,
            ],
        ];
        $res                 = $apiService->postJson($action, $data);
        if ($res['status'] != '1') {
            return api_throw($res['code']);
        }
        return $res;
    }

    public static function sellerWithdrawFail($phone, $date)
    {
        $apiService          = new ApiService();
        $smsService          = new SmsService();
        $apiService->baseUrl = 'https://omni.incom.vn';
        $action              = 'api/OmniMessage/SendMessage';
        $data                = [
            'username'     => $smsService->username,
            'password'     => $smsService->password,
            'phonenumber'  => $phone,
            'routerule'    => [
                3,
            ],
            'templatecode' => $smsService->sellerWithdrawFailTemplateCode,
            'list_param'   => [
                'day' => $date,
            ],
        ];
        $res                 = $apiService->postJson($action, $data);
        if ($res['status'] != '1') {
            return api_throw($res['code']);
        }
        return $res;
    }

    public static function bbcbWithdrawFail($phone)
    {

    }
}
