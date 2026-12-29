@props([
    'name',
    'label',
    'type' => 'text',
    'value' => null,
    'required' => false,
    'help' => null,
    'error' => null,
    'autocomplete' => null,
    'id' => null,
    'wrapperClass' => '',
])

@php
    $inputId = $id ?? 'field_'.str_replace(['[', ']', '.'], '_', $name);
    $errorKey = trim(str_replace(['][', '[', ']'], ['.', '.', ''], $name), '.');
    $resolvedError = $error ?? $errors->first($errorKey);
    $resolvedValue = $type === 'password' ? '' : old($errorKey, $value);
@endphp

<div class="flex flex-col gap-1.5 min-w-0 {{ $wrapperClass }}">
    <label for="{{ $inputId }}" class="text-[15px] font-bold text-[var(--color-ink-primary)]">
        {{ $label }}
        @if ($required)
            <span class="text-[var(--color-danger-fg)]" aria-hidden="true">*</span>
        @endif
    </label>

    <input
        id="{{ $inputId }}"
        name="{{ $name }}"
        type="{{ $type }}"
        value="{{ $resolvedValue }}"
        @if ($required) required @endif
        @if ($autocomplete) autocomplete="{{ $autocomplete }}" @endif
        @if ($resolvedError) aria-invalid="true" aria-describedby="{{ $inputId }}_error" @elseif ($help) aria-describedby="{{ $inputId }}_help" @endif
        {{ $attributes->merge([
            'class' => 'w-full min-h-12 px-3.5 py-2.5 text-base bg-[var(--color-surface)] text-[var(--color-ink-primary)] border rounded-[var(--radius-md)] transition-colors disabled:bg-[var(--color-neutral-bg)] disabled:cursor-not-allowed '.($resolvedError ? 'border-[var(--color-danger-fg)] bg-[var(--color-danger-bg)]/30' : 'border-[var(--color-border-strong)] focus:border-[var(--color-brand-primary)]')
        ]) }}
    >

    @if ($help && ! $resolvedError)
        <p id="{{ $inputId }}_help" class="text-sm text-[var(--color-ink-muted)]">{{ $help }}</p>
    @endif

    @if ($resolvedError)
        <p id="{{ $inputId }}_error" role="alert" class="text-sm font-bold text-[var(--color-danger-fg)]">{{ $resolvedError }}</p>
    @endif
</div>
