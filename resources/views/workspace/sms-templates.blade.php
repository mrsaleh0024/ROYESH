<x-app-layout title="قالب‌های پیامک">
    <div class="space-y-5 px-4 pb-20 pt-6 sm:px-6 lg:px-8">
        <x-workspace-page-heading title="قالب‌های پیامک" icon="layers" description="متن‌های آماده برای ارسال و یادآوری" />
        <div class="grid items-start gap-5 lg:grid-cols-[minmax(15rem,1fr)_minmax(0,2fr)]">
            <aside class="space-y-3 rounded-2xl border border-gray-200 bg-white p-4">
                <a class="inline-flex min-h-11 items-center gap-2 rounded-xl px-3 font-semibold text-green-800 hover:bg-gray-50" href="{{ route('admin.sms-templates') }}">＋ قالب جدید</a>
                @forelse ($templates as $template)
                    <a @if ($selected?->id === $template->id) aria-current="page" @endif class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-gray-200 px-4 py-3 text-sm hover:bg-gray-50 aria-[current=page]:border-green-900" href="{{ route('admin.sms-templates', ['template' => $template->id, 'page' => $templates->currentPage()]) }}">
                        {{ $template->name }}
                        @if ($template->default_key)
                            <span class="text-xs text-gray-600">پیش‌فرض</span>
                        @endif
                    </a>
                @empty
                    <p class="text-sm text-gray-600">هنوز قالبی ثبت نشده است.</p>
                @endforelse
                {{ $templates->links() }}
            </aside>
            <form class="space-y-5 rounded-2xl border border-gray-200 bg-white p-5 sm:p-6" method="post" action="{{ $selected ? route('admin.sms-templates.update', $selected->id) : route('admin.sms-templates.store') }}"
                x-data="{ body: @js(old('body', $selected?->body ?? '')), variables: @js($variables), insert(key) { const field = this.$refs.body; const position = field.selectionStart; const token = '{' + '{' + key + '}' + '}'; this.body = this.body.slice(0, position) + token + this.body.slice(field.selectionEnd); this.$nextTick(() => { field.focus(); field.setSelectionRange(position + token.length, position + token.length); }); }, preview() { return Object.entries(this.variables).reduce((text, [key, sample]) => text.replaceAll('{' + '{' + key + '}' + '}', sample[1]), this.body); } }">
                @csrf
                @if ($selected) @method('PUT') @endif
                <h2 class="text-lg font-bold text-gray-900">{{ $selected ? 'ویرایش قالب' : 'ساخت قالب' }}</h2>
                @if (session('sms_notice')) <p role="status" class="text-sm text-green-800">{{ session('sms_notice') }}</p> @endif
                <div>
                    <label for="sms-template-name" class="mb-2 block text-sm font-semibold">نام قالب</label>
                    <input id="sms-template-name" name="name" maxlength="100" required value="{{ old('name', $selected?->name) }}" class="w-full rounded-xl border-gray-300">
                    @error('name') <p class="mt-2 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="sms-template-body" class="mb-2 block text-sm font-semibold">متن پیامک</label>
                    <textarea id="sms-template-body" name="body" x-ref="body" x-model="body" rows="4" maxlength="1000" required class="w-full rounded-xl border-gray-300">{{ old('body', $selected?->body) }}</textarea>
                    @error('body') <p class="mt-2 text-sm text-red-700">{{ $message }}</p> @enderror
                    <div class="mt-2 flex flex-wrap gap-2">
                        @foreach ($variables as $key => [$label])
                            <button type="button" class="min-h-11 rounded-xl border border-gray-200 px-3 text-sm text-green-800 hover:bg-gray-50" x-on:click="insert(@js($key))">{{ $label }}</button>
                        @endforeach
                    </div>
                </div>
                <section class="rounded-xl border border-gray-200 bg-gray-50 p-4">
                    <h3 class="text-sm font-semibold text-green-900">پیش‌نمایش با اطلاعات نمونه</h3>
                    <p class="mt-2 whitespace-pre-wrap break-words text-sm leading-7 text-gray-700" x-text="preview() || 'متن پیامک اینجا نمایش داده می‌شود.'"></p>
                </section>
                <button class="min-h-11 rounded-xl bg-green-800 px-5 text-sm font-semibold text-white hover:bg-green-900">ذخیره قالب</button>
            </form>
        </div>
    </div>
</x-app-layout>
