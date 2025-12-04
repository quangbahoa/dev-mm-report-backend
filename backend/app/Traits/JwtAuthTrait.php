<?php

namespace App\Traits;

use Tymon\JWTAuth\Facades\JWTAuth;

trait JwtAuthTrait
{
    /**
     * 生成 JWT 并附带用户信息返回
     */
    public function withJwtAuth()
    {
        // 基于当前用户生成 token
        $token = JWTAuth::fromUser($this);

        // 格式化 token 信息
        $auth = [
            'access_token' => $token,
            'token_type'   => 'bearer',
            'expires_in'   => \Tymon\JWTAuth\Facades\JWTFactory::getTTL() * 60,
        ];

        // 转换成数组并附带 token 信息
        $user = $this->toArray();
        $user['auth'] = $auth;

        unset($user['created_at']);
        unset($user['updated_at']);
        unset($user['id']);

        return $user;
    }
}
