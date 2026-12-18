# EasySms Notification Channel for Laravel

使用 [overtrue/easy-sms](https://github.com/overtrue/easy-sms) 发送 Laravel 消息通知。

当前版本：**3.5.1**（从 3.5.0 之前的版本升级时，请阅读迁移指南）。

## 环境要求

- PHP 8.4 或更高版本
- Laravel 12 / 13
- EasySMS ^3.5.1（要求安全修补后的 Guzzle 版本）

本版本提高了 PHP 和 Laravel 的最低要求，旧版 Laravel 项目请继续使用旧版扩展。现有应用升级请阅读 [迁移指南](UPGRADING.md) 和 [变更记录](CHANGELOG.md)。

## 安装

```shell
composer require leonis/easysms-notification-channel
```

## 配置

Laravel 会自动发现并注册 ServiceProvider。

1. 发布配置文件：

    ```shell
    php artisan vendor:publish --tag=easysms-config
    ```

2. 修改应用根目录下的 config/easysms.php 中对应的参数即可。

默认不启用任何发送网关。在 `.env` 中显式配置，例如：

```dotenv
EASYSMS_GATEWAYS=yunpian
EASYSMS_YUNPIAN_API_KEY=your-api-key
```

日志网关默认使用 Laravel 的默认日志通道；可通过 `EASYSMS_LOG_CHANNEL` 指定已配置的通道。默认仅记录脱敏手机号，不记录短信正文、模板和变量。仅在需要排查时开启 `EASYSMS_LOG_SENSITIVE=true`，日志将包含完整手机号和消息信息。

`errorlog` 只记录日志，默认会抛出发送失败异常，不会掩盖真实网关失败。仅本地开发可显式启用模拟成功：

```dotenv
EASYSMS_GATEWAYS=errorlog
EASYSMS_DRY_RUN=true
```

模拟成功的结果包含 `dry_run: true`，并不代表短信已送达。升级已有应用时，应同步检查已发布的配置，移除生产环境中的日志兜底和 `dry_run` 设置。

Winic 旧接口仍使用 HTTP；尚未确认这两个接口支持 HTTPS，请向服务商确认后再迁移端点。

## 使用

1. 创建通知：

    ```php
    <?php

    namespace App\Notifications;

    use Illuminate\Bus\Queueable;
    use Illuminate\Notifications\Notification;
    use Illuminate\Contracts\Queue\ShouldQueue;
    use Illuminate\Notifications\Messages\MailMessage;
    use Leonis\Notifications\EasySms\Channels\EasySmsChannel;
    use Leonis\Notifications\EasySms\Messages\EasySmsMessage;

    class VerificationCode extends Notification
    {
        use Queueable;

        public function via($notifiable)
        {
            return [EasySmsChannel::class];
        }

        public function toEasySms($notifiable)
        {
            return (new EasySmsMessage)
                ->setContent('您的验证码为: 6379')
                ->setTemplate('SMS_001')
                ->setData(['code' => 6379]);
        }
    }
    ```
    
2. 向已绑定手机号用户发送通知。
    
    用户模型：
    ```php
    <?php
    
    namespace App;
    
    use Illuminate\Notifications\Notifiable;
    use Illuminate\Foundation\Auth\User as Authenticatable;
    use Overtrue\EasySms\PhoneNumber;
    
    class User extends Authenticatable
    {
        use Notifiable;
     
        public function routeNotificationForEasySms($notification)
        {
            return new PhoneNumber($this->number, $this->area_code);
        }
    }
    ```
    
    发送通知：
    
    ```php
    // 使用 Notifiable Trait
    $user->notify(new VerificationCode());
    // 使用 Notification Facade
    Notification::send($user, new VerificationCode());
    ```

3. 向未注册用户或未绑定手机号用户发送通知。
    
    ```php
    Notification::route(
        'easySms',
        new PhoneNumber('13333333333', '86')
    )->notify(new VerificationCode());
    ```

匿名通知推荐使用 `easySms` 路由名，旧版 `EasySmsChannel::class` 路由仍然兼容；两者同时存在时优先使用 `easySms`。通知的 `via()` 继续返回 `EasySmsChannel::class`。

手机号路由可返回字符串（国际号码使用 `+` 和国家码）或 `PhoneNumber` 对象；没有手机号时会跳过发送。使用 `Notifiable` 的普通对象同样适用。

## 单条通知选择网关

`setGateways()` 可以覆盖默认网关列表，例如让验证码通知仅使用阿里云：

```php
public function toEasySms($notifiable): EasySmsMessage
{
    return (new EasySmsMessage)
        ->setTemplate('SMS_001')
        ->setData(['code' => $this->code])
        ->setGateways(['aliyun']);
}
```

对应网关仍需在 `config/easysms.php` 的 `gateways` 中配置凭据。可以按业务为验证码和营销短信选择不同网关；列表中的多个网关按已配置的策略进行失败切换。

## 队列通知

让通知实现 `ShouldQueue` 并使用 `Queueable`，Laravel 会负责入队和执行：

```php
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class VerificationCode extends Notification implements ShouldQueue
{
    use Queueable;

    public $tries = 3;
    public $backoff = 10;

    // via() 和 toEasySms() 与上面的示例一致。
}
```

配置应用的队列连接并启动 `php artisan queue:work`。短信发送异常会原样向上传播，重试次数和间隔由 Laravel 队列控制。发送结果可从 `NotificationSent` 事件的 `response` 获取。

通道通过构造函数注入 `Overtrue\EasySms\EasySms`，可通过容器替换实例进行测试。旧版无实际包装作用的 `CouldNotSendNotification` 类已移除；应用应捕获 EasySMS 原始异常（如 `NoGatewayAvailableException`）。

## 开发测试

```shell
composer install
composer test
```

测试使用 Laravel Testbench 和显式开启模拟模式的本地日志网关，不会向短信服务商发送真实短信。CI 配置了 PHP 8.4 / 8.5 与 Laravel 12 / 13 的测试矩阵。测试还会在临时目录创建独立 Laravel 应用，通过独立进程验证配置发布、保留已有编辑、配置缓存、缓存后发送和日志脱敏。

## License

[MIT](https://github.com/yl/easysms-notification-channel/blob/master/LICENSE)
