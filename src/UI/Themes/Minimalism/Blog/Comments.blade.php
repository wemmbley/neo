{{-- Комментарии записи и форма отправки: $comments (дерево), $commentsOpen, $post. Отправка без перезагрузки на POST /cms/comments. --}}
<section class="mt-14 border-t border-slate-200 pt-10" id="comments">
    <h2 class="text-2xl font-semibold tracking-tight">{{ __('cms::cms.theme.comments') }}</h2>

    <div class="mt-6">
        @if($comments === [])
            <p class="text-slate-500">{{ __('cms::cms.theme.no_comments') }}</p>
        @else
            @include('theme::Blog.CommentList', ['items' => $comments, 'open' => $commentsOpen])
        @endif
    </div>

    @if($commentsOpen)
        <form id="comment-form" class="mt-10 space-y-4" method="post" action="/cms/comments" novalidate>
            <h3 class="text-lg font-semibold">{{ __('cms::cms.theme.leave_comment') }}</h3>
            <input type="hidden" name="_token" value="{{ csrf_token() }}">
            <input type="hidden" name="type" value="post">
            <input type="hidden" name="id" value="{{ $post->id }}">
            <input type="hidden" name="parent_id" value="">
            <div class="hidden" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
            <p id="comment-reply" class="hidden text-sm text-slate-500"><span></span> <button type="button" class="underline" data-cancel>{{ __('cms::cms.theme.cancel_reply') }}</button></p>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="block text-sm"><span class="mb-1 block text-slate-600">{{ __('cms::cms.theme.name') }}</span><input class="w-full rounded-md border border-slate-300 px-3 py-2 focus:border-slate-900 focus:outline-none" type="text" name="name" maxlength="80" required></label>
                <label class="block text-sm"><span class="mb-1 block text-slate-600">{{ __('cms::cms.theme.email') }}</span><input class="w-full rounded-md border border-slate-300 px-3 py-2 focus:border-slate-900 focus:outline-none" type="email" name="email" maxlength="190" required></label>
            </div>
            <label class="block text-sm"><span class="mb-1 block text-slate-600">{{ __('cms::cms.theme.message') }}</span><textarea class="w-full rounded-md border border-slate-300 px-3 py-2 focus:border-slate-900 focus:outline-none" name="body" rows="5" maxlength="5000" required></textarea></label>
            <div class="flex items-center gap-4">
                <button type="submit" data-track="comment_submit" class="rounded-md bg-slate-900 px-5 py-2.5 text-sm font-medium text-white hover:bg-slate-700 disabled:opacity-50">{{ __('cms::cms.theme.send') }}</button>
                <p id="comment-status" class="text-sm" role="status"></p>
            </div>
        </form>
        <script>
        (function () {
            var form = document.getElementById('comment-form'); if (!form) return;
            var status = document.getElementById('comment-status'), note = document.getElementById('comment-reply');
            var btn = form.querySelector('button[type=submit]');
            var parent = form.elements.parent_id;
            document.querySelectorAll('[data-reply]').forEach(function (b) {
                b.addEventListener('click', function () {
                    parent.value = b.dataset.reply;
                    note.firstElementChild.textContent = '@ ' + b.dataset.author; note.classList.remove('hidden');
                    form.scrollIntoView({behavior: 'smooth', block: 'center'});
                });
            });
            note.querySelector('[data-cancel]').addEventListener('click', function () { parent.value = ''; note.classList.add('hidden'); });
            form.addEventListener('submit', function (e) {
                e.preventDefault(); btn.disabled = true; status.className = 'text-sm text-slate-500'; status.textContent = @json(__('cms::cms.theme.sending'));
                fetch(form.action, {method: 'POST', body: new FormData(form), headers: {'X-CSRF-TOKEN': form.elements._token.value, 'Accept': 'application/json'}, credentials: 'same-origin'})
                    .then(function (r) { return r.json(); })
                    .then(function (d) {
                        btn.disabled = false;
                        if (d.ok) { status.className = 'text-sm text-green-700'; status.textContent = d.message; form.elements.body.value = ''; parent.value = ''; note.classList.add('hidden'); }
                        else { status.className = 'text-sm text-red-700'; status.textContent = @json(__('cms::cms.theme.sent_error')); }
                    })
                    .catch(function () { btn.disabled = false; status.className = 'text-sm text-red-700'; status.textContent = @json(__('cms::cms.theme.sent_error')); });
            });
        })();
        </script>
    @endif
</section>
