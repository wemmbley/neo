<?php

declare(strict_types=1);

namespace Neo\Network\Http\Client\Exceptions;

/**
 * Ответ нельзя разобрать однозначно: например, статус из статус-строки не совпал со статусом,
 * который сообщил сам cURL, или статус-строки не было вовсе.
 *
 * Клиент в таких случаях не угадывает, а падает: молча вернуть «похожий на правду» статус хуже, чем ошибка.
 */
final class InvalidResponseException extends HttpClientException {}
