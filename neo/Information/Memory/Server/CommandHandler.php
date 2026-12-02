<?php

declare(strict_types=1);

namespace Neo\Information\Memory\Server;

use Closure;
use Neo\Information\Memory\Codec;
use Neo\Information\Memory\Engine\Structures;
use Neo\Information\Memory\Engine\TableContract;
use Neo\Information\Memory\Exceptions\MemoryException;
use Neo\Information\Memory\Exceptions\MemoryFullException;
use Neo\Information\Memory\Protocol\Frame;
use Neo\Information\Memory\Protocol\Op;
use Throwable;

/**
 * Исполняет операции протокола над таблицей: тело запроса → тело ответа.
 * Не знает ни про сокеты, ни про sqlite, поэтому тестируется без демона.
 *
 * Изменённые ключи копятся в «грязном» наборе: по нему демон пишет в sqlite только изменения.
 * Просроченное время (expires) клиент присылает абсолютным unix-временем; 0 — навсегда.
 */
final class CommandHandler
{
    /** @var array<string, true> */
    private array $dirty = [];

    private bool $flushed = false;

    /** @var array<string, int> */
    private array $counters = ['get' => 0, 'hit' => 0, 'miss' => 0, 'set' => 0, 'delete' => 0, 'incr' => 0, 'struct' => 0, 'other' => 0, 'errors' => 0];

    /** @var Closure(): int */
    private Closure $clock;

    private Structures $structures;

    private StructureCommands $structureCommands;

    /**
     * @param Closure(): array<string, mixed>|null $extra дополнительные разделы stats (демон добавляет свои)
     * @param Closure(string): ?string|null $maintenance обработчик SAVE/CLEANUP: имя => сообщение
     */
    public function __construct(
        private readonly TableContract $table,
        private readonly int $maxValue = 16 * 1024 * 1024,
        ?Closure $clock = null,
        private readonly ?Closure $extra = null,
        private readonly ?Closure $maintenance = null,
        ?Structures $structures = null,
    ) {
        $this->clock = $clock ?? static fn (): int => time();
        $this->structures = $structures ?? new Structures(clock: $this->clock);
        $this->structureCommands = new StructureCommands($this->structures);
    }

    public function structures(): Structures
    {
        return $this->structures;
    }

    public function table(): TableContract
    {
        return $this->table;
    }

    /**
     * @return array{flushed: bool, keys: list<string>, structs: array{flushed: bool, keys: list<string>}}
     */
    public function takeDirty(): array
    {
        $taken = [
            'flushed' => $this->flushed,
            'keys' => array_map('strval', array_keys($this->dirty)),
            'structs' => $this->structures->takeDirty(),
        ];
        $this->dirty = [];
        $this->flushed = false;

        return $taken;
    }

    /** Пометить ключ изменённым (демон использует при очистке снимка). */
    public function touch(string $key): void
    {
        $this->dirty[$key] = true;
    }

    /** @return array<string, int> */
    public function counters(): array
    {
        return $this->counters;
    }

    public function handle(string $body): string
    {
        try {
            return $this->dispatch(ord($body[0] ?? "\0"), Frame::fields($body));
        } catch (MemoryFullException $e) {
            $this->counters['errors']++;

            return Frame::body(Frame::ERROR, ['full: ' . $e->getMessage()]);
        } catch (Throwable $e) {
            $this->counters['errors']++;

            return Frame::body(Frame::ERROR, [$e->getMessage()]);
        }
    }

    /**
     * @param list<string|null> $f
     */
    private function dispatch(int $op, array $f): string
    {
        if ($op >= 0x40 && $op < 0x80) {
            $this->counters['struct']++;

            # Структура не может занять ключ, где уже лежит строка.
            $created = match ($op) {
                Op::HSET, Op::HSETNX, Op::HINCRBY, Op::SADD, Op::ZINCRBY, Op::ZSTORE => $f[0] ?? null,
                Op::ZADD => $f[1] ?? null,
                Op::SETOP => ($f[1] ?? '') === '' ? null : $f[1],
                default => null,
            };

            if ($created !== null && $created !== '' && $this->table->get($created) !== null) {
                throw new MemoryException("WRONGTYPE: «{$created}» хранит строку, а не структуру.");
            }

            return $this->structureCommands->handle($op, $f);
        }

        switch ($op) {
            case Op::PING:
                return Frame::body(Frame::OK, ['PONG']);

            case Op::GET:
                $this->counters['get']++;
                $item = $this->table->get($this->key($f, 0));

                if ($item === null) {
                    $this->counters['miss']++;

                    return Frame::body(Frame::MISS);
                }

                $this->counters['hit']++;

                return Frame::body(Frame::OK, [$item[0]]);

            case Op::MGET:
                $values = [];

                foreach ($f as $key) {
                    $this->counters['get']++;
                    $item = $this->table->get((string) $key);
                    $item === null ? $this->counters['miss']++ : $this->counters['hit']++;
                    $values[] = $item[0] ?? null;
                }

                return Frame::body(Frame::OK, $values);

            case Op::SET:
                $key = $this->plain($f, 0);
                $this->table->set($key, $this->value($f, 1), $this->expires($f, 2));
                $this->dirty[$key] = true;
                $this->counters['set']++;

                return Frame::body(Frame::OK);

            case Op::ADD:
                $key = $this->plain($f, 0);
                $added = $this->table->add($key, $this->value($f, 1), $this->expires($f, 2));

                if ($added) {
                    $this->dirty[$key] = true;
                    $this->counters['set']++;
                }

                return Frame::body($added ? Frame::OK : Frame::MISS);

            case Op::MSET:
                $expires = $this->expires($f, 0);

                for ($i = 1; $i + 1 < count($f); $i += 2) {
                    $key = $this->plain($f, $i);
                    $this->table->set($key, $this->value($f, $i + 1), $expires);
                    $this->dirty[$key] = true;
                    $this->counters['set']++;
                }

                return Frame::body(Frame::OK);

            case Op::DEL:
                $count = 0;

                foreach ($f as $key) {
                    if ($this->table->delete((string) $key)) {
                        $count++;
                        $this->dirty[(string) $key] = true;
                    } elseif ($this->structures->delete((string) $key)) {
                        $count++;
                    }
                }

                $this->counters['delete'] += $count;

                return Frame::body(Frame::OK, [$count]);

            case Op::HAS:
                $key = $this->key($f, 0);

                return Frame::body(Frame::OK, [$this->table->get($key) !== null || $this->structures->has($key) ? 1 : 0]);

            case Op::INCR:
                return $this->increment($this->plain($f, 0), $this->value($f, 1));

            case Op::EXPIRE:
                $key = $this->key($f, 0);
                $done = $this->table->setExpiry($key, $this->expires($f, 1));

                if ($done) {
                    $this->dirty[$key] = true;
                } else {
                    $done = $this->structures->expire($key, $this->expires($f, 1));
                }

                return Frame::body($done ? Frame::OK : Frame::MISS);

            case Op::TTL:
                $key = $this->key($f, 0);
                $item = $this->table->get($key);

                if ($item === null) {
                    $expires = $this->structures->expiresAt($key);

                    return $expires === null
                        ? Frame::body(Frame::MISS)
                        : Frame::body(Frame::OK, [$expires === 0 ? -1 : max(0, $expires - ($this->clock)())]);
                }

                return Frame::body(Frame::OK, [$item[1] === 0 ? -1 : max(0, $item[1] - ($this->clock)())]);

            case Op::FLUSH:
                $this->table->flush();
                $this->structures->flush();
                $this->dirty = [];
                $this->flushed = true;

                return Frame::body(Frame::OK);

            case Op::DELPFX:
                $prefix = (string) ($f[0] ?? '');

                if ($prefix === '') {
                    $count = $this->table->count() + $this->structures->count();
                    $this->table->flush();
                    $this->structures->flush();
                    $this->dirty = [];
                    $this->flushed = true;

                    return Frame::body(Frame::OK, [$count]);
                }

                $keys = $this->table->keys($prefix);
                $count = $this->table->deletePrefix($prefix) + count($this->structures->deletePrefix($prefix));

                foreach ($keys as $key) {
                    $this->dirty[$key] = true;
                }

                $this->counters['delete'] += $count;

                return Frame::body(Frame::OK, [$count]);

            case Op::KEYS:
                $limit = (int) ($f[1] ?? 0);
                $keys = $this->table->keys((string) ($f[0] ?? ''), $limit);

                if ($limit === 0 || count($keys) < $limit) {
                    $keys = array_merge($keys, $this->structures->keys((string) ($f[0] ?? '')));
                    $limit > 0 && $keys = array_slice($keys, 0, $limit);
                }

                return Frame::body(Frame::OK, $keys);

            case Op::PRUNE:
                $this->counters['other']++;

                return Frame::body(Frame::OK, [$this->table->prune() + count($this->structures->prune())]);

            case Op::SAVE:
            case Op::CLEANUP:
                $this->counters['other']++;
                $name = $op === Op::SAVE ? 'save' : 'cleanup';
                $message = $this->maintenance === null ? null : ($this->maintenance)($name);

                return Frame::body(Frame::OK, [$message ?? 'снимки выключены']);

            case Op::STATS:
                return Frame::body(Frame::OK, [json_encode(
                    ['table' => $this->table->stats(), 'structures' => ['keys' => $this->structures->count(), 'elements' => $this->structures->elements()], 'counters' => $this->counters] + ($this->extra === null ? [] : ($this->extra)()),
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
                )]);
        }

        throw new MemoryException('Неизвестная операция 0x' . dechex($op) . '.');
    }

    private function increment(string $key, string $deltaRaw): string
    {
        $this->counters['incr']++;
        $item = $this->table->get($key);

        if ($item === null) {
            if (Codec::number($deltaRaw) === null) {
                return Frame::body(Frame::MISS);
            }

            $this->table->set($key, $deltaRaw, 0);
            $this->dirty[$key] = true;

            return Frame::body(Frame::OK, [$deltaRaw]);
        }

        $sum = Codec::add($item[0], $deltaRaw);

        if ($sum === null) {
            return Frame::body(Frame::MISS);
        }

        $this->table->set($key, $sum, $item[1]);
        $this->dirty[$key] = true;

        return Frame::body(Frame::OK, [$sum]);
    }

    /** @param list<string|null> $f */
    private function key(array $f, int $i): string
    {
        $key = $f[$i] ?? null;

        if ($key === null || $key === '') {
            throw new MemoryException('Ключ не может быть пустым.');
        }

        return $key;
    }

    /** Ключ для строкового значения: занятый структурой — ошибка типа (как WRONGTYPE в Redis). */
    private function plain(array $f, int $i): string
    {
        $key = $this->key($f, $i);

        if ($this->structures->has($key)) {
            throw new MemoryException("WRONGTYPE: «{$key}» хранит структуру (" . Structures::label((string) $this->structures->kind($key)) . "), а не строку.");
        }

        return $key;
    }

    /** @param list<string|null> $f */
    private function value(array $f, int $i): string
    {
        $value = $f[$i] ?? null;

        if ($value === null) {
            throw new MemoryException('Не передано значение.');
        }

        if (strlen($value) > $this->maxValue) {
            throw new MemoryFullException('значение ' . strlen($value) . ' байт больше лимита memory.max_value (' . $this->maxValue . ').');
        }

        return $value;
    }

    /** @param list<string|null> $f */
    private function expires(array $f, int $i): int
    {
        return max(0, (int) ($f[$i] ?? 0));
    }
}
