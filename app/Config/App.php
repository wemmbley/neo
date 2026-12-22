<?php

declare(strict_types=1);

return [
    'name'     => env('APP_NAME', 'Neo'),
    'env'      => env('APP_ENV', 'production'),
    'debug'    => env('APP_DEBUG', false),

    #
    # Часовой пояс приложения. Источник истины — .env (APP_TIMEZONE).
    # По нему выставляются date_default_timezone_set() и time_zone сессии MySQL,
    # поэтому даты PHP и NOW()/CURRENT_TIMESTAMP в БД всегда совпадают.
    # Хранить в UTC (рекомендуется) — оставьте UTC.
    #
    'timezone' => env('APP_TIMEZONE', 'UTC'),

    #
    # Операционка. Доступно: unix, win.
    # Влияет на симлинки, пути, и другое.
    #
    'os'       => env('RUNTIME_OS', PHP_OS_FAMILY === 'Windows' ? 'win' : 'unix'),

    #
    # true = контейнер собирает статистику (см. profiler()).
    # Включённый профилировщик значительно понижает производительность.
    #
    'profiler' => env('APP_PROFILER', false),

    #
    # Провайдеры, которые Kernel регистрирует после бутстрапперов.
    #
    'providers' => [
        \Neo\Foundation\Runtime\RuntimeServiceProvider::class,
        \Neo\Security\Crypt\CryptServiceProvider::class,
        \Neo\Foundation\Kernel\Events\EventServiceProvider::class,
        \Neo\Information\Lang\LangServiceProvider::class,
        \Neo\Information\Persistence\Storage\Providers\StorageServiceProvider::class,
        \Neo\Network\Http\HttpServiceProvider::class,
        \Neo\Diagnostic\DebugBar\DebugBarServiceProvider::class,
        \Neo\Network\Cookie\CookieServiceProvider::class,
        \Neo\Network\UDP\UdpServiceProvider::class,
        \Neo\Network\Http\Client\HttpClientServiceProvider::class,
        \Neo\Information\Cache\Providers\CacheServiceProvider::class,
        \Neo\Information\Memory\MemoryServiceProvider::class,
        \Neo\Information\Logger\Providers\LoggerServiceProvider::class,
        \Neo\Information\Validator\ValidatorServiceProvider::class,
        \Neo\Information\Persistence\Database\DatabaseServiceProvider::class,
        \Neo\Network\Session\SessionServiceProvider::class,
        \Neo\Security\SecurityServiceProvider::class,
        \Neo\Information\Persistence\ORM\ORMServiceProvider::class,
        \Neo\Information\Media\MediaServiceProvider::class,
        \Neo\Information\Search\Providers\SearchServiceProvider::class,
        \Neo\Network\ResourceAPI\ResourceAPIServiceProvider::class,
        \Neo\Network\Docs\DocsServiceProvider::class,
        \Neo\Information\Faker\FakerServiceProvider::class,
        \Neo\Information\Datetime\DatetimeServiceProvider::class,
        \Neo\Presentation\View\ViewServiceProvider::class,
        \Neo\Security\AuthServiceProvider::class,
        \Modules\Admin\AdminServiceProvider::class,
        \Neo\Network\UDP\Server\Monitor\MonitorServiceProvider::class,
        \Modules\Payment\PaymentServiceProvider::class,
//        \Modules\CMS\CMSServiceProvider::class,

        # Коммуникации: брокер → очередь → почта → уведомления → планировщик (порядок важен).
        \Neo\Network\Broker\BrokerServiceProvider::class,
        \Neo\Foundation\Queue\QueueServiceProvider::class,
        \Neo\Communication\Mail\MailServiceProvider::class,
        \Neo\Communication\Notification\NotificationServiceProvider::class,
        \Neo\Foundation\Schedule\ScheduleServiceProvider::class,

//        \Neo\Diagnostic\Benchmark\BenchmarkServiceProvider::class,
        \App\Providers\AppServiceProvider::class,
    ],

    #
    # Фасады, которым выдаётся короткий алиас (Neo\Foo\Bar => Bar).
    # По умолчанию не обязательно, удобный сахар для вызова фасадов.
    #
    'facades' => [
        \Neo\Network\Http\Facades\Route::class,
        \Neo\Network\Http\Facades\Middleware::class,
        \Neo\Network\Http\Facades\URL::class,
        \Neo\Network\Http\Facades\Redirect::class,
        \Neo\Network\Http\Facades\Response::class,
        \Neo\Network\Http\Client\Facades\Http::class,
        \Neo\Communication\Mail\Facades\Mail::class,
        \Neo\Communication\Notification\Facades\Notification::class,
        \Neo\Foundation\Queue\Facades\Queue::class,
        \Neo\Foundation\Schedule\Facades\Schedule::class,
        \Neo\Network\Broker\Facades\Broker::class,
        \Neo\Information\Cache\Cache::class,
        \Neo\Information\Memory\Memory::class,
    ],
];
