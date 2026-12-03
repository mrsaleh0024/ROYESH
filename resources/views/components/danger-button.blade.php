<button {{ $attributes->merge(['type' => 'submit', 'class' => 'workspace-button workspace-button--danger']) }}>
    {{ $slot }}
</button>
