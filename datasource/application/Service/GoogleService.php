<?php

namespace app\Service;

use Google_Client;
use Google_Service_Oauth2;

class GoogleService
{
    public function __construct($redirectUri = '')
    {
        $this->client = new Google_Client();
        $this->client->setClientId($this->clientId);
        $this->client->setClientSecret($this->clientSecret);
        $this->client->setRedirectUri($redirectUri);
        $this->client->addScope('email');
        $this->client->addScope('profile');
    }

    public function getAuthUrl(): string
    {
        return $this->client->createAuthUrl();
    }

    public function fetchAccessToken($code): array
    {
        try {
            return $this->client->fetchAccessTokenWithAuthCode($code);
        } catch (\Exception $e) {
            throw new \Exception("Failed to fetch access token: " . $e->getMessage());
        }
    }

    public function getUserInfo($code): array
    {
        try {
            $accessToken = $this->fetchAccessToken($code);

            if (isset($accessToken['error'])) {
                throw new \Exception("Error fetching access token: " . $accessToken['error_description']);
            }

            $this->client->setAccessToken($accessToken);
            $oauth    = new Google_Service_Oauth2($this->client);
            $userInfo = $oauth->userinfo->get();

            return [
                'id'      => $userInfo->id,
                'name'    => $userInfo->name,
                'email'   => $userInfo->email,
                'picture' => $userInfo->picture,
            ];

        } catch (\Exception $e) {
            throw new \Exception("Failed to retrieve user info: " . $e->getMessage());
        }
    }

    public function verifyIdToken($idToken): array
    {
        try {
            $payload = $this->client->verifyIdToken($idToken);
            if (!$payload) {
                throw new \Exception("Invalid ID token.");
            }

            $userInfo = [
                'id'      => $payload['sub'],
                'name'    => $payload['name'] ?? null,
                'email'   => $payload['email'] ?? null,
                'picture' => $payload['picture'] ?? null,
            ];

            return $userInfo;

        } catch (\Exception $e) {
            throw new \Exception("Failed to verify ID token: " . $e->getMessage());
        }
    }
}
