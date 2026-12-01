@if (session('status'))
    <p role="status" class="rounded-xl border border-green-200 bg-green-50 p-3 text-sm font-semibold text-green-900">{{ session('status') }}</p>
@endif
@if ($errors->any())
    <ul role="alert" class="list-inside list-disc rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-800">
        @foreach ($errors->all() as $error)
            <li>{{ $error }}</li>
        @endforeach
    </ul>
@endif
