<div class="mb-2" data-cms-render>
    <input type="hidden" w-bind="{{ $field->path }}" data-cms-render-url>
    <p class="mb-2 text-sm text-[#8795a8]" data-cms-render-empty>{{ __('cms::cms.page.preview_save_first') }}</p>
    <iframe class="hidden h-[75vh] w-full rounded-md border border-[#d5dbe5] bg-white" data-cms-render-frame sandbox="allow-scripts" title="{{ $field->label }}"></iframe>
    <p class="mt-2 text-center text-xs text-[#8795a8]">{{ __('cms::cms.page.preview_saved_only') }}</p>
</div>
