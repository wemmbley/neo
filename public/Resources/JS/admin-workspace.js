/*
 * AdminWorkspace: личная раскладка страниц плагинов Admin (раздел «Мониторинг»).
 *
 * Администратор может: скрывать вкладки и виджеты, возвращать скрытые из меню «Добавить», переставлять вкладки
 * и виджеты перетаскиванием (Compilers createDraggable), сбрасывать раскладку. Всё сохраняется сразу, без кнопки «Сохранить»:
 * POST <layoutUrl> с компактным JSON {t, h, w} (см. Workspace\LayoutManager), хранилище выбирает плагин (БД или cookie).
 *
 * Разметку выдаёт Views/Plugins/Shell.blade.php. Плагин получает события на корне:
 *   ws:tab    {id}   вкладка показана (ленивая загрузка данных)
 *   ws:layout        раскладка изменилась
 * и ищет места для содержимого виджетов по [data-body="<вкладка>.<виджет>"].
 */
(function (global) {
    'use strict'

    /* ---------------------------------------------------------------- чистая логика (тестируется в Node) */

    /** Переносит id перед другим id (или в конец, если before = null). Возвращает новый массив. */
    function moveId(list, id, before) {
        const rest = list.filter(x => x !== id)
        const at = before === null || before === undefined ? -1 : rest.indexOf(before)
        if (at < 0) rest.push(id); else rest.splice(at, 0, id)
        return rest
    }

    /** Состояние (как отдаёт сервер: tabs[].widgets[]) -> компактный формат {t, h, w} для сохранения. */
    function compact(state) {
        const w = {}
        state.tabs.forEach(tab => {
            if (!tab.widgets.length) return
            w[tab.id] = { o: tab.widgets.map(x => x.id), h: tab.widgets.filter(x => !x.visible).map(x => x.id) }
        })
        return { t: state.tabs.map(x => x.id), h: state.tabs.filter(x => !x.visible).map(x => x.id), w }
    }

    /** Какая вкладка станет активной, если текущая спрятана: ближайшая видимая справа, иначе слева. */
    function nextActive(state, current) {
        const tabs = state.tabs
        const idx = tabs.findIndex(x => x.id === current)
        if (idx >= 0 && tabs[idx].visible) return current
        for (let i = idx + 1; i < tabs.length; i++) if (tabs[i].visible) return tabs[i].id
        for (let i = idx - 1; i >= 0; i--) if (tabs[i].visible) return tabs[i].id
        return tabs.length ? tabs[0].id : ''
    }

    const pure = { moveId, compact, nextActive }
    if (typeof module !== 'undefined' && module.exports) module.exports = pure
    if (typeof document === 'undefined') return

    /* ---------------------------------------------------------------- DOM */

    const csrf = () => (document.querySelector('meta[name=csrf-token]') || {}).content || ''
    const $ = (el, sel) => el.querySelector(sel)
    const $$ = (el, sel) => Array.from(el.querySelectorAll(sel))

    function init(root) {
        const url = root.dataset.url
        const i18n = JSON.parse(root.dataset.i18n || '{}')
        const state = JSON.parse($(root, 'script[data-ws-state]').textContent)
        const bar = $(root, '[data-ws-tabs]')
        const menu = $(root, '[data-ws-add-menu]')
        const status = $(root, '[data-ws-status]')
        const tabEls = {}
        const paneEls = {}
        const gridEls = {}
        const widgetEls = {}
        let active = state.active
        let editing = false
        let drags = []
        let timer = null

        $$(root, '[data-ws-tab]').forEach(el => { tabEls[el.dataset.wsTab] = el })
        $$(root, '[data-ws-pane]').forEach(el => {
            const id = el.dataset.wsPane
            paneEls[id] = el
            gridEls[id] = $(el, '[data-ws-grid]')
            $$(el, '[data-ws-widget]').forEach(w => { widgetEls[id + '.' + w.dataset.wsWidget] = w })
        })

        const tabState = id => state.tabs.find(x => x.id === id)
        const emit = (name, detail) => root.dispatchEvent(new CustomEvent(name, { detail, bubbles: true }))

        /** Приводит DOM к состоянию: порядок, видимость, активная вкладка. */
        function render() {
            active = nextActive(state, active)

            state.tabs.forEach(tab => {
                const el = tabEls[tab.id]
                bar.insertBefore(el, $(bar, '[data-ws-tools]'))
                el.hidden = !tab.visible
                el.classList.toggle('is-active', tab.id === active)
                el.setAttribute('aria-selected', tab.id === active ? 'true' : 'false')
                paneEls[tab.id].hidden = tab.id !== active

                tab.widgets.forEach(w => {
                    const we = widgetEls[tab.id + '.' + w.id]
                    gridEls[tab.id].appendChild(we)
                    we.hidden = !w.visible
                })
            })

            renderMenu()
        }

        /** Меню «Добавить»: спрятанные вкладки и спрятанные виджеты активной вкладки. */
        function renderMenu() {
            const hiddenTabs = state.tabs.filter(x => !x.visible)
            const tab = tabState(active)
            const hiddenWidgets = tab ? tab.widgets.filter(x => !x.visible) : []
            menu.innerHTML = ''

            const section = (title, items, kind) => {
                if (!items.length) return
                const h = document.createElement('div')
                h.className = 'ws-menu-title'
                h.textContent = title
                menu.appendChild(h)
                items.forEach(item => {
                    const b = document.createElement('button')
                    b.type = 'button'
                    b.className = 'ws-menu-item'
                    b.dataset.kind = kind
                    b.dataset.id = item.id
                    b.innerHTML = '<i class="fa-solid fa-plus"></i><span></span>'
                    b.lastChild.textContent = item.title
                    menu.appendChild(b)
                })
            }

            section(i18n.hidden_tabs, hiddenTabs, 'tab')
            section(i18n.hidden_widgets, hiddenWidgets, 'widget')

            const empty = !hiddenTabs.length && !hiddenWidgets.length
            if (empty) menu.innerHTML = '<div class="ws-menu-empty"></div>'
            if (empty) menu.firstChild.textContent = i18n.nothing_hidden

            const add = $(root, '[data-ws-add]')
            add.classList.toggle('has-hidden', !empty)
            const badge = $(add, '[data-ws-count]')
            badge.textContent = String(hiddenTabs.length + hiddenWidgets.length)
            badge.hidden = empty
        }

        function setStatus(text, kind) {
            status.textContent = text || ''
            status.dataset.kind = kind || ''
        }

        /** Сохранение с задержкой: перетаскивание нескольких виджетов подряд уходит одним запросом. */
        function save() {
            clearTimeout(timer)
            setStatus(i18n.saving, 'busy')
            timer = setTimeout(() => {
                fetch(url, {
                    method: 'POST', credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() },
                    body: JSON.stringify(compact(state)),
                }).then(r => r.ok ? r.json() : r.json().then(j => Promise.reject(j.message || r.status)))
                    .then(() => setStatus(i18n.saved, 'ok'))
                    .catch(e => setStatus(String(e && e.message || e || i18n.save_failed), 'error'))
            }, 350)
        }

        function changed() {
            render()
            emit('ws:layout', { layout: compact(state) })
            save()
        }

        function select(id) {
            if (!tabState(id) || !tabState(id).visible) return
            active = id
            render()
            history.replaceState(null, '', '#' + id)
            emit('ws:tab', { id })
        }

        /* ---- события */

        bar.addEventListener('click', e => {
            const x = e.target.closest('[data-ws-hide-tab]')
            const tab = e.target.closest('[data-ws-tab]')
            if (x && tab) {
                const t = tabState(tab.dataset.wsTab)
                if (state.tabs.filter(v => v.visible).length <= 1) return setStatus(i18n.keep_one, 'error')
                t.visible = false
                changed()
                emit('ws:tab', { id: active })
                return
            }
            if (tab && !editing) select(tab.dataset.wsTab)
            else if (tab) select(tab.dataset.wsTab)
        })

        bar.addEventListener('keydown', e => {
            const tab = e.target.closest('[data-ws-tab]')
            if (tab && (e.key === 'Enter' || e.key === ' ') && e.target === tab) { e.preventDefault(); select(tab.dataset.wsTab) }
        })

        root.addEventListener('click', e => {
            const hide = e.target.closest('[data-ws-hide-widget]')
            if (hide) {
                const tab = tabState(active)
                const w = tab.widgets.find(x => x.id === hide.closest('[data-ws-widget]').dataset.wsWidget)
                if (w) { w.visible = false; changed() }
                return
            }

            const item = e.target.closest('.ws-menu-item')
            if (item) {
                if (item.dataset.kind === 'tab') {
                    tabState(item.dataset.id).visible = true
                    active = item.dataset.id
                    changed()
                    emit('ws:tab', { id: active })
                } else {
                    const w = tabState(active).widgets.find(x => x.id === item.dataset.id)
                    w && (w.visible = true)
                    changed()
                }
                $(root, '[data-ws-add]').parentNode.classList.remove('is-open')
                return
            }

            const add = e.target.closest('[data-ws-add]')
            const holder = $(root, '[data-ws-add]').parentNode
            if (add) { holder.classList.toggle('is-open'); return }
            if (!e.target.closest('[data-ws-add-menu]')) holder.classList.remove('is-open')

            if (e.target.closest('[data-ws-edit]')) toggleEdit()
            if (e.target.closest('[data-ws-reset]')) reset()
        })

        function reset() {
            if (!global.confirm(i18n.reset_confirm)) return
            fetch(url, { method: 'DELETE', credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() } })
                .then(r => { if (!r.ok) throw new Error(i18n.save_failed); global.location.reload() })
                .catch(e => setStatus(e.message, 'error'))
        }

        /* ---- перетаскивание (только в режиме настройки) */

        function toggleEdit() {
            editing = !editing
            root.classList.toggle('is-editing', editing)
            $(root, '[data-ws-edit]').classList.toggle('is-on', editing)
            drags.forEach(d => d.destroy())
            drags = []

            if (!editing || typeof global.createDraggable !== 'function') return

            drags.push(global.createDraggable({
                mode: 'list', direction: 'horizontal', root: bar, items: '[data-ws-tab]', idAttr: 'data-ws-tab',
                handle: '[data-ws-grip]', ignore: '[data-ws-hide-tab]', scroll: false,
                on: {
                    drop: p => {
                        if (!p || !p.moved) return
                        state.tabs = moveId(state.tabs.map(x => x.id), p.id, p.before).map(tabState)
                        changed()
                    },
                },
            }))

            Object.keys(gridEls).forEach(tabId => {
                drags.push(global.createDraggable({
                    mode: 'flow', root: gridEls[tabId], items: '[data-ws-widget]', idAttr: 'data-ws-widget',
                    handle: '[data-ws-grip]', ignore: '[data-ws-hide-widget]',
                    on: {
                        drop: p => {
                            if (!p || !p.moved) return
                            const tab = tabState(tabId)
                            const ids = moveId(tab.widgets.map(x => x.id), p.id, p.before)
                            tab.widgets = ids.map(id => tab.widgets.find(x => x.id === id))
                            changed()
                        },
                    },
                }))
            })
        }

        render()
        if (location.hash && tabState(location.hash.slice(1)) && tabState(location.hash.slice(1)).visible) active = location.hash.slice(1)
        render()
        // Слушатели плагина вешаются после init(): события уходят следующим тиком, чтобы начальная вкладка их не пропустила.
        Promise.resolve().then(() => { emit('ws:ready', { id: active }); emit('ws:tab', { id: active }) })

        return { select, active: () => active, body: (tab, widget) => $(root, '[data-body="' + tab + '.' + widget + '"]'), root }
    }

    global.AdminWorkspace = Object.assign({ init }, pure)
})(typeof window !== 'undefined' ? window : globalThis)
