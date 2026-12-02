<?php

declare(strict_types=1);

namespace Neo\Foundation\Queue;

use Throwable;

/**
 * Базовая задача очереди (аналог Laravel Job + ShouldQueue + Dispatchable).
 *
 *   final class SendInvoice extends Job
 *   {
 *       public int $tries = 5;
 *       public array $backoff = [10, 60, 300];
 *
 *       public function __construct(public int $invoiceId) {}
 *
 *       public function handle(InvoiceService $service): void   // зависимости подставит контейнер
 *       {
 *           $service->send($this->invoiceId);
 *       }
 *
 *       public function failed(Throwable $e): void {}            // вызывается после последней неудачной попытки
 *   }
 *
 *   SendInvoice::dispatch(42);
 *   SendInvoice::dispatch(42)->onQueue('billing')->delay(60);
 *   SendInvoice::dispatchSync(42);                               // выполнить сразу, мимо очереди
 *
 * Задача сериализуется целиком: в свойствах храните скаляры, массивы и простые объекты (id вместо модели),
 * но не замыкания, соединения и ресурсы. Метод handle() намеренно не объявлен в базе: у него могут быть
 * любые параметры для автоподстановки зависимостей.
 */
abstract class Job
{
    use Dispatchable;

    /** Соединение очереди (null = QUEUE_CONNECTION). */
    public ?string $connection = null;

    /** Имя очереди (null = очередь соединения по умолчанию). */
    public ?string $queue = null;

    /** Сколько раз пробовать выполнить задачу. */
    public int $tries = 3;

    /**
     * Пауза перед повтором, секунды: число или список по номеру попытки ([10, 60, 300]).
     *
     * @var int|list<int>
     */
    public int|array $backoff = 0;

    /** Лимит времени одного запуска, секунды (нужен ext-pcntl; 0 = без лимита). */
    public int $timeout = 60;

    /** Отложить первый запуск на N секунд. */
    public int $delay = 0;

    /** Вызывается, когда попытки закончились. */
    public function failed(Throwable $e): void {}
}
