<div class="mb-2">
    <article class="mx-auto max-w-3xl rounded-md border border-[#d5dbe5] bg-white px-8 py-6">
        <h1 class="mb-2 text-3xl font-semibold leading-tight text-[#1d2733]" w-if="form.{{ $field->titleField }}">@{{ form.{{ $field->titleField }} }}</h1>
        <div class="doc text-[#1d2733]" w-doc="form.{{ $field->docField }}"></div>
    </article>
    <p class="mt-2 text-center text-xs text-[#8795a8]">{{ __('cms::cms.preview.live') }}</p>
</div>
