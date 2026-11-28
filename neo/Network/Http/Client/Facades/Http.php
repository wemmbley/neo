<?php

declare(strict_types=1);

namespace Neo\Network\Http\Client\Facades;

use Closure;
use Neo\Foundation\Kernel\Facade;
use Neo\Foundation\Kernel\FacadeOf;
use Neo\Network\Http\Client\Factory;
use Neo\Network\Http\Client\PendingRequest;
use Neo\Network\Http\Client\Response;
use Neo\Network\Http\Client\Testing\FakeResponse;
use Neo\Network\Http\Client\Testing\ResponseSequence;

/**
 * Запросы:
 * @method static Response get(string $url, array|string|null $query = null)
 * @method static Response head(string $url, array|string|null $query = null)
 * @method static Response post(string $url, array|string|null $data = null)
 * @method static Response put(string $url, array|string|null $data = null)
 * @method static Response patch(string $url, array|string|null $data = null)
 * @method static Response delete(string $url, array|string|null $data = null)
 * @method static Response send(string $method, string $url, array|string|null $data = null)
 * @method static array pool(array $requests)
 *
 * Настройка (возвращает PendingRequest):
 * @method static PendingRequest baseUrl(string $url)
 * @method static PendingRequest withHeaders(array $headers)
 * @method static PendingRequest withHeader(string $name, string|int $value)
 * @method static PendingRequest accept(string $contentType)
 * @method static PendingRequest acceptJson()
 * @method static PendingRequest contentType(string $contentType)
 * @method static PendingRequest withToken(string $token, string $type = 'Bearer')
 * @method static PendingRequest withBasicAuth(string $username, string $password)
 * @method static PendingRequest withDigestAuth(string $username, string $password)
 * @method static PendingRequest withUserAgent(string $userAgent)
 * @method static PendingRequest withCookies(array $cookies)
 * @method static PendingRequest withQueryParameters(array $query)
 * @method static PendingRequest asJson()
 * @method static PendingRequest asForm()
 * @method static PendingRequest asMultipart()
 * @method static PendingRequest withBody(string $content, string $contentType = 'application/json')
 * @method static PendingRequest attach(string $name, string $contents, ?string $filename = null, ?string $mime = null)
 * @method static PendingRequest attachFile(string $name, string $path, ?string $filename = null, ?string $mime = null)
 * @method static PendingRequest timeout(float|int $seconds)
 * @method static PendingRequest connectTimeout(float|int $seconds)
 * @method static PendingRequest maxRedirects(int $max)
 * @method static PendingRequest withoutRedirecting()
 * @method static PendingRequest withoutVerifying()
 * @method static PendingRequest withProxy(string $proxy)
 * @method static PendingRequest withoutProxy()
 * @method static PendingRequest sink(string $path)
 * @method static PendingRequest maxResponseSize(?int $bytes)
 * @method static PendingRequest retry(int $times, int|Closure $sleepMilliseconds = 0, ?Closure $when = null, bool $throw = true)
 * @method static PendingRequest throw(?Closure $callback = null)
 * @method static PendingRequest throwIf(bool|Closure $condition, ?Closure $callback = null)
 * @method static PendingRequest beforeSending(Closure $callback)
 * @method static PendingRequest afterReceiving(Closure $callback)
 *
 * Тесты:
 * @method static Factory fake(array|Closure|null $stubs = null)
 * @method static Factory stopFaking()
 * @method static FakeResponse response(array|string|null $body = '', int $status = 200, array $headers = [])
 * @method static ResponseSequence sequence()
 * @method static Factory preventStrayRequests(bool $prevent = true)
 * @method static array recorded(?Closure $filter = null)
 * @method static void assertSent(?Closure $callback = null)
 * @method static void assertNotSent(?Closure $callback = null)
 * @method static void assertNothingSent()
 * @method static void assertSentCount(int $count)
 *
 * @see Factory
 * @see PendingRequest
 */
#[FacadeOf(Factory::class)]
class Http extends Facade {}
