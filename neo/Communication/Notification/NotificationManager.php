<?php

declare(strict_types=1);

namespace Neo\Communication\Notification;

use Closure;
use InvalidArgumentException;
use Neo\Communication\Mail\MailManager;
use Neo\Communication\Notification\Channels\BrokerChannel;
use Neo\Communication\Notification\Channels\Channel;
use Neo\Communication\Notification\Channels\DatabaseChannel;
use Neo\Communication\Notification\Channels\FileChannel;
use Neo\Communication\Notification\Channels\MailChannel;
use Neo\Communication\Notification\Channels\TelegramChannel;
use Neo\Communication\Notification\Jobs\SendNotificationJob;
use Neo\Foundation\Kernel\ServiceContainer;
use Neo\Foundation\Queue\QueueManager;
use Neo\Information\Persistence\Database\DatabaseManager;
use Neo\Network\Broker\BrokerManager;
use Throwable;

/**
 * Рассылка уведомлений (фасад Notification).
 *
 *   Notification::send($users, new InvoicePaid(5));            // много получателей
 *   Notification::sendNow($user, new InvoicePaid(5));          // сразу, мимо очереди
 *   Notification::route('mail', 'ops@x.io')->notify(new Alert());
 *   Notification::extend('sms', fn () => new SmsChannel());    // свой канал
 *
 * Уведомление с ShouldQueue уходит в очередь отдельной задачей на каждый канал и получателя.
 */
class NotificationManager
{
    /** @var array<string, Closure> */
    private array $extensions = [];

    /** @var array<string, Channel> */
    private array $channels = [];

    /** @param array<string, mixed> $config настройки notifications */
    public function __construct(
        private readonly array $config,
        private readonly ServiceContainer $container,
    ) {}

    /**
     * @param object|iterable<object> $notifiables
     */
    public function send(mixed $notifiables, Notification $notification): void
    {
        $queued = $notification instanceof ShouldQueue;

        foreach ($this->normalize($notifiables) as $notifiable) {
            $queued ? $this->enqueue($notifiable, $this->stamp($notification)) : $this->deliver($notifiable, $this->stamp($notification));
        }
    }

    /** Отправляет немедленно, даже если уведомление ShouldQueue. */
    public function sendNow(mixed $notifiables, Notification $notification): void
    {
        foreach ($this->normalize($notifiables) as $notifiable) {
            $this->deliver($notifiable, $this->stamp($notification));
        }
    }

    public function route(string $channel, mixed $route): AnonymousNotifiable
    {
        return (new AnonymousNotifiable())->route($channel, $route);
    }

    /** Отправка в один канал (вызывается задачей очереди). */
    public function sendChannel(object $notifiable, Notification $notification, string $channel): void
    {
        $this->channel($channel)->send($notifiable, $notification);
    }

    public function extend(string $channel, Closure $factory): static
    {
        $this->extensions[$channel] = $factory;
        unset($this->channels[$channel]);

        return $this;
    }

    public function channel(string $name): Channel
    {
        return $this->channels[$name] ??= $this->resolve($name);
    }

    private function resolve(string $name): Channel
    {
        if (isset($this->extensions[$name])) {
            return ($this->extensions[$name])($this->container);
        }

        return match ($name) {
            'mail' => new MailChannel($this->container->make(MailManager::class)),
            'database' => new DatabaseChannel($this->container->make(DatabaseManager::class), (array) ($this->config['database'] ?? [])),
            'file' => new FileChannel((string) (($this->config['file'] ?? [])['path'] ?? base_path('app/Storage/Logs/notifications.log'))),
            'telegram' => new TelegramChannel((array) config('telegram', [])),
            'broker' => new BrokerChannel($this->container->make(BrokerManager::class), (string) (($this->config['broker'] ?? [])['topic_prefix'] ?? 'notifications.')),
            default => throw new InvalidArgumentException("Канал уведомлений [{$name}] не найден. Доступны: mail, database, file, telegram, broker; свой добавьте через Notification::extend()."),
        };
    }

    /** Каналы выполняются независимо: сбой одного не отменяет остальные, первая ошибка пробрасывается в конце. */
    private function deliver(object $notifiable, Notification $notification): void
    {
        $first = null;

        foreach ($notification->via($notifiable) as $channel) {
            try {
                $this->sendChannel($notifiable, $notification, $channel);
            } catch (Throwable $e) {
                $first ??= $e;
            }
        }

        if ($first !== null) {
            throw $first;
        }
    }

    private function enqueue(object $notifiable, Notification $notification): void
    {
        $settings = (array) ($this->config['queue'] ?? []);
        $queues = $this->container->make(QueueManager::class);

        foreach ($notification->via($notifiable) as $channel) {
            $job = new SendNotificationJob(
                $notification,
                $notifiable::class,
                isset($notifiable->id) ? (string) $notifiable->id : null,
                $notifiable instanceof AnonymousNotifiable ? $notifiable->routes : [],
                $channel,
            );
            $job->connection = $notification->connection ?? ($settings['connection'] ?? null);
            $job->queue = $notification->queue ?? ($settings['queue'] ?? 'notifications');
            $job->delay = $notification->delay;

            $queues->dispatch($job);
        }
    }

    /** Копия с собственным uuid: одно уведомление для нескольких получателей получает разные id. */
    private function stamp(Notification $notification): Notification
    {
        $copy = clone $notification;
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $copy->id = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));

        return $copy;
    }

    /** @return list<object> */
    private function normalize(mixed $notifiables): array
    {
        $list = is_iterable($notifiables) ? [...$notifiables] : [$notifiables];

        foreach ($list as $notifiable) {
            if (!is_object($notifiable) || !method_exists($notifiable, 'routeNotificationFor')) {
                throw new InvalidArgumentException('Получатель уведомления должен использовать трейт Notifiable (или быть AnonymousNotifiable).');
            }
        }

        return $list;
    }
}
