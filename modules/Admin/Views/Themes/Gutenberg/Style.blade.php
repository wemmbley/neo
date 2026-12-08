{{-- Тема Gutenberg: навигация и палитра как в админке WordPress. Переменные ниже меняют размеры, остальное правится правилами. --}}
<style>
    :root { --gb-tb-h: 32px; --gb-side-w: 160px; --gb-folded-w: 36px; --gb-dark: #1d2327; --gb-dark2: #2c3338; --gb-text: #f0f0f1; --gb-muted: rgba(240, 246, 252, .7); --gb-hover: #72aee6; --gb-accent: #2271b1; --gb-accent-h: #135e96 }
    body[data-admin-theme="gutenberg"] { background: #f0f0f1; color: #1d2327; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif; font-size: 13px }
    body[data-admin-theme="gutenberg"] .admin-main { padding-top: calc(var(--gb-tb-h) + 1.25rem) }
    @media (min-width: 768px) {
        body[data-admin-theme="gutenberg"] .admin-main { margin-left: var(--gb-side-w); transition: margin-left .15s }
        body[data-admin-theme="gutenberg"].admin-folded .admin-main { margin-left: var(--gb-folded-w) }
    }

    /* Верхняя панель */
    .gb-bar { position: fixed; inset: 0 0 auto 0; z-index: 40; height: var(--gb-tb-h); display: flex; align-items: stretch; justify-content: space-between; background: var(--gb-dark); color: var(--gb-text); font-size: 13px; line-height: var(--gb-tb-h) }
    .gb-bar-side { display: flex; align-items: stretch; min-width: 0 }
    .gb-bar a, .gb-bar summary, .gb-bar button.gb-item { display: inline-flex; align-items: center; gap: .4rem; padding: 0 .6rem; height: var(--gb-tb-h); color: var(--gb-text); background: transparent; border: 0; white-space: nowrap; cursor: pointer; list-style: none; text-decoration: none }
    .gb-bar summary::-webkit-details-marker { display: none }
    .gb-bar a:hover, .gb-bar summary:hover, .gb-bar button.gb-item:hover, .gb-bar details[open] > summary, .gb-bar .admin-tb-link:hover { background: #2c3338; color: var(--gb-hover) }
    .gb-bar .admin-tb-link { height: var(--gb-tb-h); padding: 0 .6rem; border-radius: 0; color: var(--gb-text) }
    .gb-bar i { font-size: 14px }
    .gb-logo { padding: 0 .75rem !important; font-size: 16px }
    .gb-logo b { display: inline-flex; width: 20px; height: 20px; align-items: center; justify-content: center; border-radius: 3px; background: var(--gb-accent); color: #fff; font-size: 12px }
    .gb-drop { position: absolute; left: 0; top: 100%; min-width: 11rem; background: var(--gb-dark2); padding: .25rem 0; box-shadow: 0 3px 5px rgba(0, 0, 0, .2); line-height: 1.4 }
    .gb-drop.gb-right { left: auto; right: 0 }
    .gb-drop a, .gb-drop button { display: flex !important; width: 100%; height: auto !important; padding: .45rem .9rem !important; text-align: left; color: var(--gb-muted) !important }
    .gb-drop a:hover, .gb-drop button:hover { background: transparent !important; color: var(--gb-hover) !important }
    .gb-bar .admin-dd > ul { top: 100%; margin-top: 0; border: 0; border-radius: 0; background: var(--gb-dark2); box-shadow: 0 3px 5px rgba(0, 0, 0, .2); line-height: 1.4 }
    .gb-bar .admin-dd > ul button { color: var(--gb-muted); background: transparent }
    .gb-bar .admin-dd > ul button:hover { background: transparent; color: var(--gb-hover) }

    /* Боковое меню */
    .gb-side { position: fixed; top: var(--gb-tb-h); bottom: 0; left: 0; z-index: 30; width: var(--gb-side-w); background: var(--gb-dark); overflow-y: auto; overflow-x: hidden; padding: 12px 0 44px; transition: width .15s }
    @media (max-width: 767px) { .gb-side { display: none } }
    .gb-side ul { margin: 0; padding: 0; list-style: none }
    .gb-sec { margin: 0 0 6px; padding: 6px 12px 2px; font-size: 11px; letter-spacing: .06em; text-transform: uppercase; color: #8c8f94; white-space: nowrap }
    .gb-sep { height: 1px; margin: 6px 0; background: rgba(255, 255, 255, .08) }
    .gb-link, .gb-group > summary { position: relative; display: flex; align-items: center; gap: 8px; padding: 7px 8px 7px 10px; min-height: 34px; color: var(--gb-text); text-decoration: none; font-size: 14px; line-height: 1.3; cursor: pointer; list-style: none }
    .gb-group > summary::-webkit-details-marker { display: none }
    .gb-link:hover, .gb-group > summary:hover { color: var(--gb-hover); background: transparent }
    .gb-label { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap }
    .gb-side .gb-link, .gb-side .gb-group > summary { font-size: 13px }
    .gb-ico { flex: none; width: 20px; text-align: center; font-size: 15px; opacity: .85 }
    .gb-link.is-active, .gb-group.is-active > summary { background: var(--gb-accent); color: #fff }
    .gb-link.is-active:after, .gb-group[open].is-active > summary:after { content: ""; position: absolute; right: 0; top: 50%; margin-top: -8px; border: 8px solid transparent; border-right-color: #f0f0f1 }
    .gb-group[open] > summary { background: var(--gb-dark2); color: #fff }
    .gb-group[open].is-active > summary { background: var(--gb-accent) }
    .gb-sub { background: var(--gb-dark2); padding: 6px 0 8px }
    .gb-sub .gb-link, .gb-sub .gb-group > summary { min-height: 0; padding: 4px 8px 4px 38px; font-size: 13px; color: var(--gb-muted); background: transparent }
    .gb-sub .gb-link:hover, .gb-sub .gb-group > summary:hover { color: var(--gb-hover) }
    .gb-sub .gb-link.is-active { background: transparent; color: #fff; font-weight: 600 }
    .gb-sub .gb-link.is-active:after { display: none }
    .gb-sub .gb-sub { padding: 2px 0; background: rgba(0, 0, 0, .12) }
    .gb-sub .gb-sub .gb-link { padding-left: 52px }
    .gb-chev { margin-left: auto; font-size: 9px; opacity: .6; transition: transform .15s }
    .gb-group[open] > summary .gb-chev { transform: rotate(90deg) }
    .gb-badge { margin-left: auto; min-width: 18px; padding: 0 5px; border-radius: 9px; background: #d63638; color: #fff; font-size: 9px; font-weight: 600; line-height: 18px; text-align: center }
    .gb-collapse { position: fixed; bottom: 0; left: 0; width: var(--gb-side-w); display: flex; align-items: center; gap: 8px; padding: 9px 10px; background: var(--gb-dark); border: 0; border-top: 1px solid rgba(255, 255, 255, .08); color: var(--gb-muted); font-size: 13px; cursor: pointer; z-index: 31; transition: width .15s }
    .gb-collapse:hover { color: var(--gb-hover) }
    @media (max-width: 767px) { .gb-collapse { display: none } }

    /* Свёрнутое меню: только значки, подменю — всплывающей панелью */
    body.admin-folded .gb-side { width: var(--gb-folded-w); overflow: visible }
    body.admin-folded .gb-collapse { width: var(--gb-folded-w) }
    body.admin-folded .gb-label, body.admin-folded .gb-chev, body.admin-folded .gb-badge, body.admin-folded .gb-sec, body.admin-folded .gb-collapse span { display: none }
    body.admin-folded .gb-link, body.admin-folded .gb-group > summary { padding: 7px 8px }
    body.admin-folded .gb-group { position: relative }
    body.admin-folded .gb-group[open] > .gb-sub { position: absolute; left: 100%; top: 0; width: 180px; box-shadow: 0 3px 5px rgba(0, 0, 0, .2) }
    body.admin-folded .gb-sub .gb-link, body.admin-folded .gb-sub .gb-group > summary { padding-left: 14px }
    body.admin-folded .gb-sub .gb-label { display: inline }

    /* Контент: плоские карточки WordPress, синие акценты */
    body[data-admin-theme="gutenberg"] .admin-card { border-color: #c3c4c7; border-radius: 2px; box-shadow: 0 1px 1px rgba(0, 0, 0, .04) }
    body[data-admin-theme="gutenberg"] [class*="bg-[#2d7ff9]"] { background-color: var(--gb-accent) !important; border-radius: 3px }
    body[data-admin-theme="gutenberg"] [class*="bg-[#2d7ff9]"]:hover { background-color: var(--gb-accent-h) !important }
    body[data-admin-theme="gutenberg"] [class*="border-[#2d7ff9]"] { border-color: var(--gb-accent) !important }
    body[data-admin-theme="gutenberg"] [class*="text-[#2d7ff9]"] { color: var(--gb-accent) !important }
    body[data-admin-theme="gutenberg"] .admin-rep-add:hover { border-color: var(--gb-accent); color: var(--gb-accent) }
    body[data-admin-theme="gutenberg"] .admin-check > input:checked ~ .admin-check-box, body[data-admin-theme="gutenberg"] .admin-check.is-switch > input:checked ~ .admin-check-box { background: var(--gb-accent); border-color: var(--gb-accent) }
</style>
