<button {{ $attributes->merge(['type' => 'submit', 'class' => 'workspace-button']) }}>
    {{ $slot }}
</button>
