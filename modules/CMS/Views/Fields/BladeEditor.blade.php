<div class="mb-2" data-cms-editor data-key="{{ $field->draftKey }}">
    @if($field->notice)
        <div class="mb-3 flex items-start gap-2 rounded-md border border-[#f0d98a] bg-[#fff7e0] px-3 py-2 text-sm text-[#7a5b00]">
            <i class="fa-solid fa-triangle-exclamation mt-0.5"></i><span>{{ $field->notice }}</span>
        </div>
    @endif
    <div class="mb-2 flex flex-wrap items-center justify-between gap-2 text-xs text-[#52606d]">
        <span class="font-mono">{{ $field->file }}</span>
        <span class="hidden items-center gap-1.5 text-amber-700" data-ed-dirty><span class="inline-block h-2 w-2 rounded-full bg-amber-500"></span>{{ __('cms::cms.editor.unsaved') }}</span>
    </div>

    <div class="mb-2 hidden items-center justify-between gap-3 rounded-md border border-[#f0d98a] bg-[#fff7e0] px-3 py-2 text-xs" data-ed-restore>
        <span>{{ __('cms::cms.editor.draft_found') }} <span data-ed-restore-time></span></span>
        <span class="flex gap-2">
            <button type="button" class="rounded border border-[#d5dbe5] bg-white px-2 py-1" data-ed-restore-apply>{{ __('cms::cms.editor.restore') }}</button>
            <button type="button" class="rounded border border-[#d5dbe5] bg-white px-2 py-1" data-ed-restore-drop>{{ __('cms::cms.editor.discard') }}</button>
        </span>
    </div>

    <div class="mb-2 flex flex-wrap items-center gap-2 text-xs">
        <button type="button" class="cms-ed-btn" data-ed-undo title="Ctrl+Z"><i class="fa-solid fa-rotate-left"></i> {{ __('cms::cms.editor.undo') }}</button>
        <button type="button" class="cms-ed-btn" data-ed-redo title="Ctrl+Shift+Z"><i class="fa-solid fa-rotate-right"></i> {{ __('cms::cms.editor.redo') }}</button>
        <button type="button" class="cms-ed-btn" data-ed-find-toggle title="Ctrl+F"><i class="fa-solid fa-magnifying-glass"></i> {{ __('cms::cms.editor.find') }}</button>
        <span class="text-[#8795a8]" data-ed-info></span>
    </div>

    <div class="mb-2 hidden flex-wrap items-center gap-2 text-xs" data-ed-bar>
        <input type="text" class="cms-ed-input" placeholder="{{ __('cms::cms.editor.find_ph') }}" data-ed-find>
        <input type="text" class="cms-ed-input" placeholder="{{ __('cms::cms.editor.replace_ph') }}" data-ed-replace>
        <label class="flex items-center gap-1 text-[#52606d]"><input type="checkbox" data-ed-case> Aa</label>
        <button type="button" class="cms-ed-btn" data-ed-next>{{ __('cms::cms.editor.next') }}</button>
        <button type="button" class="cms-ed-btn" data-ed-replace-one>{{ __('cms::cms.editor.replace') }}</button>
        <button type="button" class="cms-ed-btn" data-ed-replace-all>{{ __('cms::cms.editor.replace_all') }}</button>
        <span class="text-[#8795a8]" data-ed-count></span>
    </div>

    <div class="cms-ed" data-ed-box>
        <div class="cms-ed-gutter" data-ed-gutter aria-hidden="true"></div>
        <div class="cms-ed-pre" data-ed-pre aria-hidden="true"></div>
        <textarea name="{{ $field->inputName }}" w-bind="{{ $field->path }}" class="cms-ed-area" spellcheck="false" autocapitalize="off" autocomplete="off" wrap="off" data-ed-area></textarea>
    </div>
    <p class="mt-2 text-xs text-[#8795a8]">{{ __('cms::cms.editor.hint') }}</p>
</div>
