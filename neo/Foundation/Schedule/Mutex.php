<?php

declare(strict_types=1);

namespace Neo\Foundation\Schedule;

/**
 * Файловая блокировка для withoutOverlapping(): файл создаётся атомарно (режим «x»),
 * внутри лежит момент истечения. Пережившая падение блокировка снимается по TTL.
 */
final class Mutex
{
    public function __construct(private readonly string $directory) {}

    public function acquire(Event $event): bool
    {
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0775, true) && !is_dir($this->directory)) {
            return true; // нет места для блокировок: лучше запустить, чем молча не запускать никогда
        }

        $path = $this->path($event);

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $handle = @fopen($path, 'x');

            if ($handle !== false) {
                fwrite($handle, (string) (time() + $event->overlapTtl * 60));
                fclose($handle);

                return true;
            }

            $expires = (int) @file_get_contents($path);

            if ($expires > time()) {
                return false;
            }

            @unlink($path); // истекла: чистим и пробуем ещё раз
        }

        return false;
    }

    public function release(Event $event): void
    {
        @unlink($this->path($event));
    }

    private function path(Event $event): string
    {
        return $this->directory . DIRECTORY_SEPARATOR . $event->mutexKey() . '.lock';
    }
}
