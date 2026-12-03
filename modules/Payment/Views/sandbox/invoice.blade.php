<!doctype html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Neo Sandbox — оплата</title>
@verbatim
    <style>
        :root {
            color-scheme: light dark;
            --bg: #eef2f7;
            --bg-accent: #dfe8f5;
            --card: #ffffff;
            --text: #1f2933;
            --muted: #697586;
            --line: #e3e8ef;
            --primary: #2d7ff9;
            --primary-hover: #1f6ee6;
            --ok: #12805c;
            --ok-bg: #e3f6ee;
            --bad: #c0392b;
            --bad-bg: #fdecea;
            --info: #8a6100;
            --info-bg: #fff4d6;
        }
        @media (prefers-color-scheme: dark) {
            :root {
                --bg: #11161d;
                --bg-accent: #1b2735;
                --card: #1a222c;
                --text: #e6ebf1;
                --muted: #93a0b1;
                --line: #2a3441;
                --ok: #4cc9a0;
                --ok-bg: #12332a;
                --bad: #ff8b7d;
                --bad-bg: #3b1d1a;
                --info: #f2c35b;
                --info-bg: #372b0e;
            }
        }
        * { box-sizing: border-box; }
        html, body { margin: 0; min-height: 100%; }
        body {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            padding: 24px 16px;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            color: var(--text);
            background: radial-gradient(900px 480px at 50% -10%, var(--bg-accent) 0%, var(--bg) 70%);
            -webkit-font-smoothing: antialiased;
        }
        .wrap { width: 100%; max-width: 420px; }
        .brand { display: flex; align-items: center; justify-content: space-between; margin-bottom: 14px; }
        .brand b { display: flex; align-items: center; gap: 10px; font-size: 15px; letter-spacing: .02em; }
        .logo {
            display: inline-flex; align-items: center; justify-content: center;
            width: 34px; height: 34px; border-radius: 10px;
            background: var(--primary); color: #fff; font-weight: 700;
        }
        .badge {
            padding: 3px 9px; border-radius: 999px; font-size: 11px; font-weight: 700;
            letter-spacing: .06em; text-transform: uppercase;
            color: var(--info); background: var(--info-bg);
        }
        .card {
            background: var(--card); border: 1px solid var(--line); border-radius: 16px;
            padding: 28px 24px 24px; box-shadow: 0 18px 40px rgba(15, 30, 60, .12);
        }
        .label { margin: 0 0 4px; font-size: 13px; color: var(--muted); }
        .amount { margin: 0; font-size: 38px; font-weight: 700; letter-spacing: -.02em; line-height: 1.1; }
        .amount small { font-size: 18px; font-weight: 600; color: var(--muted); margin-left: 4px; }
        .desc { margin: 10px 0 0; font-size: 15px; color: var(--text); word-break: break-word; }
        dl { margin: 22px 0 0; padding: 14px 0 0; border-top: 1px solid var(--line); font-size: 13px; }
        dl div { display: flex; justify-content: space-between; gap: 16px; padding: 5px 0; }
        dt { color: var(--muted); flex: none; }
        dd { margin: 0; text-align: right; word-break: break-all; font-variant-numeric: tabular-nums; }
        .actions { display: flex; flex-direction: column; gap: 10px; margin-top: 24px; }
        .btn {
            display: block; width: 100%; padding: 14px 16px; border: 0; border-radius: 10px;
            font: inherit; font-size: 16px; font-weight: 600; text-align: center; text-decoration: none;
            cursor: pointer; transition: background .15s, transform .05s;
        }
        .btn:active { transform: translateY(1px); }
        .btn-primary { color: #fff; background: var(--primary); }
        .btn-primary:hover { background: var(--primary-hover); }
        .btn-ghost { color: var(--muted); background: transparent; border: 1px solid var(--line); }
        .btn-ghost:hover { color: var(--text); border-color: var(--muted); }
        .result { display: flex; align-items: center; gap: 12px; margin-top: 22px; padding: 14px; border-radius: 12px; }
        .result svg { flex: none; width: 28px; height: 28px; }
        .result strong { display: block; font-size: 15px; }
        .result span { font-size: 13px; opacity: .85; }
        .result.ok { color: var(--ok); background: var(--ok-bg); }
        .result.bad { color: var(--bad); background: var(--bad-bg); }
        .result.info { color: var(--info); background: var(--info-bg); }
        .hook { margin: 14px 2px 0; font-size: 12px; color: var(--muted); }
        .hook.bad { color: var(--bad); }
        .note { margin: 16px 4px 0; font-size: 12px; line-height: 1.5; color: var(--muted); text-align: center; }
    </style>
@endverbatim
</head>
<body>
<div class="wrap">
    <div class="brand">
        <b><span class="logo">N</span> Neo Pay</b>
        <span class="badge">Sandbox</span>
    </div>

    @if($invoice === null)
        <div class="card">
            <p class="label">Платёж не найден</p>
            <p class="desc">В песочнице нет платежа <code>{{ $id }}</code>.</p>
            <p class="note" style="text-align:left">Платежи хранятся в памяти сервера и пропадают после его перезапуска. Создайте платёж заново.</p>
        </div>
    @else
        <div class="card">
            <p class="label">Сумма к оплате</p>
            <p class="amount">{{ $amount }}<small>{{ $invoice->currency }}</small></p>
            @if($invoice->description)
                <p class="desc">{{ $invoice->description }}</p>
            @endif

            @if($isOpen)
                <div class="actions">
                    <form method="POST" action="{{ $payAction }}">
                        <button type="submit" class="btn btn-primary">Оплатить {{ $amount }} {{ $invoice->currency }}</button>
                    </form>
                    <form method="POST" action="{{ $declineAction }}">
                        <button type="submit" class="btn btn-ghost">Отклонить платёж</button>
                    </form>
                </div>
            @elseif($status === 'succeeded')
                <div class="result ok">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M7.5 12.5l3 3 6-6.5"/></svg>
                    <div><strong>Оплата прошла успешно</strong><span>Тестовый платёж, деньги не списывались</span></div>
                </div>
            @elseif($status === 'refunded')
                <div class="result info">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M8 12h8M11 8l-3 4 3 4"/></svg>
                    <div><strong>Платёж возвращён</strong><span>Возвращено {{ $refunded }} {{ $invoice->currency }}</span></div>
                </div>
            @elseif($status === 'expired')
                <div class="result info">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 7v5l3 2"/></svg>
                    <div><strong>Срок оплаты истёк</strong><span>Создайте новый платёж</span></div>
                </div>
            @else
                <div class="result bad">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9 9l6 6M15 9l-6 6"/></svg>
                    <div><strong>Оплата отклонена</strong><span>{{ $invoice->failureReason ?? 'без указания причины' }}</span></div>
                </div>
            @endif

            @if(!$isOpen && $invoice->redirectUrl)
                <div class="actions">
                    <a class="btn btn-primary" href="{{ $invoice->redirectUrl }}">Вернуться в магазин</a>
                </div>
            @endif

            <dl>
                <div><dt>Платёж</dt><dd>{{ $invoice->id }}</dd></div>
                @if($invoice->reference)
                    <div><dt>Референс</dt><dd>{{ $invoice->reference }}</dd></div>
                @endif
                <div><dt>Статус</dt><dd>{{ $status }}</dd></div>
                @if($refunded && $status === 'succeeded')
                    <div><dt>Возвращено</dt><dd>{{ $refunded }} {{ $invoice->currency }}</dd></div>
                @endif
            </dl>
        </div>

        @if($hasWebhook && !$isOpen)
            @if($delivery === null)
                <p class="hook">Webhook: отправляется…</p>
            @elseif($delivery['error'])
                <p class="hook bad">Webhook не доставлен: {{ $delivery['error'] }}</p>
            @else
                <p class="hook">Webhook доставлен, ответ приложения HTTP {{ $delivery['status'] }}</p>
            @endif
        @endif
    @endif

    <p class="note">Тестовая страница оплаты Neo. Доступна только при APP_DEBUG=true, реальные платежи не проводит.</p>
</div>
</body>
</html>
