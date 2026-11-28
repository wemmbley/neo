<?php

declare(strict_types=1);

namespace Neo\Network\Http\Client\Transport;

use CurlHandle;
use InvalidArgumentException;
use Neo\Network\Http\Client\Exceptions\ConnectionException;
use Neo\Network\Http\Client\Exceptions\HttpClientException;
use Neo\Network\Http\Client\Exceptions\InvalidResponseException;
use Neo\Network\Http\Client\Exceptions\TimeoutException;
use Neo\Network\Http\Client\Exceptions\TooManyRedirectsException;
use Neo\Network\Http\Client\PreparedRequest;
use Neo\Network\Http\Client\RawResponse;
use Neo\Network\Http\Client\Support\Headers;
use Neo\Network\Http\Client\Support\MultipartBody;
use Neo\Network\Http\Client\Support\Url;
use ValueError;

/**
 * Транспорт на чистом cURL (ext-curl). Никаких Guzzle и потоков PHP.
 *
 * Почему статусу можно верить:
 *  1. CURLOPT_FAILONERROR выключен: 4xx/5xx приходят как обычный ответ с телом, а не как «false».
 *  2. Статус берётся из ПОСЛЕДНЕГО блока заголовков со статусом ≥ 200, а не из первой статус-строки.
 *     100 Continue, 103 Early Hints и ответ прокси на CONNECT его не подменяют.
 *  3. Этот статус сверяется с CURLINFO_RESPONSE_CODE, который сообщает сам cURL. Расхождение
 *     или отсутствие статус-строки даёт InvalidResponseException, а не «подходящее» число.
 *  4. Редиректы идут вручную: на каждом шаге новый запрос с правильным методом, а итоговый статус
 *     принадлежит последнему ответу. cURL сам этого не гарантирует: CURLOPT_CUSTOMREQUEST он
 *     переносит на следующий запрос, и DELETE после 303 уходил бы снова как DELETE.
 *  5. Любой сбой cURL (код ≠ 0) это исключение. Статуса 0 в ответах не бывает.
 *
 * Класс без состояния: на каждый send() создаётся свой handle, поэтому один экземпляр безопасно
 * используется из разных корутин Swoole (нужен хук SWOOLE_HOOK_CURL / HOOK_ALL, иначе запрос
 * блокирует воркер, но корректность не страдает).
 */
final class CurlTransport implements Transport
{
    private const REDIRECT_STATUSES = [301, 302, 303, 307, 308];

    /** Заголовки, которые нельзя отправлять на другой сервер после редиректа. */
    private const CREDENTIAL_HEADERS = ['Authorization', 'Proxy-Authorization', 'Cookie'];

    /** Заголовки, описывающие тело: при замене метода на GET тела больше нет. */
    private const BODY_HEADERS = ['Content-Type', 'Content-Length', 'Content-Encoding', 'Transfer-Encoding'];

    public function send(PreparedRequest $request): RawResponse
    {
        if (!extension_loaded('curl')) {
            throw new HttpClientException('Для HTTP-клиента нужно расширение curl.');
        }

        $options = $request->options;
        $maxRedirects = max(0, (int) ($options['max_redirects'] ?? 5));
        $timeout = (float) ($options['timeout'] ?? 0);
        $deadline = $timeout > 0 ? microtime(true) + $timeout : null;

        $method = $request->method;
        $url = $request->url;
        $headers = $request->headers;
        $body = $request->body;
        $auth = $options['auth'] ?? null;
        $history = [];

        $handle = curl_init();

        try {
            for ($hop = 0; ; $hop++) {
                $result = $this->exchange($handle, $method, $url, $headers, $body, $auth, $deadline, $options);
                $status = $result['status'];
                $location = $result['headers']->get('Location');

                $follow = $maxRedirects > 0
                    && in_array($status, self::REDIRECT_STATUSES, true)
                    && $location !== null && trim($location) !== '';

                if (!$follow) {
                    return new RawResponse(
                        $status,
                        $result['reason'],
                        $result['version'],
                        $result['headers'],
                        $result['body'],
                        $url,
                        $history,
                        # cURL сам редиректов не делал, поэтому его redirect_count всегда 0: считаем свой.
                        array_replace($result['stats'], ['redirect_count' => count($history)]),
                        $result['sink'],
                    );
                }

                if ($hop >= $maxRedirects) {
                    throw new TooManyRedirectsException(sprintf(
                        'Больше %d редиректов подряд, последний: %d %s → %s',
                        $maxRedirects,
                        $status,
                        Url::safe($url),
                        Url::safe(Url::resolve($url, (string) $location)),
                    ));
                }

                $next = Url::resolve($url, (string) $location);

                try {
                    Url::assertValid($next);
                } catch (InvalidArgumentException $e) {
                    throw new InvalidResponseException('Сервер прислал недопустимый адрес редиректа: ' . $e->getMessage(), 0, $e);
                }

                $history[] = ['url' => $url, 'status' => $status, 'location' => $next];

                [$method, $body, $headers] = $this->rewriteForRedirect($status, $method, $body, $headers);

                if (Url::origin($next) !== Url::origin($url)) {
                    # Другой сервер: учётные данные уходить туда не должны.
                    $headers = $headers->without(...self::CREDENTIAL_HEADERS);
                    $auth = null;
                }

                $url = $next;
            }
        } finally {
            # curl_close() не вызываем: с PHP 8.0 он ничего не делает, а в 8.5 помечен устаревшим.
            $handle = null;
        }
    }

    /**
     * Один обмен «запрос → ответ» без следования редиректам.
     *
     * @return array{status: int, reason: string, version: string, headers: Headers, body: string, stats: array<string, mixed>, sink: ?string}
     */
    private function exchange(
        CurlHandle $handle,
        string $method,
        string $url,
        Headers $headers,
        string|MultipartBody|null $body,
        ?array $auth,
        ?float $deadline,
        array $options,
    ): array {
        $remaining = null;

        if ($deadline !== null) {
            $remaining = $deadline - microtime(true);

            if ($remaining <= 0) {
                throw new TimeoutException('Общее время ожидания запроса истекло: ' . Url::safe($url), 28, $url);
            }
        }

        $collector = new ResponseCollector(
            isset($options['sink']) ? (string) $options['sink'] : null,
            isset($options['max_response_size']) ? (int) $options['max_response_size'] : null,
        );

        $curlOptions = $this->buildOptions($method, $url, $headers, $body, $auth, $remaining, $options, $collector);

        curl_reset($handle);

        try {
            if (!curl_setopt_array($handle, $curlOptions)) {
                throw new HttpClientException('cURL отклонил параметры запроса.');
            }
        } catch (ValueError | \TypeError $e) {
            throw new HttpClientException('Недопустимый параметр cURL: ' . $e->getMessage(), 0, $e);
        }

        $executed = curl_exec($handle);
        $errno = curl_errno($handle);

        if ($executed === false || $errno !== 0) {
            $collector->abort();

            throw $this->failure($handle, $errno, $url, $collector);
        }

        $final = $collector->final();
        $curlStatus = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);

        if ($final === null) {
            $collector->abort();

            throw new InvalidResponseException(sprintf(
                'От %s не получена итоговая HTTP-статус-строка (блоков заголовков: %d, статусы: %s, cURL сообщил: %d).',
                Url::safe($url),
                $collector->blockCount(),
                $collector->statusTrail(),
                $curlStatus,
            ));
        }

        if ($final['status'] !== $curlStatus) {
            $collector->abort();

            throw new InvalidResponseException(sprintf(
                'Статус ответа от %s неоднозначен: в заголовках %d, cURL сообщил %d (статусы блоков: %s). Ответ отклонён.',
                Url::safe($url),
                $final['status'],
                $curlStatus,
                $collector->statusTrail(),
            ));
        }

        $sink = $collector->commit();

        if ($collector->abortReason !== null) {
            throw new HttpClientException('Не удалось сохранить тело ответа: ' . $collector->abortReason);
        }

        $stats = curl_getinfo($handle);
        unset($stats['certinfo']);

        return [
            'status' => $final['status'],
            'reason' => $final['reason'],
            'version' => $final['version'],
            'headers' => $final['headers'],
            'body' => $collector->body(),
            'stats' => $stats,
            'sink' => $sink,
        ];
    }

    /**
     * @return array<int, mixed>
     */
    private function buildOptions(
        string $method,
        string $url,
        Headers $headers,
        string|MultipartBody|null $body,
        ?array $auth,
        ?float $remaining,
        array $options,
        ResponseCollector $collector,
    ): array {
        $base = [
            CURLOPT_URL => $url,
            CURLOPT_NOSIGNAL => true,
        ];

        # --- Метод и тело ---
        if ($method === 'HEAD') {
            $base[CURLOPT_NOBODY] = true;
        } elseif ($method === 'GET' && $body === null) {
            $base[CURLOPT_HTTPGET] = true;
        } elseif ($method === 'POST') {
            $base[CURLOPT_POST] = true;
            $base[CURLOPT_POSTFIELDS] = $this->postFields($body ?? '');
        } else {
            $base[CURLOPT_CUSTOMREQUEST] = $method;

            if ($body !== null) {
                $base[CURLOPT_POSTFIELDS] = $this->postFields($body);
            } elseif (in_array($method, ['PUT', 'PATCH'], true)) {
                $base[CURLOPT_POSTFIELDS] = '';
            }
        }

        # --- Заголовки ---
        $lines = $headers->lines();

        if (!$headers->has('Expect')) {
            # Без этого cURL на больших телах ждёт «100 Continue», и ответ становится длиннее и запутаннее.
            $lines[] = 'Expect:';
        }

        $base[CURLOPT_HTTPHEADER] = $lines;

        # Сжатие: если Accept-Encoding задал пользователь, тело отдаётся как пришло, без распаковки.
        if (($options['decode_content'] ?? true) && !$headers->has('Accept-Encoding')) {
            $base[CURLOPT_ENCODING] = '';
        }

        # --- Время ---
        $connectTimeout = (float) ($options['connect_timeout'] ?? 0);

        if ($connectTimeout > 0) {
            $base[CURLOPT_CONNECTTIMEOUT_MS] = max(1, (int) round($connectTimeout * 1000));
        }

        if ($remaining !== null) {
            $base[CURLOPT_TIMEOUT_MS] = max(1, (int) round($remaining * 1000));
        }

        # --- TLS ---
        $verify = $options['verify'] ?? true;

        $base[CURLOPT_SSL_VERIFYPEER] = $verify !== false;
        $base[CURLOPT_SSL_VERIFYHOST] = $verify !== false ? 2 : 0;

        if (is_string($verify)) {
            $base[CURLOPT_CAINFO] = $verify;
        }

        foreach (['cert' => [CURLOPT_SSLCERT, CURLOPT_SSLCERTPASSWD], 'ssl_key' => [CURLOPT_SSLKEY, CURLOPT_KEYPASSWD]] as $key => [$file, $password]) {
            if (isset($options[$key])) {
                $value = (array) $options[$key];
                $base[$file] = (string) $value[0];

                if (isset($value[1])) {
                    $base[$password] = (string) $value[1];
                }
            }
        }

        # --- Прокси, версия HTTP, авторизация ---
        if (($options['proxy'] ?? null) === false) {
            # Пустая строка отключает и прокси из переменных окружения (http_proxy, https_proxy).
            $base[CURLOPT_PROXY] = '';
        } elseif (!empty($options['proxy'])) {
            $base[CURLOPT_PROXY] = (string) $options['proxy'];
        }

        $version = match ((string) ($options['http_version'] ?? '')) {
            '1.0' => CURL_HTTP_VERSION_1_0,
            '1.1' => CURL_HTTP_VERSION_1_1,
            '2', '2.0' => defined('CURL_HTTP_VERSION_2TLS') ? CURL_HTTP_VERSION_2TLS : CURL_HTTP_VERSION_NONE,
            default => null,
        };

        if ($version !== null) {
            $base[CURLOPT_HTTP_VERSION] = $version;
        }

        if ($auth !== null && ($auth[0] ?? null) === 'digest') {
            $base[CURLOPT_HTTPAUTH] = CURLAUTH_DIGEST;
            $base[CURLOPT_USERPWD] = ($auth[1] ?? '') . ':' . ($auth[2] ?? '');
        }

        # Пользовательские CURLOPT_* применяются до защитного набора ниже и переопределить его не могут.
        $extra = is_array($options['curl'] ?? null) ? $options['curl'] : [];

        $protected = [
            CURLOPT_FAILONERROR => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_HEADER => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_HEADERFUNCTION => static fn (CurlHandle $ch, string $line): int => $collector->onHeader($line),
            CURLOPT_WRITEFUNCTION => static fn (CurlHandle $ch, string $data): int => $collector->onWrite($data),
        ];

        if (defined('CURLOPT_SUPPRESS_CONNECT_HEADERS')) {
            # Ответ прокси на CONNECT («200 Connection established») не должен попадать в заголовки ответа.
            $protected[CURLOPT_SUPPRESS_CONNECT_HEADERS] = true;
        }

        return array_replace($base, $extra, $protected);
    }

    private function postFields(string|MultipartBody $body): string|array
    {
        return $body instanceof MultipartBody ? $body->toCurlFields() : $body;
    }

    /**
     * Метод, тело и заголовки следующего запроса по правилам RFC 9110 (как у curl и браузеров):
     * 303 всегда превращается в GET (кроме HEAD), 301/302 меняют только POST на GET, 307/308 не меняют ничего.
     *
     * @return array{0: string, 1: string|MultipartBody|null, 2: Headers}
     */
    private function rewriteForRedirect(int $status, string $method, string|MultipartBody|null $body, Headers $headers): array
    {
        $toGet = match ($status) {
            303 => $method !== 'GET' && $method !== 'HEAD',
            301, 302 => $method === 'POST',
            default => false,
        };

        if (!$toGet) {
            return [$method, $body, $headers];
        }

        return ['GET', null, $headers->without(...self::BODY_HEADERS)];
    }

    private function failure(CurlHandle $handle, int $errno, string $url, ResponseCollector $collector): HttpClientException
    {
        if ($collector->malformed) {
            return new InvalidResponseException($collector->abortReason . ' (' . Url::safe($url) . ')');
        }

        if ($collector->abortReason !== null) {
            return new HttpClientException('Обмен прерван клиентом: ' . $collector->abortReason . ' (' . Url::safe($url) . ')');
        }

        $message = sprintf('cURL error %d: %s (%s)', $errno, curl_error($handle) ?: curl_strerror($errno), Url::safe($url));

        return $errno === 28
            ? new TimeoutException($message, $errno, $url)
            : new ConnectionException($message, $errno, $url);
    }
}
