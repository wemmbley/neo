<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title>{{ $exception['class'] }} — Neo</title>
    <script>window.Quas = { AutoDarkMode: true };</script>
    <script src="{{ resource('JS/Quas.js') }}"></script>
    <script src="{{ resource('JS/wex.min.js') }}"></script>
    <script src="{{ resource('JS/wex-code.min.js') }}"></script>
    <style>
        :root { color-scheme: light dark; --neo-bg:#f5f6fa; --neo-panel:#fff; --neo-border:#e2e5ed; --neo-text:#202331; --neo-muted:#73798b; --neo-accent:#7557e8; --neo-danger:#d94b62; }
        html.dark { --neo-bg:#0d0e14; --neo-panel:#151720; --neo-border:#292c39; --neo-text:#ececf4; --neo-muted:#9297aa; --neo-accent:#a18aff; --neo-danger:#ff7187; }
        * { box-sizing:border-box }
        body { margin:0; min-height:100vh; background:var(--neo-bg); color:var(--neo-text); font:14px/1.55 Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif }
        .shell { width:min(1120px,calc(100% - 40px)); margin:0 auto; padding:42px 0 80px }
        .brand { display:flex; align-items:center; gap:10px; margin-bottom:30px; color:var(--neo-muted); font-size:12px; font-weight:700; letter-spacing:.16em; text-transform:uppercase }
        .brand-mark { display:grid; place-items:center; width:28px; height:28px; border:1px solid var(--neo-border); border-radius:9px; color:var(--neo-accent); font-size:15px; letter-spacing:0 }
        .hero { padding:30px 32px; border:1px solid var(--neo-border); border-radius:18px; background:var(--neo-panel); box-shadow:0 12px 40px #1118270a }
        .eyebrow { margin:0 0 10px; color:var(--neo-danger); font-size:11px; font-weight:800; letter-spacing:.13em; text-transform:uppercase }
        h1 { margin:0; font-size:clamp(22px,4vw,34px); line-height:1.2; letter-spacing:-.035em; overflow-wrap:anywhere }
        .message { margin:17px 0 0; color:var(--neo-muted); font-size:15px; white-space:pre-wrap; overflow-wrap:anywhere }
        .meta { display:flex; flex-wrap:wrap; gap:8px 18px; margin-top:24px; padding-top:19px; border-top:1px solid var(--neo-border); color:var(--neo-muted); font:12px/1.5 ui-monospace,SFMono-Regular,Consolas,monospace; overflow-wrap:anywhere }
        .meta strong { color:var(--neo-text); font-weight:600 }
        .section-head { display:flex; align-items:end; justify-content:space-between; gap:16px; margin:38px 2px 14px }
        h2 { margin:0; font-size:17px; letter-spacing:-.02em }
        .count { color:var(--neo-muted); font-size:12px }
        .stack { display:grid; gap:10px }
        .frame { overflow:hidden; border:1px solid var(--neo-border); border-radius:13px; background:var(--neo-panel) }
        .frame-head { display:flex; align-items:center; gap:12px; padding:14px 16px; min-width:0 }
        .frame-index { flex:none; display:grid; place-items:center; width:28px; height:28px; border-radius:8px; background:color-mix(in srgb,var(--neo-accent) 12%,transparent); color:var(--neo-accent); font:700 11px ui-monospace,monospace }
        .frame-info { flex:1; min-width:0 }
        .frame-title { display:block; font-weight:650; overflow-wrap:anywhere }
        .frame-path { display:block; margin-top:2px; color:var(--neo-muted); font:11px/1.5 ui-monospace,SFMono-Regular,Consolas,monospace; overflow-wrap:anywhere }
        .frame-tag { flex:none; color:var(--neo-muted); font-size:10px; font-weight:750; letter-spacing:.1em; text-transform:uppercase }
        .frame-tag.origin { color:var(--neo-danger) }
        .frame-code { margin:0; border-top:1px solid var(--neo-border); border-radius:0; background:transparent!important }
        .frame-code .tl { border-radius:0; max-height:520px }
        .empty-source { padding:14px 17px; border-top:1px solid var(--neo-border); color:var(--neo-muted); font-size:12px }
        .footer { margin-top:28px; color:var(--neo-muted); text-align:center; font-size:11px; letter-spacing:.04em }
        @media(max-width:640px) { .shell{width:min(100% - 24px,1120px);padding-top:22px}.hero{padding:22px 19px}.frame-head{padding:12px}.frame-tag{display:none}.section-head{margin-top:28px} }
    </style>
</head>
<body>
@verbatim
<template id="app">
    <main class="shell">
        <div class="brand"><span class="brand-mark">N</span> Neo / Diagnostic</div>
        <section class="hero">
            <p class="eyebrow">Application exception</p>
            <h1>{{ exception.class }}</h1>
            <p class="message">{{ exception.message }}</p>
            <div class="meta">
                <span><strong>Location</strong> <span>{{ exception.file }}</span></span>
                <span><strong>Line</strong> <span>{{ exception.line }}</span></span>
            </div>
        </section>
        <div class="section-head">
            <h2>Execution trace</h2>
            <span class="count"><span>{{ exception.frame_count }}</span> frames · complete trace</span>
        </div>
        <section class="stack">
            <article class="frame" w-for="frame,index in exception.frames traceby frame.id">
                <header class="frame-head">
                    <span class="frame-index">{{ index + 1 }}</span>
                    <div class="frame-info">
                        <span class="frame-title">{{ frame.title }}</span>
                        <span class="frame-path"><span>{{ frame.file }}</span><span> : </span><span>{{ frame.line }}</span></span>
                        <span class="frame-path" w-if="frame.context">{{ frame.context }}</span>
                    </div>
                    <span class="frame-tag" w-class="{ 'origin': frame.kind === 'origin' || frame.kind === 'previous' }">{{ frame.kind }}</span>
                </header>
                <pre class="frame-code" w-if="frame.has_source" w-code="{ lang: 'php', code: frame.code, title: frame.file, numbers: true, start: frame.start }"></pre>
                <div class="empty-source" w-if="!frame.has_source">Source is unavailable for this frame (internal call or unreadable file).</div>
            </article>
        </section>
        <div class="footer">NEO DIAGNOSTIC · DEBUG MODE</div>
    </main>
</template>
@endverbatim
<script>
    WexCode.install(Wex);
    const exception = {!! json_encode($exception, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) !!};
    $('#app').state({ exception }).mount();
</script>
</body>
</html>
