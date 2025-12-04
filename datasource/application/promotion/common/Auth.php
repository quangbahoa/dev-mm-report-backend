<?php
declare(strict_types=1);

namespace app\promotion\common;

use app\api\model\Member;
use app\promotion\model\MemberToken;

final class Auth
{
    private function __construct()
    {
    }

    /**
     * @return Auth
     */
    public static function instance(): Auth
    {
        static $instance = null;
        if ($instance === null) {
            $instance = new self();
        }
        return $instance;
    }

    public function getMemberToken(int $memberID): string
    {
        $member = Member::get($memberID);
        if (!$member) {
            throw new \RuntimeException('账号不存在');
        }

        $token = MemberToken::get(['user_id' => $memberID]);
        if ($token === null) {
            $token          = new MemberToken();
            $token->user_id = $memberID;
            $token->token   = settoken();
            $token->save();
        } elseif ((string)$token->token === '') {
            $token->token = settoken();
            $token->save();
        }
        return $token->token;
    }
}