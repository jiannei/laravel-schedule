# laravel-schedule

> ⏱ More flexible way to manage your Laravel schedule tasks. - 更灵活地管理 Laravel 应用中的任务调度。

![StyleCI](https://github.styleci.io/repos/377056763/shield?style=flat&branch=main)
[![Latest Stable Version](https://poser.pugx.org/jiannei/laravel-schedule/v)](https://packagist.org/packages/jiannei/laravel-schedule)
[![Total Downloads](https://poser.pugx.org/jiannei/laravel-schedule/downloads)](https://packagist.org/packages/jiannei/laravel-schedule)
[![Monthly Downloads](https://poser.pugx.org/jiannei/laravel-schedule/d/monthly)](https://packagist.org/packages/jiannei/laravel-schedule)
[![Version](https://poser.pugx.org/jiannei/laravel-schedule/version)](https://packagist.org/packages/jiannei/laravel-schedule)
[![License](https://poser.pugx.org/jiannei/laravel-schedule/license)](https://packagist.org/packages/jiannei/laravel-schedule)

## 社区讨论文章

- [是时候使用 Lumen 8 + API Resource 开发项目了！](https://learnku.com/articles/45311)
- [教你更优雅地写 API 之「路由设计」](https://learnku.com/articles/45526)
- [教你更优雅地写 API 之「规范响应数据」](https://learnku.com/articles/52784)
- [教你更优雅地写 API 之「枚举使用」](https://learnku.com/articles/53015)
- [教你更优雅地写 API 之「记录日志」](https://learnku.com/articles/53669)
- [教你更优雅地写 API 之「灵活地任务调度」](https://learnku.com/articles/58403)

## 功能

扩展在 Laravel 解析调度器时读取数据库中的启用任务，和应用代码定义的调度一起运行。你可以通过应用自己的后台或数据脚本维护这些记录。扩展不提供管理界面。

- 使用 Cron 表达式、时区和运行环境控制任务执行时间。
- 支持防止任务重叠、单服务器运行、后台执行和维护模式运行。
- 支持将输出写入日志或发送邮件。
- 校验每条任务配置。无效记录会被跳过，日志中包含任务 ID 和失败原因。

## 安装

需要 PHP 8.4 或更高的 8.x 版本，以及 Laravel 13.48.0 或更高的 13.x 版本。以下步骤适用于全新安装。

```shell
composer require jiannei/laravel-schedule
php artisan vendor:publish --provider="Jiannei\Schedule\Laravel\Providers\LaravelServiceProvider"
```

可在发布后的 `config/schedule.php` 中设置表名、模型和输出目录。应用已注册的 Artisan 命令可以直接通过数据库调度。

```php
return [
    'table' => 'schedules',
    'model' => \Jiannei\Schedule\Laravel\Models\Schedule::class,
    'output' => ['path' => storage_path('logs')],
];
```

如果要自定义表名，请在运行迁移前修改 `table`。使用配置缓存的应用应在修改配置后重建缓存。

```shell
php artisan migrate
```

## 添加任务

假设应用已注册签名为 `github:trending {--since=}` 的命令。下面的任务只在生产环境运行，每天上海时间 23:59 获取每周趋势。

```php
use Jiannei\Schedule\Laravel\Models\Schedule;

Schedule::create([
    'description' => '获取 GitHub 每周趋势',
    'command' => 'github:trending',
    'parameters' => ['--since=weekly'],
    'expression' => '59 23 * * *',
    'timezone' => 'Asia/Shanghai',
    'environments' => ['production'],
    'active' => true,
    'without_overlapping' => 30,
    'output_file_path' => 'github_trending.log',
    'output_append' => true,
]);
```

使用 `php artisan schedule:list` 检查任务。服务器需要每分钟触发一次 Laravel 调度器。已有该配置的项目无需重复添加。以下为 crontab 示例，请替换项目目录。

```cron
* * * * * cd /path/to/project && php artisan schedule:run >> /dev/null 2>&1
```

修改数据库记录后，下次启动的 `schedule:run` 会读取新配置。在写入任务的表单中，也可使用 `required|cron_expression` 校验执行时间。

## 字段说明

| 字段 | 规则 |
| --- | --- |
| `active` | `1` 启用，`0` 停用，默认停用 |
| `command` | 应用已注册的 Artisan 命令名称，不包含参数 |
| `parameters` | JSON 字符串数组，每一项为一个参数或选项，必须符合命令签名。无参数时使用 SQL `NULL` 或 `[]` |
| `expression` | 必须能算出下次执行时间的 Cron 表达式 |
| `timezone` | 有效的时区标识，例如 `Asia/Shanghai` |
| `environments` | JSON 字符串数组，例如 `["production","staging"]`。SQL `NULL` 或 `[]` 表示不限环境 |
| `without_overlapping` | 互斥锁有效分钟数，`0` 表示关闭防重叠 |
| `on_one_server` | 仅在一台服务器执行，多台服务器需共享支持原子锁的缓存 |
| `in_background` | 后台运行 |
| `in_maintenance_mode` | 维护模式下仍然运行 |
| `output_file_path` | 输出目录下的单个 `.log` 文件名，可用英文字母、数字、下划线、短横线和非首位的点。禁止目录和符号链接 |
| `output_append` | 为真时追加写入，默认覆盖 |
| `output_email` | 接收输出的单个邮箱地址，需要配置 Laravel 邮件服务 |
| `output_email_on_failure` | 为真时仅在失败时发送邮件 |

仅授权可信人员维护调度表和输出目录。命令参数可能显示在进程列表和调度输出中，请勿传入密钥。应用应限制可用的业务参数和邮件收件人。

## 接口变化

- 迁移模板使用 JSON 类型的 `parameters`。不再解析旧版参数字符串，也不会自动转换旧表。直接写数据库时使用 `["--since=weekly"]`，通过 Eloquent 写入时传 PHP 数组。
- 扩展提供的 `Commands\Command` 基类使用 Artisan 的 `$signature` 和 `$description`，不再读取 `schedule.enum`。
- 基类的 `exec()` 接收可执行文件及参数组成的数组，例如 `$this->exec([PHP_BINARY, '--version'])`。不再解析 Shell 语法。

## 本地测试

测试使用 Pest、Orchestra Testbench 和 SQLite 内存数据库，需要启用 `pdo_sqlite`。

```shell
composer install
composer test
```

## 协议

[MIT](LICENSE)
