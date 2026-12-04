<div class="mb-2">
    <div w-if="{{ $field->path }}">
        <iframe w-src="{{ $field->path }}" class="h-[75vh] w-full rounded-md border border-[#d5dbe5] bg-white" title="{{ $field->label }}"></iframe>
        <p class="mt-2 text-xs text-[#8795a8]">{{ __('cms::cms.preview.saved_only') }}</p>
    </div>
    <p w-if="!{{ $field->path }}" class="text-sm text-[#8795a8]">{{ __('cms::cms.preview.save_first') }}</p>
</div>
