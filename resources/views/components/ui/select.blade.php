@props([
    'name',
    'label',
    'options' => [],
    'value' => null,
    'required' => false,
    'help' => null,
    'error' => null,
    'placeholder' => null,
    'id' => null,
    'wrapperClass' => '',
])

@php
    $selectId = $id ?? 'field_'.str_replace(['[', ']', '.'], '_', $name);
    $errorKey = trim(str_replace(['][', '[', ']'], ['.', '.', ''], $name), '.');
    $resolvedError = $error ?? $errors->first($errorKey);
    $selected = (string) old($errorKey, $value ?? '');
@endphp

<div class="flex flex-col gap-1.5 min-w-0 {{ $wrapperClass }}">
    <label for="{{ $selectId }}" class="text-[15px] font-bold text-[var(--color-ink-primary)]">
        {{ $label }}
        @if ($required)
            <span class="text-[var(--color-danger-fg)]" aria-hidden="true">*</span>
        @endif
    </label>

    <select
        id="{{ $selectId }}"
        name="{{ $name }}"
        @if ($required) required @endif
        @if ($resolvedError) aria-invalid="true" aria-describedby="{{ $selectId }}_error" @elseif ($help) aria-describedby="{{ $selectId }}_help" @endif
        {{ $attributes->merge([
            'class' => 'w-full min-h-12 px-3.5 py-2.5 text-base bg-[var(--color-surface)] text-[var(--color-ink-primary)] border rounded-[var(--radius-md)] '.($resolvedError ? 'border-[var(--color-danger-fg)]' : 'border-[var(--color-border-strong)] focus:border-[var(--color-brand-primary)]')
        ]) }}
    >
        @if ($placeholder !== null)
            <option value="">{{ $placeholder }}</option>
        @endif
        @foreach ($options as $optValue => $optLabel)
            <option value="{{ $optValue }}" @selected($selected === (string) $optValue)>{{ $optLabel }}</option>
        @endforeach
    </select>

    @if ($help && ! $resolvedError)
        <p id="{{ $selectId }}_help" class="text-sm text-[var(--color-ink-muted)]">{{ $help }}</p>
    @endif

    @if ($resolvedError)
        <p id="{{ $selectId }}_error" role="alert" class="text-sm font-bold text-[var(--color-danger-fg)]">{{ $resolvedError }}</p>
    @endif
</div>
