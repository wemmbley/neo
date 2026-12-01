<div class="mb-5">
    <label class="admin-check text-sm font-medium text-[#52606d] {{ $field->asSwitch ? 'is-switch' : '' }}">
        <input type="hidden" name="{{ $field->inputName }}" value="0">
        <input type="checkbox" name="{{ $field->inputName }}" value="1" w-bind="{{ $field->path }}" @if($field->readonly) disabled @endif>
        <span class="admin-check-box">
            <svg viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 6.5l2.6 2.6L10 3.4"/></svg>
        </span>
        <span>{{ $field->label }}</span>
    </label>
    @if($field->help)
        <p class="mt-1 text-xs text-[#8795a8]">{{ $field->help }}</p>
    @endif
</div>
