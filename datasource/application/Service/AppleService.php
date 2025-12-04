<?php

namespace app\Service;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;

class AppleService
{
    private $clientId = 'com.muamau.app';

    public function verifyIdToken($idToken): array
    {
        $jwksUrl = 'https://appleid.apple.com/auth/keys';
        $jwks    = json_decode(file_get_contents($jwksUrl), true);
        $jwt     = JWT::decode($idToken, JWK::parseKeySet($jwks));

        if ($jwt->iss !== 'https://appleid.apple.com' || $jwt->aud !== 'com.muamau.app') {
            api_throw('Invalid token');
        }
        return [
            'id'      => $jwt->sub,
            'name'    => '',
            'email'   => $jwt->email ?? null,
            'picture' => '',
        ];
    }
}
