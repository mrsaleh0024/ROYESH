@props(['messages', 'field' => null])

@if ($messages)
    <ul role="alert" @if ($field) data-field-error="{{ $field }}" @endif {{ $attributes->merge(['class' => 'text-sm text-red-600 space-y-1']) }}>
        @foreach ((array) $messages as $message)
            <li>{{ $message }}</li>
        @endforeach
    </ul>
@endif
