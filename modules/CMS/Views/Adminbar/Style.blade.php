{{-- Стили админбара: самодостаточны (не зависят от CSS темы сайта). Цвета по темам админки задают переменные. --}}
<style id="cms-adminbar-style">
    html { margin-top: 32px !important }
    html .sticky, html .fixed.top-0 { top: 32px }
    .cmsab { --ab-bg: #1d2327; --ab-fg: #f0f0f1; --ab-muted: rgba(240, 246, 252, .7); --ab-hover: #72aee6; --ab-hover-bg: #2c3338; --ab-drop: #2c3338; --ab-accent: #2271b1;
        position: fixed; inset: 0 0 auto 0; z-index: 99999; display: flex; justify-content: space-between; height: 32px; background: var(--ab-bg); color: var(--ab-fg);
        font: 13px/32px -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif; box-sizing: border-box; direction: ltr }
    .cmsab--light { --ab-bg: #fff; --ab-fg: #1d2733; --ab-muted: #52606d; --ab-hover: #2d7ff9; --ab-hover-bg: #eef1f6; --ab-drop: #fff; --ab-accent: #2d7ff9; border-bottom: 1px solid #e5e9f0; height: 32px }
    .cmsab *, .cmsab *::before, .cmsab *::after { box-sizing: border-box }
    .cmsab-side { display: flex; min-width: 0 }
    .cmsab a, .cmsab button { display: flex; align-items: center; gap: 6px; height: 32px; padding: 0 10px; margin: 0; border: 0; background: transparent; color: var(--ab-fg); font: inherit; text-decoration: none; white-space: nowrap; cursor: pointer }
    .cmsab .cmsab-i { flex: none }
    .cmsab-logo { padding: 0 12px !important }
    .cmsab-logo b { display: inline-flex; width: 20px; height: 20px; align-items: center; justify-content: center; border-radius: 3px; background: var(--ab-accent); color: #fff; font-size: 12px }
    .cmsab a:hover, .cmsab button:hover, .cmsab-has:hover > a, .cmsab-has:focus-within > a { background: var(--ab-hover-bg); color: var(--ab-hover) }
    .cmsab-has { position: relative }
    .cmsab-drop { display: none; position: absolute; left: 0; top: 32px; min-width: 180px; padding: 4px 0; background: var(--ab-drop); box-shadow: 0 3px 5px rgba(0, 0, 0, .2); line-height: 1.4 }
    .cmsab-drop.cmsab-right { left: auto; right: 0 }
    .cmsab-has:hover > .cmsab-drop, .cmsab-has:focus-within > .cmsab-drop { display: block }
    .cmsab-drop a, .cmsab-drop button { width: 100%; height: auto; padding: 7px 14px; color: var(--ab-muted); text-align: left }
    .cmsab-drop a:hover, .cmsab-drop button:hover { background: transparent; color: var(--ab-hover) }
    .cmsab-drop form { margin: 0 }
    .cmsab-muted { display: block; padding: 6px 14px; color: var(--ab-muted); font-size: 12px; opacity: .8 }
    @media (max-width: 600px) { .cmsab-item span { display: none } .cmsab-item b { display: none } }
</style>
