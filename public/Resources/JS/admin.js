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

	/** POST JSON с CSRF. */
	const post = (url, body) => fetch(url, {
		method: 'POST', credentials: 'same-origin',
		headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() },
		body: JSON.stringify(body || {})
	}).then((r) => r.json().catch(() => ({})).then((j) => (r.ok ? j : Promise.reject(j))));

	/* ------------------------------------------------------------------ дашборд */

	function dashboard() {
		const S = readState();
		const buttons = document.querySelectorAll('#range-switch [data-range]');
		const ACTIVE = ['bg-[#2d7ff9]', 'text-white'];
		const IDLE = ['text-[#52606d]', 'hover:bg-[#f5f7fa]'];

		buttons.forEach((btn) => btn.addEventListener('click', () => {
			const range = btn.getAttribute('data-range');

			fetch(S.url + '?range=' + encodeURIComponent(range), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
				.then((r) => (r.ok ? r.json() : Promise.reject(r)))
				.then((res) => {
					// Меняются только данные: шаблон виджета остаётся тем же, подставляется его новая отрисовка.
					Object.keys(res.widgets).forEach((id) => {
						const el = document.querySelector('[data-admin-widget="' + id + '"]');
						if (el) el.innerHTML = res.widgets[id];
					});

					buttons.forEach((b) => {
						const on = b === btn;
						ACTIVE.forEach((c) => b.classList.toggle(c, on));
						IDLE.forEach((c) => b.classList.toggle(c, !on));
					});

					history.replaceState(null, '', '?range=' + encodeURIComponent(range));
				})
				.catch(() => alert('Не удалось обновить данные.'));
		}));
	}

	/* ------------------------------------------------------------------ список */

	function index() {
		const S = readState();

		const cell = (tpl) => $('<template>' + tpl + '</template>').state(() => ({ value: '', row: null }));

		const AdminBadge = cell('<span class="rounded-full px-2 py-0.5 text-xs font-medium" w-class="{ \'bg-green-100 text-green-800\': value, \'bg-[#eef1f6] text-[#52606d]\': !value }">{{ value ? \'Да\' : \'Нет\' }}</span>');
		const AdminThumb = cell('<img w-if="value" w-src="value" alt="" class="h-9 w-9 rounded object-cover">');
		const AdminSwatch = cell('<span w-if="value" class="inline-flex items-center gap-2"><i class="inline-block h-4 w-4 rounded border border-[#d5dbe5]" style="background-color: {{ value }}"></i>{{ value }}</span>');
		const AdminLink = cell('<a w-if="value" href="{{ value }}" target="_blank" rel="noopener" class="text-[#2d7ff9] hover:underline">файл</a>');
		const AdminTruncate = cell('<span class="inline-block max-w-xs truncate align-bottom" title="{{ value }}">{{ value }}</span>');

		const AdminRowActions = $('<template><div class="flex items-center justify-end gap-3 text-[#8795a8]">'
			+ '<a w-if="can.view" href="{{ base }}/{{ row[key] }}" title="Открыть" class="hover:text-[#2d7ff9]"><i class="fa-regular fa-eye"></i></a>'
			+ '<a w-if="can.update && !trashed" href="{{ base }}/{{ row[key] }}/edit" title="Изменить" class="hover:text-[#2d7ff9]"><i class="fa-solid fa-pen"></i></a>'
			+ '<a w-if="can.delete" href="{{ base }}/{{ row[key] }}/delete" title="Удалить" class="hover:text-red-600"><i class="fa-solid fa-trash"></i></a>'
			+ '</div></template>').state(() => ({ value: '', row: null, base: S.base, key: S.rowKey, can: S.can, trashed: S.trashed }));

		const table = createDataTable({
			perPage: S.perPage,
			perPageOptions: [10, 15, 25, 50],
			rowKey: S.rowKey,
			csrf: true,
			operatorLabels: {
				equals: 'равно', not_equals: 'не равно', contains: 'содержит', not_contains: 'не содержит',
				starts_with: 'начинается с', ends_with: 'заканчивается на', greater_than: 'больше', less_than: 'меньше',
				greater_or_equal: 'больше или равно', less_or_equal: 'меньше или равно', between: 'между', not_between: 'вне диапазона',
				in: 'в списке', not_in: 'не в списке', is_null: 'пусто (NULL)', is_not_null: 'не пусто (NULL)', is_empty: 'пустая строка', is_not_empty: 'не пустая строка'
			},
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
			.state({ url: S.url, columns: columns, selected: [], actions: S.actions, message: '' })
			.method('onSelect', (state) => function (keys) { state.selected = keys; })
			.method('runAction', (state, name) => {
				const action = S.actions.find((a) => a.name === name);
				if (!action || (action.confirm && !confirm(action.confirm))) return;

				post(S.actionUrl + '/' + encodeURIComponent(name) + (S.trashed ? '?trashed=1' : ''), { ids: state.selected })
					.then(() => location.reload())
					.catch((e) => { state.message = (e && e.message) || 'Не удалось выполнить действие.'; });
			})
			.plugin(table)
			.mount();
	}

	/* ------------------------------------------------------------------ форма */

	function form(opts) {
		const S = readState();
		const plugins = [];

		if (typeof createDatePicker === 'function' && S.setters.length) plugins.push(createDatePicker());

		Object.keys(S.selects).forEach((name) => {
			const c = S.selects[name];
			createSelect({ tag: c.tag, multiple: c.multiple, source: c.source, key: 'id', label: 'label' }); // фабрика: регистрирует тег глобально
		});

		Object.keys(S.files).forEach((name) => {
			const c = S.files[name];
			createDropzone({ tag: c.tag, mode: 'form', multiple: false, maxFiles: 1, accept: c.accept || undefined }); // фабрика, не плагин
		});

		if (g.WexEditor && (opts.docFields || []).length) plugins.push(g.WexEditor.createEditor({ modules: [g.WexEditor.HotKeys], debounce: 0 }));

		let app = $('#app').state({ form: S.form, errors: S.errors, ui: S.ui, blanks: S.blanks });

		S.setters.forEach((name) => {
			app = app.method('set_' + name, (state) => function (v) { state.form[name] = v; });
		});

		app = app
			.method('tab', (state, set, i) => { state.ui[set] = i; })
			.method('addRow', (state, name) => { state.form[name].push(clone(state.blanks[name])); })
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
	}

	/* ------------------------------------------------------------------ просмотр */

	function show() {
		const DOCS = readState();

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
