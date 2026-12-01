<?php
declare(strict_types=1);

namespace wise\health\result;

/**
 * 检测结果值对象
 *
 * 封装单个检测项的执行结果，包括状态、消息、附加上下文数据。
 */
class CheckResult
{
    /** 状态：正常 */
    public const STATUS_OK = 'ok';

    /** 状态：警告 */
    public const STATUS_WARNING = 'warning';

    /** 状态：错误 */
    public const STATUS_ERROR = 'error';

    /**
     * 状态标识
     * @var string 取值：STATUS_OK / STATUS_WARNING / STATUS_ERROR
     */
    public string $status;

    /**
     * 检测项名称
     * @var string
     */
    public string $name;

    /**
     * 检测结果消息
     * @var string
     */
    public string $message;

    /**
     * 修复建议
     * @var string
     */
    public string $fixSuggestion;

    /**
     * 附加上下文数据（如版本号、配置详情等）
     * @var array|null
     */
    public ?array $data;

    /**
     * @param string $status        状态
     * @param string $name          检测项名称
     * @param string $message       结果消息
     * @param string $fixSuggestion 修复建议
     * @param array|null $data      附加数据
     */
    public function __construct(
        string $status,
        string $name,
        string $message = '',
        string $fixSuggestion = '',
        ?array $data = null
    ) {
        $this->status        = $status;
        $this->name          = $name;
        $this->message       = $message;
        $this->fixSuggestion = $fixSuggestion;
        $this->data          = $data;
    }

    /**
     * 创建 OK 结果快捷方法
     */
    public static function ok(string $name, string $message = '', ?array $data = null): self
    {
        return new self(self::STATUS_OK, $name, $message, '', $data);
    }

    /**
     * 创建 WARNING 结果快捷方法
     */
    public static function warning(
        string $name,
        string $message = '',
        string $fixSuggestion = '',
        ?array $data = null
    ): self {
        return new self(self::STATUS_WARNING, $name, $message, $fixSuggestion, $data);
    }

    /**
     * 创建 ERROR 结果快捷方法
     */
    public static function error(
        string $name,
        string $message = '',
        string $fixSuggestion = '',
        ?array $data = null
    ): self {
        return new self(self::STATUS_ERROR, $name, $message, $fixSuggestion, $data);
    }

    /**
     * 检测是否正常
     */
    public function isOk(): bool
    {
        return $this->status === self::STATUS_OK;
    }

    /**
     * 检测是否异常（warning 或 error）
     */
    public function hasIssue(): bool
    {
        return $this->status !== self::STATUS_OK;
    }

    /**
     * 检测是否为错误级别
     */
    public function isError(): bool
    {
        return $this->status === self::STATUS_ERROR;
    }

    /**
     * 转为数组
     */
    public function toArray(): array
    {
        return [
            'name'           => $this->name,
            'status'         => $this->status,
            'message'        => $this->message,
            'fix_suggestion' => $this->fixSuggestion,
            'data'           => $this->data,
        ];
    }
}
