<?php
declare(strict_types=1);

namespace app\promotion\controller\activities;

use app\promotion\model\Session;

abstract class Controller extends \think\Controller
{
    protected ?Session $session;

    public function _initialize()
    {
        parent::_initialize();

        if ($this->request->header('x-session-token') !== null) {
            $this->session = Session::getByActivityToken($this->activityType(), $this->request->header('x-session-token'));
        }
    }

    /**
     * 生成session
     * @param $activityID
     * @param $channel
     * @return Session
     * @throws \RuntimeException
     */
    protected function createSession($activityID, $promotionKey = null): Session
    {
        $session                = new Session();
        $session->activity_type = $this->activityType();
        $session->activity_id   = $activityID;
        $session->promotion_key = (string)$promotionKey;
        $session->save();

        return $session;
    }

    abstract protected function activityType(): string;
}