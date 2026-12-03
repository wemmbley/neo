# Payment

Универсальный контракт приёма платежей для модулей Neo. Модуль не знает, за что платят: блог (membership),
магазин (цифровой или физический товар) или что-то третье передают ему `PaymentRequest` и получают
нормализованный `PaymentResult`. Привязывать результат к своей сущности (заказу, подписке) — задача вызывающего модуля.

Вместе с драйверами модуль приносит **песочницу**: локальный HTTP-сервер со своей страницей оплаты, чтобы
тестировать покупки до того, как открыт ФОП, и переключиться на боевой драйвер одной строкой в `.env`.

## Подключение

В `app/Config/App.php`, после провайдеров Http, HttpClient, Events и View:

```php
\Modules\Payment\PaymentServiceProvider::class,
```

Значения по умолчанию лежат в `modules/Payment/config.php`; переопределять можно через `.env` или `app/Config/Payment.php`.

## Драйверы

| Ключ      | Провайдер            | Состояние |
|-----------|----------------------|-----------|
| `sandbox` | локальная песочница  | pay, status, refund, webhook |
| `mono`    | Monobank acquiring   | pay, status, refund, webhook (ECDSA-подпись) |
| `nova`    | NovaPay              | заглушка  |
| `w4p`     | WayForPay            | заглушка  |
| `fondy`   | Fondy                | заглушка  |

Свой драйвер: реализуйте `Contracts\PaymentDriverContract` и зарегистрируйте
`kernel(PaymentManager::class)->extend('liqpay', fn (array $config) => new LiqPayDriver($config))`.
Его конфиг берётся из `payment.liqpay`.

## .env

```dotenv
PAYMENT_DRIVER=sandbox          # mono | nova | w4p | fondy | sandbox
PAYMENT_CURRENCY=UAH
PAYMENT_REDIRECT_URL=http://localhost:8000/payment/complete
PAYMENT_WEBHOOK_URL=http://localhost:8000/payment/webhook/sandbox   # /payment/webhook/{драйвер}

# Боевой драйвер (читает только он, песочница этих значений не видит)
PAYMENT_URL=                    # пусто = https://api.monobank.ua
PAYMENT_TOKEN=                  # X-Token из кабинета Monobank
PAYMENT_TIMEOUT=15

# Песочница
PAYMENT_FAKE_SERVER_HOST=127.0.0.1
PAYMENT_FAKE_SERVER_PORT=9953
PAYMENT_SANDBOX_URL=http://127.0.0.1:9953
PAYMENT_SANDBOX_SECRET=neo-sandbox   # ключ подписи вебхуков песочницы
```

`PAYMENT_URL` и `PAYMENT_TOKEN` не должны указывать на песочницу: боевой драйвер ходит на реальный API.

## Использование

Суммы — целые числа в минимальных единицах валюты (для UAH — копейки).

```php
use Modules\Payment\Facades\Payment;

$request = Payment::make(90000, ['description' => 'Membership', 'reference' => 'membership-42']);

$result = Payment::pay($request);            // драйвер из PAYMENT_DRIVER
// $result->paymentUrl — куда отправить покупателя, $result->paymentId — сохраните у себя

Payment::pay($request, 'mono');              // явный драйвер
Payment::driver('mono')->pay($request);      // то же

$state = Payment::status($result->paymentId);   // $state->status, ->isPaid(), ->finalAmount
Payment::refund($result->paymentId);            // полный возврат
Payment::refund($result->paymentId, 25000);     // частичный
```

`PaymentResult::$status` — enum `PaymentStatus`: `Pending`, `Hold`, `Succeeded`, `Failed`, `Refunded`, `Expired`.
Все статусы провайдера сводятся к нему, поэтому бизнес-код от провайдера не зависит. Для `refund()` значения читаются так:
`Pending` — возврат в обработке, `Refunded` — выполнен, `Failed` — отклонён.

Возврат пользователя на `redirectUrl` не означает оплату. Источник истины — проверенный вебхук или `Payment::status()`.

## Вебхуки и события

Модуль сам принимает уведомления: `POST /payment/webhook/{драйвер}` (путь меняется через `PAYMENT_WEBHOOK_PATH`).
Маршрут без сессии и CSRF; подлинность проверяет драйвер:

- `mono` — подпись `X-Sign` (ECDSA SHA-256) по публичному ключу из `/api/merchant/pubkey`. Ключ кэшируется, при неверной
  подписи перечитывается не чаще раза в минуту.
- `sandbox` — `X-Sign` = base64(HMAC-SHA256(тело, `PAYMENT_SANDBOX_SECRET`)).

Ответы: `200` принято, `403` подпись неверна, `404` нет такого драйвера. Остальные ошибки дают `500`, и провайдер повторит отправку.

События (`Dispatcher`), слушатели получают только проверенные данные:

| Событие            | Аргументы                      | Когда |
|--------------------|--------------------------------|-------|
| `payment.created`  | `PaymentRequest, PaymentResult`| платёж создан у провайдера |
| `payment.webhook`  | `PaymentResult`                | пришёл проверенный вебхук |
| `payment.finished` | `PaymentResult`                | то же, но статус финальный |

```php
kernel(Dispatcher::class)->listen('payment.finished', function (PaymentResult $payment) {
    if ($payment->isPaid()) { /* найти заказ по $payment->reference и выдать товар */ }
});
```

Вебхуки приходят повторно и не по порядку. Делайте обработчик идемпотентным и сравнивайте `$payment->modifiedAt`.

## Песочница

```bash
php cli serve:payment-sandbox                       # PAYMENT_FAKE_SERVER_HOST:PORT
php cli serve:payment-sandbox --host=0.0.0.0 --port=9953
```

Работает **только при `APP_DEBUG=true`**: команда не запустится, а `SandboxDriver` откажется платить. Платежи хранятся в памяти
процесса и пропадают при перезапуске.

Поток как у настоящего банка: `Payment::pay()` создаёт платёж → покупателя отправляют на `paymentUrl`
(`/payment/sandbox/invoice/{id}`) → на странице кнопки **«Оплатить»** и **«Отклонить платёж»** → песочница шлёт подписанный
вебхук на `webhook_url` и показывает на странице, доставлен ли он. Отправка вебхука не блокирует сервер, поэтому обработчик
может сам вызвать `Payment::status()`.

HTTP API песочницы (его использует `SandboxDriver`): `GET /health`, `POST /api/payments`, `GET /api/payments/{id}`,
`POST /api/payments/{id}/refund`.

### Сценарии: желаемый ответ сервера

Нужный результат передаётся в `metadata['sandbox']`, и им можно задать вплоть до конкретных чисел:

```php
$request = Payment::make(12500, ['metadata' => ['sandbox' => [
    'status'     => 'declined',            // платёж сразу создаётся с этим статусом и уходит вебхук
    'failure_reason' => 'insufficient_funds',
    'payment_id' => 'test-001',            // свой идентификатор
    'fields'     => ['amount' => 1],       // любые поля стандартного ответа
]]]);
```

| Ключ          | Что делает |
|---------------|-----------|
| `status`      | статус создаваемого платежа: `succeeded`, `declined`, `pending`, `hold`, `expired`… Не `pending` — платёж закрывается сразу, вебхук уходит без кликов по странице |
| `failure_reason` | причина отказа для `status: declined` |
| `payment_id`  | свой идентификатор |
| `payment_url` | своя ссылка в ответе на создание |
| `fields`      | любые поля стандартного ответа; состояние платежа при этом остаётся настоящим |
| `http_status` | HTTP-код ответа; `>= 400` — «банк упал»: платёж не создаётся, драйвер бросает `PaymentException` |
| `response`    | тело ответа целиком вместо стандартного |

### Граница sandbox / live

Сценарий принадлежит только `SandboxDriver` и уходит только на `payment.sandbox.url`. `MonoDriver` собирает тело
запроса заново из белого списка полей API (`amount`, `ccy`, `merchantPaymInfo`, `redirectUrl`, `webHookUrl`) и никогда
не сериализует `metadata`, поэтому желаемый ответ не может улететь в боевой API (проверено тестом). Обратно, у песочницы нет
ни адресов, ни токенов банков.

## Тесты

```bash
php cli test modules/Payment
```

## Ограничения

- Mono: нет холда (`finalize`), отмены неоплаченного инвойса и корзины (`basketOrder`).
- NovaPay, WayForPay и Fondy — заглушки (`PaymentException`).
- Песочница: статус `expired` только через сценарий, срока жизни у платежей нет; одно приложение-получатель вебхуков на платёж.
