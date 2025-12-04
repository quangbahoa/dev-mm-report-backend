<?php
declare(strict_types=1);

namespace app\promotion\command;

use app\promotion\model\Session;
use think\console\Command;
use think\console\Input;
use think\console\Output;
class SessionPruneExpired extends Command
{
    const NO_PAYLOAD_EXPIRED_TIME = 86400;
    const EXPIRED_TIME = 86400 * 7;
    protected function configure()
    {
        $this->setName('promotion:session-prune-expired')
            ->setDescription('清理 promotion session 过期数据');
    }

    protected function execute(Input $input, Output $output)
    {
        Session::where('payload', null)
            ->where('updated_at', '<' , date('Y-m-d H:i:s', time() - self::NO_PAYLOAD_EXPIRED_TIME))
            ->delete();

        Session::where('updated_at', '<' , date('Y-m-d H:i:s', time() - self::EXPIRED_TIME))
            ->delete();

        $output->writeln('清理完成');
    }
}