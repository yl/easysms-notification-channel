# 升级到 3.5.0

本次版本号与 EasySMS 3.5.0 对齐，但包含破坏性变更，并非无缝的小版本升级。请先在测试环境按以下步骤迁移。

## 运行环境与依赖

应用需要 PHP 8.4 或更高版本、Laravel 12 / 13、EasySMS ^3.5。更新依赖后重启队列 worker；部署时遵循应用既有的队列任务排空或兼容策略。

## 配置迁移

已发布的 `config/easysms.php` 不会自动更新。对照本包配置手动合并，保留应用已有网关和凭据配置；不要直接覆盖。

生产环境示例：

```dotenv
EASYSMS_GATEWAYS=yunpian
EASYSMS_YUNPIAN_API_KEY=your-api-key
EASYSMS_DRY_RUN=false
EASYSMS_LOG_SENSITIVE=false
```

- 默认不启用网关，必须明确选择。
- 从生产发送链中移除 `errorlog` 兜底。日志网关现在记录后抛出异常，允许队列重试或应用告警；它不代表短信已发送。
- 日志默认只记录脱敏手机号。详细日志需要显式开启 `log_sensitive`，可能记录验证码和完整手机号。
- 仅本地开发使用 `errorlog` 和 `dry_run=true`。模拟结果包含 `dry_run: true`，不会发送短信。
- 指定的日志通道必须在应用中配置；不指定时使用 Laravel 默认日志通道。
- 合并后按应用部署流程刷新配置缓存。

## 路由与依赖注入

通知的 `via()` 继续返回 `EasySmsChannel::class`，`toEasySms()` 用法不变。匿名通知推荐：

```php
Notification::route('easySms', '+8613800138000')->notify(new VerificationCode);
```

旧类名路由仍兼容；同时配置两者时优先使用 `easySms`。模型继续提供 `routeNotificationForEasySms()`；无号码时跳过发送。

自行 `new EasySmsChannel()` 的应用需要传入 `EasySms` 实例，推荐改为通过容器解析通道。继续使用容器绑定的 `Overtrue\EasySms\EasySms` 或 `easysms`，以获得空网关配置兼容处理。

## 异常与队列

移除对 `CouldNotSendNotification` 的引用，改为捕获原始 EasySMS 异常，例如 `Overtrue\EasySms\Exceptions\NoGatewayAvailableException`。可从 `getExceptions()` 获取各网关错误。

通知实现 `ShouldQueue` 后，重试和失败回调由 Laravel worker 执行。请根据短信业务设置有限的 `tries`、`backoff` 和超时，并实现必要的告警。

服务商已受理但响应超时时，重试仍可能重复发送。本包不保证恰好一次投递。若服务商支持幂等请求标识，应用应按业务事件生成稳定标识并通过对应网关支持的字段传递；不要在每次重试时生成新的验证码。没有服务商幂等支持时，需在应用层权衡重复发送与漏发风险。

Winic 两个旧端点仍使用 HTTP，HTTPS 可用性尚未确认，迁移前请联系服务商核实。
