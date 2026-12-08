/*!
 * Клиент админки Neo: страницы дашборда, списка, формы и просмотра.
 * Зависит от Quas, Wex и плагинов Wex, которые подключает layout страницы.
 * Данные страницы лежат в <script type="application/json" id="admin-state"> (значения записей в Wex-шаблоны текстом не попадают).
 */
(function (g) {
	'use strict';

	const readState = () => JSON.parse(document.getElementById('admin-state').textContent || '{}');
	const csrf = () => (document.querySelector('meta[name=csrf-token]') || {}).content || '';
	const clone = (v) => JSON.parse(JSON.stringify(v));

	/** Строка интерфейса из S.lang (переводы приходят с сервера: Lang/Ru, En, Ua). */
	// Подписи lightbox (увеличение картинок по клику) берём из переводов админки.
	const galleryTexts = (S) => {
		const t = (S.lang && S.lang.gallery) || (S.__lang && S.__lang.gallery);
		if (t && g.WGallery && typeof g.WGallery.configure === 'function') g.WGallery.configure({ i18n: t });
	};

	const tr = (S, group, key, fallback) => ((S.lang || {})[group] || {})[key] || fallback || key;

	/** POST JSON с CSRF. */
	const post = (url, body) => fetch(url, {
		method: 'POST', credentials: 'same-origin',
		headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() },
		body: JSON.stringify(body || {})
	}).then((r) => r.json().catch(() => ({})).then((j) => (r.ok ? j : Promise.reject(j))));

	/* ------------------------------------------------------------------ дашборд */

	function dashboard() {
		const S = readState();
		const box = document.querySelector('[data-admin-range]');
		if (!box) return;

		let current = S.range || null; // активный период: уходит на сервер как `from`, чтобы виджеты знали, откуда переключились

		// Делегирование: блок переключателя целиком приходит с сервера (вёрстку и стили задаёт его blade), JS знает только data-range.
		box.addEventListener('click', (e) => {
			const btn = e.target.closest('[data-range]');
			if (!btn || box.hasAttribute('data-busy')) return;

			const range = btn.getAttribute('data-range');

			if (range === current) return;

			box.setAttribute('data-busy', '');

			fetch(S.url + '?range=' + encodeURIComponent(range) + (current ? '&from=' + encodeURIComponent(current) : ''), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
				.then((r) => (r.ok ? r.json() : Promise.reject(r)))
				.then((res) => {
					// Меняются только данные: шаблон виджета остаётся тем же, подставляется его новая отрисовка (и классы обёртки: их могли сменить события).
					Object.keys(res.widgets).forEach((id) => {
						const el = document.querySelector('[data-admin-widget="' + id + '"]');
						if (!el) return;
						el.innerHTML = res.widgets[id];
						if (res.classes && typeof res.classes[id] === 'string') el.className = res.classes[id];
					});

					if (typeof res.switch === 'string') box.innerHTML = res.switch;

					const previous = current;
					current = res.range;
					history.replaceState(null, '', '?range=' + encodeURIComponent(range));

					// Событие страницы: на него можно повесить свой скрипт (диаграммы, счётчики) — document.addEventListener('admin:range', ...)
					document.dispatchEvent(new CustomEvent('admin:range', { detail: { range: res.range, from: previous } }));
				})
				.catch(() => alert(tr(S, 'common', 'refresh_failed')))
				.finally(() => box.removeAttribute('data-busy'));
		});

		customize(S);

		document.dispatchEvent(new CustomEvent('admin:ready', { detail: { range: current } }));
	}

	/** Переносит id перед другим id (или в конец, если before = null). Новый массив. */
	const moveId = (list, id, before) => {
		const rest = list.filter((x) => x !== id);
		const at = before === null || before === undefined ? -1 : rest.indexOf(before);
		if (at < 0) rest.push(id); else rest.splice(at, 0, id);
		return rest;
	};

	/**
	 * Личная раскладка дашборда: кнопка «Настроить» включает перетаскивание виджетов (Wex createDraggable), порядок сохраняется
	 * сразу, без кнопки «Сохранить», в БД этого администратора (POST S.layout, DELETE — сброс). Как в разделе «Мониторинг».
	 * Виджеты узнаются по data-widget-key (Widget::key()); в режиме настройки содержимое виджета не кликается, тащится вся карточка.
	 */
	function customize(S) {
		const tools = document.querySelector('[data-dash-tools]');
		const root = document.getElementById('widgets');
		if (!tools || !root || !S.layout) return;

		const status = tools.querySelector('[data-dash-status]');
		const editBtn = tools.querySelector('[data-dash-edit]');
		const resetBtn = tools.querySelector('[data-dash-reset]');
		const t = (key, fallback) => tr(S, 'dash', key, fallback);
		let editing = false, drags = [], timer = null;

		const items = () => Array.from(root.querySelectorAll('[data-widget-key]'));
		if (items().length < 2 || typeof g.createDraggable !== 'function') { tools.hidden = true; return; }

		const setStatus = (text, kind) => { status.textContent = text || ''; status.dataset.kind = kind || ''; };

		const save = () => {
			clearTimeout(timer);
			setStatus(t('saving'), 'busy');
			timer = setTimeout(() => {
				post(S.layout, { o: items().map((el) => el.dataset.widgetKey) })
					.then(() => setStatus(t('saved'), 'ok'))
					.catch((e) => setStatus((e && e.message) || t('save_failed'), 'error'));
			}, 350);
		};

		const stop = () => { drags.forEach((d) => d.destroy()); drags = []; };

		const toggle = () => {
			editing = !editing;
			root.classList.toggle('is-editing', editing);
			tools.classList.toggle('is-editing', editing);
			editBtn.classList.toggle('is-on', editing);
			editBtn.lastChild.textContent = editing ? t('done') : t('customize');
			stop();
			if (!editing) return;

			// Контейнеры, в которых лежат виджеты: переставлять можно внутри своей сетки.
			const boxes = Array.from(new Set(items().map((el) => el.parentNode)));

			boxes.forEach((box) => {
				drags.push(g.createDraggable({
					mode: 'flow', root: box, items: '[data-widget-key]', idAttr: 'data-widget-key', handle: '[data-widget-key]',
					on: {
						drop: (p) => {
							if (!p || !p.moved) return;
							const own = Array.from(box.children).filter((el) => el.dataset && el.dataset.widgetKey);
							const order = moveId(own.map((el) => el.dataset.widgetKey), p.id, p.before);
							order.forEach((key) => box.appendChild(own.find((el) => el.dataset.widgetKey === key)));
							save();
						},
					},
				}));
			});
		};

		editBtn.addEventListener('click', toggle);

		resetBtn.addEventListener('click', () => {
			if (!g.confirm(t('reset_confirm'))) return;
			fetch(S.layout, { method: 'DELETE', credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() } })
				.then((r) => { if (!r.ok) throw new Error(t('save_failed')); g.location.reload(); })
				.catch((e) => setStatus(e.message, 'error'));
		});
	}

	/* ------------------------------------------------------------------ список */

	function index() {
		const S = readState();
		galleryTexts(S);

		const cell = (tpl) => $('<template>' + tpl + '</template>').state(() => ({ value: '', row: null }));

		const yes = tr(S, 'common', 'yes'), no = tr(S, 'common', 'no'), fileLabel = tr(S, 'common', 'file');
		const AdminBadge = cell('<span class="rounded-full px-2 py-0.5 text-xs font-medium" w-class="{ \'bg-green-100 text-green-800\': value, \'bg-[#eef1f6] text-[#52606d]\': !value }">{{ value ? \'' + yes + '\' : \'' + no + '\' }}</span>');
		// Клик по миниатюре открывает оригинал в lightbox (wex-carousel: w-zoom-lightbox); row._full: превью -> полный размер.
		const AdminThumb = cell('<img w-if="value" w-src="value" w-zoom-lightbox w-full="{{ row && row._full && row._full[value] ? row._full[value] : value }}" alt="" class="h-9 w-9 cursor-zoom-in rounded object-cover">');
		const AdminSwatch = cell('<span w-if="value" class="inline-flex items-center gap-2"><i class="inline-block h-4 w-4 rounded border border-[#d5dbe5]" style="background-color: {{ value }}"></i>{{ value }}</span>');
		const AdminLink = cell('<a w-if="value" href="{{ value }}" target="_blank" rel="noopener" class="text-[#2d7ff9] hover:underline">' + fileLabel + '</a>');
		const AdminTruncate = cell('<span class="inline-block max-w-xs truncate align-bottom" title="{{ value }}">{{ value }}</span>');

		const AdminRowActions = $('<template><div class="flex items-center justify-end gap-3 text-[#8795a8]">'
			+ '<a w-if="can.view && !external" href="{{ base }}/{{ row[key] }}" title="' + tr(S, 'common', 'open') + '" class="hover:text-[#2d7ff9]"><i class="fa-regular fa-eye"></i></a>'
			+ '<a w-if="can.view && external" href="{{ base }}/{{ row[key] }}" target="_blank" rel="noopener" title="' + tr(S, 'common', 'open') + '" class="hover:text-[#2d7ff9]"><i class="fa-regular fa-eye"></i></a>'
			+ '<a w-if="can.update && !trashed" href="{{ base }}/{{ row[key] }}/edit" title="' + tr(S, 'common', 'edit') + '" class="hover:text-[#2d7ff9]"><i class="fa-solid fa-pen"></i></a>'
			+ '<a w-if="can.delete" href="{{ base }}/{{ row[key] }}/delete" title="' + tr(S, 'common', 'delete') + '" class="hover:text-red-600"><i class="fa-solid fa-trash"></i></a>'
			+ '</div></template>').state(() => ({ value: '', row: null, base: S.base, key: S.rowKey, can: S.can, trashed: S.trashed, external: !!S.external }));

		const table = createDataTable({
			perPage: S.perPage,
			perPageOptions: [10, 15, 25, 50],
			rowKey: S.rowKey,
			csrf: true,
			operatorLabels: S.lang.operators || {},
			labels: S.lang.table || {},
			// Формат ответа Neo: { data, paginator: { meta: { rows: {from, to}, pages: {current_page, last_page, per_page, total} } } }
			response: {
				data: 'data', total: 'paginator.meta.pages.total', page: 'paginator.meta.pages.current_page',
				perPage: 'paginator.meta.pages.per_page', lastPage: 'paginator.meta.pages.last_page',
				from: 'paginator.meta.rows.from', to: 'paginator.meta.rows.to'
			},
			renderers: { AdminBadge, AdminThumb, AdminSwatch, AdminLink, AdminTruncate, AdminRowActions }
		});

		const columns = S.columns.concat([{ field: '_actions', label: '', virtual: true, renderer: 'AdminRowActions', sortable: false, filterable: false }]);

		$('#app')
			.state({ url: S.url, columns: columns, selected: [], actions: S.actions, message: '', t: S.lang.common || {} })
			.method('onSelect', (state) => function (keys) { state.selected = keys; })
			.method('runAction', (state, name) => {
				const action = S.actions.find((a) => a.name === name);
				if (!action || (action.confirm && !confirm(action.confirm))) return;

				post(S.actionUrl + '/' + encodeURIComponent(name) + (S.trashed ? '?trashed=1' : ''), { ids: state.selected })
					.then((res) => {
						if (res && res.download) { location.href = res.download; }
						if (res && res.reload === false) { state.message = res.message || ''; return; }
						location.reload();
					})
					.catch((e) => { state.message = (e && e.message) || tr(S, 'common', 'failed'); });
			})
			.plugin(table)
			.mount();
	}

	/* ------------------------------------------------------------------ форма */

	// Теги разрешений и т.п.: a-z, 0-9, _, * и -, остальное превращается в дефис.
	const slugify = (s) => String(s).trim().toLowerCase().replace(/[^a-z0-9_*-]+/g, '-').replace(/^-+|-+$/g, '');

	// Строки smart-select из переводов; typeMore, max и create принимают подстановки :n и :q.
	function selectTexts(S) {
		const st = (S.lang && S.lang.select) || {};
		const sub = (tpl, key) => (v) => String(tpl).split(key).join(v);
		const out = {};
		Object.keys(st).forEach((k) => { out[k] = st[k]; });
		if (st.typeMore) out.typeMore = sub(st.typeMore, ':n');
		if (st.max) out.max = sub(st.max, ':n');
		if (st.create) out.create = sub(st.create, ':q');
		return out;
	}

	function form(opts) {
		const S = readState();
		const plugins = [];

		if (typeof createDatePicker === 'function' && S.setters.length) plugins.push(createDatePicker());

		Object.keys(S.selects).forEach((name) => {
			const c = S.selects[name];
			createSelect({
				tag: c.tag, multiple: c.multiple, mode: c.mode || 'select', tags: !!c.tags, source: c.source, key: 'id', label: 'label',
				normalize: c.slug ? slugify : undefined, texts: selectTexts(S),
			}); // фабрика: регистрирует тег глобально
		});

		Object.keys(S.files).forEach((name) => {
			const c = S.files[name];
			// Редактор (обрезка, поворот, фильтры) настраивается в ресурсе: Image::make()->cropper(16 / 9)->filters()->output('image/webp').
			// Без загруженной библиотеки wex-image-editor картинка просто загружается как есть.
			const ed = Object.assign({}, c.editor || { enabled: false });
			ed.enabled = ed.enabled && !!g.ImageEditor;
			ed.texts = Object.assign({}, (S.lang || {}).dzEditor, ed.texts);
			createDropzone({
				tag: c.tag, mode: 'form', multiple: !!c.multiple, maxFiles: c.maxFiles || 1, accept: c.accept || undefined,
				editor: ed, texts: Object.assign({}, (S.lang || {}).dzFiles),
			}); // фабрика, не плагин
		});

		if ((opts.docFields || []).length) {
			// Редактор не должен ронять всю форму: если библиотека не загрузилась, остальные поля работают.
			if (g.WexEditor && typeof g.WexEditor.createEditor === 'function') plugins.push(g.WexEditor.createEditor({ modules: [g.WexEditor.HotKeys], debounce: 0 }));
			else if (g.console) console.error('Admin: wex-editor не загружен, поле-редактор недоступно.');
		}

		let app = $('#app').state({ form: S.form, errors: S.errors, ui: S.ui, blanks: S.blanks });

		S.setters.forEach((name) => {
			app = app.method('set_' + name, (state) => function (v) { state.form[name] = v; });
		});

		app = app
			.method('tab', (state, set, i) => { state.ui[set] = i; })
			// Ключ строки _k стабилен: по нему строка не пересоздаётся при перестановке, а её файл находит свой input.
			.method('addRow', (state, name) => { const row = clone(state.blanks[name]); row._k = 'n' + Math.random().toString(36).slice(2, 8); state.form[name].push(row); })
			.method('rowSet', (state, name, i, key, v) => { const r = state.form[name] && state.form[name][i]; if (r) r[key] = v; })
			.method('removeRow', (state, name, i) => { state.form[name].splice(i, 1); })
			// Документ редактора хранится объектом: перед отправкой кладём его JSON в скрытое поле.
			.method('submitForm', (state) => function (e) {
				(opts.docFields || []).forEach((name) => {
					const el = e.target.elements[name];
					if (el) el.value = state.form[name] ? JSON.stringify(state.form[name]) : '';
				});
			});

		plugins.forEach((p) => { app = app.plugin(p); });
		app.mount();

		// Форма вернулась с ошибками: нужная вкладка уже открыта сервером, остаётся показать первое проблемное поле.
		setTimeout(() => {
			const bad = document.querySelector('.admin-invalid, p.text-red-600');
			if (bad && bad.scrollIntoView) bad.scrollIntoView({ block: 'center', behavior: 'smooth' });
		}, 150);
	}

	/* ------------------------------------------------------------------ просмотр */

	function show() {
		const DOCS = readState();
		galleryTexts(DOCS);

		// Документ рендерит WexDoc.renderDoc: текст экранируется, значения записи в Wex-шаблон не попадают.
		document.querySelectorAll('[data-doc]').forEach((el) => {
			const doc = DOCS[el.getAttribute('data-doc')];

			if (!doc || !g.WexDoc) { el.textContent = '\u2014'; return; }

			el.classList.add('wxe-doc');
			el.innerHTML = g.WexDoc.renderDoc(doc);
		});
	}

	g.AdminUI = { dashboard: dashboard, index: index, form: form, show: show };
})(window);
