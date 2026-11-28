<?php

declare(strict_types=1);

namespace Neo\Network\Http\Client\Transport;

use Neo\Network\Http\Client\Support\Headers;

/**
 * Собирает ответ из колбэков cURL: строки заголовков и куски тела.
 *
 * Именно здесь решается главная проблема «200 вместо 4xx»: в одном обмене может прийти несколько
 * блоков заголовков (100 Continue, 103 Early Hints, ответ прокси на CONNECT, промежуточные редиректы),
 * и «статусом ответа» нельзя считать первую попавшуюся статус-строку. Коллектор хранит ВСЕ блоки,
 * а итоговым считает последний блок со статусом ≥ 200.
 *
 * Один экземпляр живёт ровно один обмен и не разделяется между корутинами.
 */
final class ResponseCollector
{
    /** @var list<array{version: string, status: int, reason: string, headers: array<string, list<string>>}> */
    private array $blocks = [];

    /** @var array{version: string, status: int, reason: string, headers: array<string, list<string>>}|null Открытый блок (до пустой строки). */
    private ?array $open = null;

    private ?string $lastHeader = null;

    private string $body = '';

    private int $size = 0;

    /** @var resource|null */
    private $stream = null;

    private ?string $partPath = null;

    /** Причина, по которой запись тела прервана нами (не cURL): переполнение, ошибка диска, тело без статуса. */
    public ?string $abortReason = null;

    /** Сервер прислал тело без разборчивой статус-строки: это ответ, которому нельзя верить, а не сбой сети. */
    public bool $malformed = false;

    public function __construct(
        private readonly ?string $sinkPath = null,
        private readonly ?int $maxSize = null,
    ) {}

    /** CURLOPT_HEADERFUNCTION. Всегда возвращает длину строки: иначе cURL прервёт обмен. */
    public function onHeader(string $line): int
    {
        $length = strlen($line);
        $text = rtrim($line, "\r\n");

        if ($text === '') {
            # Пустая строка закрывает блок. Пустая строка без открытого блока (после трейлеров) игнорируется.
            if ($this->open !== null) {
                $this->blocks[] = $this->open;
                $this->open = null;
                $this->lastHeader = null;
            }

            return $length;
        }

        if (preg_match('#^HTTP/(\d+(?:\.\d+)?)[ \t]+(\d{3})(?:[ \t]+(.*))?$#i', $text, $m) === 1) {
            # Новая статус-строка начинает новый блок; незакрытый предыдущий (обрыв) отбрасывается как неполный.
            $this->open = ['version' => $m[1], 'status' => (int) $m[2], 'reason' => trim($m[3] ?? ''), 'headers' => []];
            $this->lastHeader = null;

            return $length;
        }

        if ($this->open === null) {
            # Трейлеры chunked-ответа приходят после тела и без статус-строки: к статусу отношения не имеют.
            return $length;
        }

        if (($text[0] === ' ' || $text[0] === "\t") && $this->lastHeader !== null) {
            # Устаревшее «складывание» заголовка (obs-fold): продолжение значения предыдущего заголовка.
            $values = &$this->open['headers'][$this->lastHeader];
            $values[array_key_last($values)] .= ' ' . trim($text);
            unset($values);

            return $length;
        }

        $pos = strpos($text, ':');

        if ($pos === false || $pos === 0) {
            return $length;
        }

        $name = substr($text, 0, $pos);
        $this->open['headers'][$name][] = trim(substr($text, $pos + 1), " \t");
        $this->lastHeader = $name;

        return $length;
    }

    /** CURLOPT_WRITEFUNCTION. Возврат длины, отличной от длины куска, прерывает обмен (cURL error 23). */
    public function onWrite(string $data): int
    {
        $length = strlen($data);
        $status = $this->bodyStatus();

        if ($status === null) {
            $this->abortReason = 'тело ответа пришло без разборчивой HTTP-статус-строки';
            $this->malformed = true;

            return 0;
        }

        # В файл пишем только успешные ответы: страница ошибки не должна попасть на место скачиваемого файла.
        if ($this->sinkPath !== null && $status >= 200 && $status < 300) {
            return $this->writeToSink($data) ? $length : 0;
        }

        $this->size += $length;

        if ($this->maxSize !== null && $this->size > $this->maxSize) {
            $this->abortReason = "тело ответа больше допустимых {$this->maxSize} байт";

            return 0;
        }

        $this->body .= $data;

        return $length;
    }

    /**
     * Итоговый блок: последний со статусом ≥ 200. Если после него пришёл ещё и 1xx или незакрытый
     * блок, ответ считается незавершённым и итога нет.
     *
     * @return array{version: string, status: int, reason: string, headers: Headers}|null
     */
    public function final(): ?array
    {
        if ($this->open !== null) {
            return null;
        }

        $last = $this->blocks === [] ? null : $this->blocks[array_key_last($this->blocks)];

        if ($last === null || $last['status'] < 200) {
            return null;
        }

        $last['headers'] = Headers::fromWire($last['headers']);

        return $last;
    }

    /** @return int Количество блоков заголовков (для диагностики). */
    public function blockCount(): int
    {
        return count($this->blocks) + ($this->open === null ? 0 : 1);
    }

    /** Статусы всех полученных блоков через запятую: «100, 404». Для текста ошибок. */
    public function statusTrail(): string
    {
        $all = $this->blocks;

        if ($this->open !== null) {
            $all[] = $this->open;
        }

        return $all === [] ? 'нет' : implode(', ', array_column($all, 'status'));
    }

    public function body(): string
    {
        return $this->body;
    }

    /** Закрывает файл и переименовывает `.part` в целевое имя. @return string|null Путь файла, если тело писалось туда. */
    public function commit(): ?string
    {
        if ($this->sinkPath === null) {
            return null;
        }

        $status = $this->bodyStatus();

        if ($status === null || $status < 200 || $status >= 300) {
            $this->abort();

            return null;
        }

        if ($this->stream === null) {
            # Успешный ответ с пустым телом (204, 0 байт): файл всё равно должен появиться, пустой.
            if (@file_put_contents($this->sinkPath, '') === false) {
                $this->abortReason = 'не удалось создать файл ' . $this->sinkPath;

                return null;
            }

            return $this->sinkPath;
        }

        fclose($this->stream);
        $this->stream = null;

        if (!@rename((string) $this->partPath, $this->sinkPath)) {
            @unlink((string) $this->partPath);
            $this->abortReason = 'не удалось переименовать временный файл в ' . $this->sinkPath;

            return null;
        }

        return $this->sinkPath;
    }

    /** Обмен не удался: недокачанный файл удаляется, чтобы его не приняли за целый. */
    public function abort(): void
    {
        if ($this->stream !== null) {
            fclose($this->stream);
            $this->stream = null;
        }

        if ($this->partPath !== null) {
            @unlink($this->partPath);
        }
    }

    /** Статус блока, к которому относится приходящее тело: последний закрытый блок. */
    private function bodyStatus(): ?int
    {
        return $this->blocks === [] ? null : $this->blocks[array_key_last($this->blocks)]['status'];
    }

    private function writeToSink(string $data): bool
    {
        if ($this->stream === null) {
            $this->partPath = $this->sinkPath . '.part';
            $stream = @fopen($this->partPath, 'wb');

            if ($stream === false) {
                $this->abortReason = 'не удалось открыть файл для записи: ' . $this->partPath;

                return false;
            }

            $this->stream = $stream;
        }

        $written = @fwrite($this->stream, $data);

        if ($written !== strlen($data)) {
            $this->abortReason = 'не удалось записать тело ответа на диск (' . $this->partPath . ')';

            return false;
        }

        return true;
    }
}
