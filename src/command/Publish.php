<?php
declare(strict_types=1);
namespace wise\health\command;
use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;
use wise\health\trait\CommandTrait;

class Publish extends Command
{
    use CommandTrait;

    protected function configure(): void
    {
        $this->setName('wise:health:publish')
            ->setDescription('发布系统健康检测配置文件')
            ->addOption('force', 'f', Option::VALUE_NONE, '强制覆盖已存在的配置文件');
    }

    protected function getPackageConfigName(): string
    {
        return 'wise-health-check';
    }

    protected function execute(Input $input, Output $output): int
    {
        $force = $input->getOption('force');
        $this->printBanner($output, 'wise-health-check');

        // 发布配置和迁移文件
        $this->publishConfig($output, $force);
        $migrationsPublished = $this->publishMigrations($output);

        // 提示执行健康检测
        $output->writeln('<info>使用以下命令执行健康检测：</info>');
        $output->writeln('<comment>  php think wise:health:check</comment>');

        $this->printSuccessFooter($output, '系统健康检测', $migrationsPublished);
        return 0;
    }
}
