<?php
declare(strict_types=1);

namespace app\promotion\common\Record;

use app\api\model\Member;

final class MemberRegistered
{
    private function __construct()
    {
    }

    public static function instance(): self
    {
        static $instance = null;
        if ($instance === null) {
            $instance = new self();
        }
        return $instance;
    }

    public function query(): \think\db\Query
    {
        return (new \app\promotion\model\record\MemberRegistered())->getQuery();
    }

    public function add(Member $member, ?string $activityType = null, ?int $activityID = null, ?string $activityName = null, ?string $promotionKey = null, ?string $channelName = null): void
    {
        \app\promotion\model\record\MemberRegistered::create([
            'member_id'      => $member->id,
            'register_email' => $member->email,
            'registered_at'  => $member->regtime ?: date('Y-m-d H:i:s'),
            'activity_type'  => $activityType,
            'activity_id'    => $activityID,
            'activity_name'  => $activityName,
            'promotion_key'  => $promotionKey,
            'channel_name'   => (string)$channelName,
        ]);
    }
}