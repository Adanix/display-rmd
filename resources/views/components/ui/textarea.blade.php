@props([
    'name',
    'label',
    'value' => null,
    'rows' => 4,
    'required' => false,
    'help' => null,
    'error' => null,
    'dir' => null,
    'lang' => null,
    'id' => null,
    'wrapperClass' => '',
])

@php
    $textareaId = $id ?? 'field_'.str_replace(['[', ']', '.'], '_', $name);
    $errorKey = trim(str_replace(['][', '[', ']'], ['.', '.', ''], $name), '.');
    $resolvedError = $error ?? $errors->first($errorKey);
    $resolvedValue = old($errorKey, $value);
@endphp

<div class="flex flex-col gap-1.5 min-w-0 {{ $wrapperClass }}">
    <label for="{{ $textareaId }}" class="text-[15px] font-bold text-[var(--color-ink-primary)]">
        {{ $label }}
        @if ($required)
            <span class="text-[var(--color-danger-fg)]" aria-hidden="true">*</span>
        @endif
    </label>

    <textarea
        id="{{ $textareaId }}"
        name="{{ $name }}"
        rows="{{ $rows }}"
        @if ($required) required @endif
        @if ($dir) dir="{{ $dir }}" @endif
        @if ($lang) lang="{{ $lang }}" @endif
        @if ($resolvedError) aria-invalid="true" aria-describedby="{{ $textareaId }}_error" @elseif ($help) aria-describedby="{{ $textareaId }}_help" @endif
        {{ $attributes->merge([
            'class' => 'w-full px-3.5 py-2.5 text-base bg-[var(--color-surface)] text-[var(--color-ink-primary)] border rounded-[var(--radius-md)] '.($resolvedError ? 'border-[var(--color-danger-fg)]' : 'border-[var(--color-border-strong)] focus:border-[var(--color-brand-primary)]')
        ]) }}
    >{{ $resolvedValue }}</textarea>

    @if ($help && ! $resolvedError)
        <p id="{{ $textareaId }}_help" class="text-sm text-[var(--color-ink-muted)]">{{ $help }}</p>
    @endif

    @if ($resolvedError)
        <p id="{{ $textareaId }}_error" role="alert" class="text-sm font-bold text-[var(--color-danger-fg)]">{{ $resolvedError }}</p>
    @endif
</div>
