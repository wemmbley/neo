<div class="mb-5">
    <label class="mb-1 block text-sm font-medium text-[#52606d]">{{ $field->label }}@if($field->isRequired()) <span class="text-red-500">*</span>@endif</label>
    <{{ $field->component }} :value="{{ $field->path }}" @change="set_{{ $field->name }}" placeholder="{{ $field->placeholder }}" clickableMonth="true" clickableYear="true"></{{ $field->component }}>
    <input type="hidden" name="{{ $field->inputName }}" w-value="{{ $field->path }}">
    @if($field->help)
        <p class="mt-1 text-xs text-[#8795a8]">{{ $field->help }}</p>
    @endif
    @if($field->errorPath)
        <p w-for="m in {{ $field->errorPath }}" class="mt-1 text-xs text-red-600">@{{ m }}</p>
    @endif
</div>
