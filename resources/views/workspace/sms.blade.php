<x-app-layout title="پیامک">
    <div class="space-y-5 px-4 pb-20 pt-6 sm:px-6 lg:px-8">
        <x-workspace-page-heading title="پیامک" icon="layers" description="ارسال آزمایشی و یادآوری برای مالکان گلخانه">
            @if (auth()->user()->isSeniorExpert())
                <a class="inline-flex min-h-11 items-center rounded-xl border border-gray-200 px-4 text-sm font-semibold text-green-900 hover:bg-gray-50" href="{{ route('admin.sms-templates') }}">مدیریت قالب‌ها</a>
            @endif
        </x-workspace-page-heading>
        <div class="grid items-start gap-5 xl:grid-cols-2">
            <section class="min-w-0 space-y-4 rounded-2xl border border-gray-200 bg-white p-5">
                <h2 class="font-bold">نوشتن پیامک</h2>
                @if (session('greenhouse_notice')) <p role="status" class="rounded-xl bg-gray-50 p-3 text-sm text-green-900">{{ session('greenhouse_notice') }}</p> @endif
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-gray-200 p-3">
                    <div class="min-w-0">
                        <p class="text-xs font-semibold text-gray-600">گلخانه</p>
                        <p class="mt-1 break-words text-sm font-bold text-gray-900">{{ $greenhouse?->name ?? 'گلخانه‌ای انتخاب نشده است' }}</p>
                    </div>
                    <x-greenhouse-picker id="sms-greenhouse-picker" title="انتخاب گلخانه برای پیامک" :options="$greenhouses" destination="sms.index" :selected="$greenhouse">
                        @if ($greenhouse)
                            <svg aria-hidden="true" class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M3 7h17m-4-4 4 4-4 4m5 6H4m4-4-4 4 4 4"/>
                            </svg>
                        @else
                            <svg aria-hidden="true" class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                                <circle cx="11" cy="11" r="6"/><path d="m16 16 4 4"/>
                            </svg>
                        @endif
                        {{ $greenhouse ? 'تغییر گلخانه' : 'جست‌وجوی گلخانه' }}
                    </x-greenhouse-picker>
                </div>
                @if ($greenhouse && $owners->isEmpty())
                    <p class="rounded-xl bg-gray-50 p-3 text-sm text-gray-700">برای این گلخانه مالکی با شماره همراه معتبر ثبت نشده است.</p>
                    <a href="{{ route('greenhouses.show', $greenhouse) }}" class="text-sm font-semibold text-green-900 underline">باز کردن پرونده</a>
                @elseif ($greenhouse)
                    <form data-error-scope method="post" action="{{ route('greenhouses.schedule.store', $greenhouse) }}" class="grid gap-4 border-t border-gray-200 pt-4"
                        x-data="{ body: @js(old('message', '')), kind: @js(old('kind', 'sms')), owners: @js($owners->pluck('full_name', 'id')), ids: @js(collect(old('recipients', []))->filter(fn ($value) => is_scalar($value))->map(fn ($value) => (string) $value)->values()), visit: @js(old('visit_label', '')), report: @js(old('report_url', '')), greenhouse: @js($greenhouse->name), render(id) { return this.body.replace(/\{\{(customer|greenhouse|visit|report)\}\}/g, (token, key) => ({customer: this.owners[id], greenhouse: this.greenhouse, visit: this.visit, report: this.report})[key] || token); } }">
                        @csrf
                        <input type="hidden" name="sms_workspace" value="1">
                        <fieldset>
                            <legend class="mb-2 text-sm font-semibold">گیرندگان</legend>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($owners as $owner)
                                    <label class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-gray-200 px-3 text-sm hover:bg-gray-50">
                                        <input type="checkbox" name="recipients[]" value="{{ $owner->id }}" x-model="ids" class="rounded border-gray-300 text-green-800">
                                        {{ $owner->full_name }}
                                    </label>
                                @endforeach
                            </div>
                            @error('recipients') <p role="alert" class="mt-2 text-sm text-red-700">{{ $message }}</p> @enderror
                            @error('recipients.*') <p role="alert" class="mt-2 text-sm text-red-700">{{ $message }}</p> @enderror
                        </fieldset>
                        @if ($templates->isNotEmpty())
                            <label class="text-sm font-semibold">قالب پیامک
                                <select name="template_id" class="mt-2 block w-full rounded-xl border-gray-300" x-on:change="if ($event.target.value) body = $event.target.selectedOptions[0].dataset.body">
                                    <option value="">بدون قالب</option>
                                    @foreach (['قالب‌های آماده' => $templates->whereNotNull('default_key'), 'قالب‌های سفارشی' => $templates->whereNull('default_key')] as $group => $choices)
                                        @if ($choices->isNotEmpty())
                                            <optgroup label="{{ $group }}">
                                                @foreach ($choices as $template)
                                                    <option value="{{ $template->id }}" data-body="{{ $template->body }}" @selected((string) old('template_id') === (string) $template->id)>{{ $template->name }}</option>
                                                @endforeach
                                            </optgroup>
                                        @endif
                                    @endforeach
                                </select>
                            </label>
                        @endif
                        <label class="text-sm font-semibold">متن پیامک
                            <textarea name="message" x-model="body" required maxlength="1000" rows="3" class="mt-2 block w-full rounded-xl border-gray-300"></textarea>
                            @error('message') <span role="alert" class="mt-2 block text-red-700">{{ $message }}</span> @enderror
                        </label>
                        @foreach (['visit' => ['visit_label', 'زمان بازدید', 'text'], 'report' => ['report_url', 'لینک گزارش', 'url']] as $key => [$field, $label, $type])
                            <label x-cloak x-show="body.includes('{' + '{' + @js($key) + '}' + '}')" class="text-sm font-semibold">{{ $label }}
                                <input type="{{ $type }}" name="{{ $field }}" x-model="{{ $key }}" class="mt-2 block w-full rounded-xl border-gray-300">
                                @error($field) <span role="alert" class="mt-2 block text-red-700">{{ $message }}</span> @enderror
                            </label>
                        @endforeach
                        <section x-cloak x-show="body.trim()" class="space-y-2 rounded-xl bg-gray-50 p-4 text-sm">
                            <h3 class="font-semibold">پیش‌نمایش پیام</h3>
                            <p x-show="!ids.length" class="text-gray-600">برای دیدن متن نهایی یک مالک را انتخاب کنید.</p>
                            <template x-for="id in ids" :key="id">
                                <div class="border-t border-gray-200 pt-2">
                                    <p class="font-semibold text-green-900" x-text="owners[id]"></p>
                                    <p class="whitespace-pre-wrap break-words leading-7" x-text="render(id)"></p>
                                </div>
                            </template>
                        </section>
                        <label class="text-sm font-semibold">زمان ارسال
                            <select name="kind" x-model="kind" class="mt-2 block w-full rounded-xl border-gray-300">
                                <option value="sms">همین حالا</option>
                                <option value="reminder">یادآوری زمان‌دار</option>
                            </select>
                        </label>
                        <div x-cloak x-show="kind === 'reminder'" class="grid grid-cols-2 gap-3">
                            <label class="text-sm font-semibold">تاریخ شمسی
                                <input name="schedule_date" :disabled="kind !== 'reminder'" :required="kind === 'reminder'" value="{{ old('schedule_date') }}" placeholder="۱۴۰۵/۰۹/۲۰" class="mt-2 block w-full rounded-xl border-gray-300">
                                @error('schedule_date') <span role="alert" class="mt-2 block text-red-700">{{ $message }}</span> @enderror
                            </label>
                            <label class="text-sm font-semibold">ساعت تهران
                                <input type="time" name="schedule_time" :disabled="kind !== 'reminder'" :required="kind === 'reminder'" value="{{ old('schedule_time') }}" class="mt-2 block w-full rounded-xl border-gray-300">
                                @error('schedule_time') <span role="alert" class="mt-2 block text-red-700">{{ $message }}</span> @enderror
                            </label>
                        </div>
                        <button class="min-h-11 justify-self-start rounded-xl bg-green-800 px-4 text-sm font-semibold text-white hover:bg-green-900" x-text="kind === 'sms' ? 'ارسال آزمایشی' : 'ثبت یادآوری'">ارسال آزمایشی</button>
                    </form>
                @endif
            </section>
            @if ($history)
                <section class="min-w-0 rounded-2xl border border-gray-200 bg-white p-5">
                    <h2 class="font-bold">تاریخچهٔ پیامک</h2>
                    <ul class="mt-3 divide-y divide-gray-200">
                        @forelse ($history as $item)
                            @php($time = ($item->processed_at ?? $item->scheduled_at)->copy()->tz('Asia/Tehran'))
                            <li class="py-3 text-sm">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="font-semibold">{{ $item->recipient?->full_name ?? 'گیرندهٔ پیشین' }}</span>
                                    <span class="rounded-lg bg-gray-50 px-2 py-1 text-xs text-green-900">{{ \App\Models\GreenhouseSchedule::STATUSES[$item->status] }}</span>
                                </div>
                                <p class="mt-1 text-gray-700">{{ $item->title ? $item->title.' · ' : '' }}{{ $item->greenhouse?->name }} · <bdi>{{ \App\Support\JalaliDate::fromGregorian($time) }} {{ $time->format('H:i') }}</bdi></p>
                                @if ($item->status === 'failed')
                                    <p class="mt-1 text-red-800">ارسال آزمایشی انجام نشد.</p>
                                @elseif ($item->status === 'cancelled')
                                    <p class="mt-1 text-gray-600">ارسال لغو شد. برای یادآوری‌های خودکار، ارتباط مالک و دسترسی کارشناس دوباره بررسی می‌شود.</p>
                                @endif
                            </li>
                        @empty
                            <li class="py-5 text-sm text-gray-600">هنوز پیامکی ثبت نشده است.</li>
                        @endforelse
                    </ul>
                    {{ $history->links() }}
                </section>
            @endif
        </div>
    </div>
</x-app-layout>
