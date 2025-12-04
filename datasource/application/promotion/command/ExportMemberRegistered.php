<?php
declare(strict_types=1);

namespace app\promotion\command;

use app\promotion\model\record\ExportFile;
use app\promotion\model\record\MemberRegistered;
use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;

class ExportMemberRegistered extends Command
{
    const EXPORT_FILE_PATH = ROOT_PATH . 'runtime/promotion/exports/';
    const PERIOD_16_8      = '1';
    const PERIOD_8_16      = '2';

    protected function configure()
    {
        $this->setName('promotion:export-member-registered')
            ->setDescription('导出会员注册数据')
            ->addOption('date', '', Option::VALUE_OPTIONAL, '日期')
            ->addOption('period', '', Option::VALUE_REQUIRED, "时间段\n 1: 16点到8点\n 2: 8点到16点")
            ->addOption('re_export', '', Option::VALUE_OPTIONAL, '重新导出');
    }

    protected function execute(Input $input, Output $output)
    {
        if ($input->hasOption('date')) {
            try {
                $date = (new \DateTimeImmutable($input->getOption('date')));
            } catch (\Exception $e) {
                $output->writeln('日期格式错误');
                exit(1);
            }
        }

        $date     = $date ?? new \DateTimeImmutable();
        $period   = $input->getOption('period');
        $reExport = $input->getOption('re_export') === 'true';

        try {
            [$registeredAtStart, $registeredAtEnd] = $this->getRegisteredAtBetween($date, $period);
        } catch (\Exception $e) {
            $output->writeln($e->getMessage());
            exit(1);
        }

        $periodOfTime = $this->periodOfTimeFormat($registeredAtStart, $registeredAtEnd);

        if ($reExport !== true) {
            $exists = ExportFile::where('record_type', ExportFile::RECORD_TYPE_MEMBER_REGISTERED)
                    ->where('period_of_time', $periodOfTime)
                    ->count() > 0;
            if ($exists) {
                $output->writeln('数据已存在，请勿重复导出');
                exit(1);
            }
            unset($exists);
        }

        $exportFile = ExportFile::create([
            'record_type'    => ExportFile::RECORD_TYPE_MEMBER_REGISTERED,
            'file'           => $this->getExportFile($registeredAtEnd),
            'period_of_time' => $periodOfTime,
            'started_at'     => date('Y-m-d H:i:s'),
        ]);

        try {
            $fp = $this->createFile($exportFile->file);
        } catch (\Exception $e) {
            $output->writeln($e->getMessage());
            exit(1);
        }

        try {
            MemberRegistered::where('registered_at', '>=', $registeredAtStart->format('Y-m-d H:i:s'))
                ->where('registered_at', '<', $registeredAtEnd->format('Y-m-d H:i:s'))
                ->chunk(1000, function ($data) use ($fp) {
                    $this->exportTo($fp, $data);
                });
        } catch (\Exception $e) {
            $output->writeln($e->getMessage());
            exit(1);
        } finally {
            fclose($fp);
        }

        $exportFile->ended_at = date('Y-m-d H:i:s');
        $exportFile->save();

        $output->writeln('会员注册数据 导出完成');
    }

    private function getRegisteredAtBetween(\DateTimeImmutable $date, string $period): array
    {
        switch ($period) {
            case self::PERIOD_16_8:
                $startAt = $date->setDate((int)$date->format('Y'), (int)$date->format('m'), (int)$date->format('d') - 1)->setTime(16, 0, 0);
                $endAt   = $date->setTime(8, 0, 0);
                break;
            case self::PERIOD_8_16:
                $startAt = $date->setTime(8, 0, 0);
                $endAt   = $date->setTime(16, 0, 0);
                break;
            default:
                throw new \InvalidArgumentException('时间段参数错误');
        }

        if ($endAt > new \DateTimeImmutable()) {
            throw new \InvalidArgumentException('时间段参数错误, 结束时间不能大于当前时间');
        }

        return [$startAt, $endAt];
    }

    private function periodOfTimeFormat(\DateTimeImmutable $start, \DateTimeImmutable $end): string
    {
        return sprintf('%s~%s', $start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s'));
    }


    private function getExportFile(\DateTimeImmutable $day): string
    {
        $fileName = ExportFile::RECORD_TYPE_MEMBER_REGISTERED . '_' . $day->format('Ymd-H') . '_' . uniqid() . '.csv';
        return self::EXPORT_FILE_PATH . $fileName;
    }

    private function createFile(string $file)
    {
        $fp = fopen($file, 'wb');
        if ($fp === false) {
            throw new \RuntimeException('创建文件失败');
        }
        fputcsv($fp, ['Member ID', 'Register Email', 'Register AT', 'Activity Type', 'Activity ID', 'Activity Name', 'promotion key', 'Channel Name']);
        return $fp;
    }

    private function exportTo($fp, array $data)
    {
        array_map(function ($item) use ($fp) {
            fputcsv($fp, [
                $item['member_id'],
                $item['register_email'],
                $item['registered_at'],
                $item['activity_type'],
                $item['activity_id'],
                $item['activity_name'],
                $item['promotion_key'],
                $item['channel_name'],
            ]);
        }, $data);
    }
}