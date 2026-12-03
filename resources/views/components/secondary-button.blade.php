<button {{ $attributes->merge(['type' => 'button', 'class' => 'workspace-button workspace-button--secondary']) }}>
    {{ $slot }}
</button>
