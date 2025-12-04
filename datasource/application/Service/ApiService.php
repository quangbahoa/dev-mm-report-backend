<?php

namespace app\Service;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;

class ApiService
{
    public $client;
    public $baseUrl;

    public function __construct()
    {
        $this->client  = new Client([
            'timeout' => 10.0,
        ]);
        $this->baseUrl = '';
    }

    public function get($action, $params = [], $headers = [], $return = 'json')
    {
        $url = $this->baseUrl . $action;
        if (!empty($params)) {
            $url .= '?' . http_build_query($params);
        }
        try {
            $response = $this->client->request('GET', $url, [
                'headers' => $headers,
            ]);
            if ($return == 'json') {
                return json_decode($response->getBody()->getContents(), true);
            } else {
                return $response->getBody()->getContents();
            }
        } catch (RequestException $e) {
            return $e->getMessage();
        }
    }

    public function post($action, $data = [], $headers = [], $contentType = 'form_params')
    {
        $url = $this->baseUrl . '/' . $action;
        try {
            $options = [
                'headers' => $headers,
            ];
            if ($contentType === 'json') {
                $options['json'] = $data;
            } else {
                $options['form_params'] = $data;
            }
            $response = $this->client->request('POST', $url, $options);
            dd($response->getBody()->getContents());
            return json_decode($response->getBody()->getContents(), true);
        } catch (RequestException $e) {
            return $e->getMessage();
        }
    }

    public function getJson($action, $params = [], $headers = [], $return = 'json')
    {
        $url = $this->baseUrl . $action;
        if (!empty($params)) {
            $url .= '?' . http_build_query($params);
        }
        try {
            $response = $this->client->request('GET', $url, [
                'headers' => $headers,
            ]);
            if ($return == 'json') {
                return json_decode($response->getBody()->getContents(), true);
            } else {
                return $response->getBody()->getContents();
            }
        } catch (RequestException $e) {
            return $e->getMessage();
        }
    }

    public function postJson($action, $data = [], $headers = [])
    {
        if ($action != ''){
            $url = $this->baseUrl . '/' . $action;
        }else{
            $url = $this->baseUrl;
        }

        try {
            $options = [
                'headers' => $headers,
            ];
            $options['json'] = $data;
            $response = $this->client->request('POST', $url, $options);
            return json_decode($response->getBody()->getContents(), true);
        } catch (RequestException $e) {
            throw new \Exception("The api request failed.");
        }
    }
}
