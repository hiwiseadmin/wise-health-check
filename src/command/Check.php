<?php
declare(strict_types=1);

namespace wise\health\command;

use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;
use think\console\Table;
use wise\health\manager\CheckManager;
use wise\health\result\CheckResult;
use wise\health\alert\HttpAlert;
use wise\health\alert\WebhookAlert;

/**
 * 环境健康检测命令
 *
 * 命令：php think wise:health:check
 *
 * 选项：
 *   --json    输出 JSON 格式
 *   --alert   触发告警（仅在发现问题时）
 *   --quiet   仅返回状态码（0=正常，1=异常）
 */
class Check extends Command
{
    protected function configure(): void
    {
        $this->setName('wise:health:check')
            ->setDescription('检测 PHP 运行环境健康状态')
            ->addOption('json', null, Option::VALUE_NONE, '以 JSON 格式输出结果')
            ->addOption('alert', null, Option::VALUE_NONE, '异常时触发告警推送')
            ->addOption('quiet', 'q', Option::VALUE_NONE, '静默模式，仅返回状态码');
    }

    protected function execute(Input $input, Output $output): int
    {
        $isJson  = $input->getOption('json');
        $isAlert = $input->getOption('alert');
        $isQuiet = $input->getOption('quiet');

        $config = config('wise-health-check', []);
        $manager = new CheckManager($this->app, $config);

        $results = $manager->runAll();
        $summary = $manager->getSummary();
        $hasIssues = !$summary['all_ok'];

        if (!$isQuiet) {
            if ($isJson) {
                $output->writeln(json_encode([
                    'summary' => $summary,
                    'results' => array_map(fn(CheckResult $r) => $r->toArray(), $results),
                    'context' => [
                        'env'      => $manager->getContext()->getEnv(),
                        'php'      => PHP_VERSION,
                        'hostname' => gethostname(),
                        'time'     => date('Y-m-d H:i:s'),
                    ],
                ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
            } else {
                $this->renderTable($output, $results, $summary);
            }
        }

        if ($isAlert && $hasIssues) {
            $this->triggerAlert($config, $results, $summary);
        }

        return $hasIssues ? 1 : 0;
    }

    /**
     * 渲染表格输出
     */
    private function renderTable(Output $output, array $results, array $summary): void
    {
        $output->writeln('');
        $output->writeln('<info>========================================</info>');
        $output->writeln('<info>  环境健康检测报告</info>');
        $output->writeln('<info>========================================</info>');
        $output->writeln("  PHP 版本: " . PHP_VERSION);
        $output->writeln("  环境:     " . $this->app->env->get('APP_ENV', 'local'));
        $output->writeln("  主机名:   " . gethostname());
        $output->writeln("  时间:     " . date('Y-m-d H:i:s'));
        $output->writeln('');

        $table = new Table();
        $table->setHeader(['检测项', '状态', '结果', '修复建议']);
        $table->setStyle('default');

        foreach ($results as $result) {
            $statusIcon = match ($result->status) {
                CheckResult::STATUS_OK      => '<info>✅ OK</info>',
                CheckResult::STATUS_WARNING => '<comment>⚠️  警告</comment>',
                CheckResult::STATUS_ERROR   => '<error>❌ 错误</error>',
                default                     => $result->status,
            };

            $message = mb_strlen($result->message) > 50
                ? mb_substr($result->message, 0, 47) . '...'
                : $result->message;

            $fix = mb_strlen($result->fixSuggestion) > 60
                ? mb_substr($result->fixSuggestion, 0, 57) . '...'
                : ($result->fixSuggestion ?: '-');

            $table->addRow([$result->name, $statusIcon, $message, $fix]);
        }

        $output->write($table->render());

        $output->writeln('');
        $output->writeln(sprintf(
            '<info>汇总：</info>共 %d 项检测，<info>✅ %d 通过</info>，<comment>⚠️  %d 警告</comment>，<error>❌ %d 错误</error>',
            $summary['total'],
            $summary['ok'],
            $summary['warning'],
            $summary['error']
        ));

        $withSuggestion = array_filter(
            $results,
            fn(CheckResult $r) => $r->hasIssue() && $r->fixSuggestion !== ''
        );
        if ($withSuggestion !== []) {
            $output->writeln('');
            $output->writeln('<comment>修复建议：</comment>');
            foreach ($withSuggestion as $result) {
                $output->writeln("  · {$result->name}");
                foreach (preg_split('/\R/u', trim($result->fixSuggestion)) ?: [] as $line) {
                    $output->writeln('    ' . $line);
                }
                $output->writeln('');
            }
        }

        if ($summary['all_ok']) {
            $output->writeln('<info>🎉 所有检测项均通过！环境健康。</info>');
        }

        $output->writeln('');
    }

    /**
     * 触发告警推送
     */
    private function triggerAlert(array $config, array $results, array $summary): void
    {
        $alertConfig = $config['alert'] ?? [];
        if (empty($alertConfig['enabled'])) {
            return;
        }

        $failedItems = array_map(
            fn(CheckResult $r) => $r->toArray(),
            array_filter($results, fn(CheckResult $r) => $r->hasIssue())
        );

        $title = sprintf(
            '[环境健康告警] %s — %d 项异常',
            $this->app->env->get('APP_ENV', 'local'),
            $summary['error'] + $summary['warning']
        );

        $content = "环境健康检测发现 " . ($summary['error'] + $summary['warning']) . " 项异常：\n";
        foreach ($failedItems as $item) {
            $content .= "\n- [{$item['status']}] {$item['name']}: {$item['message']}";
        }

        $channels = $alertConfig['channels'] ?? [];
        $failedChannels = [];

        if (!empty($channels['http']['url'])) {
            $httpAlert = new HttpAlert($channels['http']);
            if (!$httpAlert->send($title, $content, $failedItems)) {
                $failedChannels[] = $httpAlert->getName();
            }
        }

        if (!empty($channels['webhook']['url'])) {
            $webhookAlert = new WebhookAlert($channels['webhook']);
            if (!$webhookAlert->send($title, $content, $failedItems)) {
                $failedChannels[] = $webhookAlert->getName();
            }
        }

        if ($failedChannels !== []) {
            error_log('WiseHealthCheck 告警发送失败渠道: ' . implode('、', $failedChannels));
        }
    }
}
