<x-app-layout>
    <x-slot:title>مدیریت دستیار</x-slot:title>
    <div class="mx-auto grid max-w-5xl gap-5 px-4 py-6 sm:px-6">
        <header class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-gray-200 bg-white p-4 sm:p-6">
            <div class="flex items-center gap-3">
                <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-green-50 text-green-800"><x-line-icon name="sliders-horizontal" /></span>
                <h1 class="text-xl font-bold text-gray-900 sm:text-2xl">مدیریت دستیار</h1>
            </div>
            <a class="inline-flex min-h-11 items-center gap-2 rounded-lg border border-gray-200 px-3 text-sm font-semibold text-green-800 hover:bg-green-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-green-700" href="{{ route('assistant.sources') }}"><x-line-icon name="database" class="!size-4" />مدیریت منابع</a>
        </header>
        @if (session('assistant_status'))<p role="status" class="rounded-xl border border-green-200 bg-green-50 p-3 text-sm">{{ session('assistant_status') }}</p>@endif

        <section class="grid gap-4 rounded-2xl border border-gray-200 bg-white p-4 sm:p-6" aria-labelledby="usage-heading">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="usage-heading" class="text-lg font-bold">مصرف همین سامانه</h2>
                <nav aria-label="بازه نمودار" class="flex flex-wrap gap-1 rounded-xl border border-gray-200 p-1">
                    @foreach ([7 => '۷ روز', 30 => '۳۰ روز', 'all' => 'از ابتدا'] as $value => $label)
                        <a @if($value === $days) aria-current="page" @endif href="{{ route('admin.assistant', ['days' => $value]) }}" class="inline-flex min-h-11 items-center rounded-lg px-3 text-sm font-semibold text-green-800 hover:bg-green-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-green-700 aria-[current=page]:bg-green-100">{{ $label }}</a>
                    @endforeach
                </nav>
            </div>
            <dl class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                @foreach (['requests' => 'درخواست', 'embedding' => 'توکن امبدینگ', 'input' => 'توکن ورودی پاسخ', 'output' => 'توکن خروجی پاسخ'] as $field => $label)
                    <div class="rounded-xl border border-gray-200 p-3">
                        <dt class="text-xs text-gray-700">{{ $label }}</dt>
                        <dd class="mt-1 break-words text-xl font-bold tabular-nums">{{ number_format($series->sum($field)) }}</dd>
                    </div>
                @endforeach
            </dl>
            <p class="text-sm text-gray-700">درخواست‌های ناموفق · {{ number_format($series->sum('errors')) }}</p>
            @if ($series->sum('requests'))
                @if ($series->count() > $chartSeries->count())
                    <p class="text-xs leading-6 text-gray-600">در نمودار، چند روز در هر ستون تجمیع شده‌اند.</p>
                @endif
                @foreach (['requests' => 'درخواست‌ها', 'tokens' => 'مصرف توکن'] as $chart => $title)
                    @php($peak = max(1, $chartSeries->max(fn ($day) => $chart === 'requests' ? $day['requests'] : $day['embedding'] + $day['input'] + $day['output'])))
                    <figure class="grid gap-2 rounded-xl border border-gray-100 p-3" aria-hidden="true">
                        <figcaption class="text-sm font-bold">{{ $title }}</figcaption>
                        <div class="flex h-24 items-end gap-[2px] border-b border-gray-200 sm:gap-1">
                            @foreach ($chartSeries as $day)
                                @php($parts = $chart === 'requests' ? ['requests' => 'bg-green-800'] : ['embedding' => 'bg-green-600/65', 'input' => 'bg-green-800', 'output' => 'bg-stone-400'])
                                <div class="flex h-full min-w-0 flex-1 flex-col items-center justify-end" title="{{ $day['label'] }} · {{ implode(' / ', array_map(fn ($field) => number_format($day[$field]), array_keys($parts))) }}">
                                    @foreach ($parts as $field => $color)
                                        <div class="w-full max-w-9 {{ $color }}" style="height: {{ 100 * $day[$field] / $peak }}%"></div>
                                    @endforeach
                                </div>
                            @endforeach
                        </div>
                        <div class="flex justify-between text-xs text-gray-600"><span>{{ $series->first()['label'] }}</span><span>{{ $series->last()['label'] }}</span></div>
                        @if ($chart === 'tokens')
                            <div class="flex flex-wrap gap-3 text-xs text-gray-700">
                                @foreach (['bg-green-600/65' => 'امبدینگ', 'bg-green-800' => 'ورودی پاسخ', 'bg-stone-400' => 'خروجی پاسخ'] as $color => $label)
                                    <span class="inline-flex items-center gap-1"><span class="size-2 rounded-full {{ $color }}"></span>{{ $label }}</span>
                                @endforeach
                            </div>
                        @endif
                    </figure>
                @endforeach
                <details>
                    <summary class="min-h-11 cursor-pointer py-3 text-sm font-semibold text-green-950">جزئیات روزانه</summary>
                    <ul class="grid gap-2">
                        @foreach ($series->reverse() as $day)
                            <li class="grid gap-1 rounded-lg bg-gray-50 p-3 text-sm sm:grid-cols-2">
                                <strong>{{ $day['label'] }}</strong><span>{{ $day['requests'] }} درخواست · {{ $day['errors'] }} ناموفق</span>
                                <span>{{ $day['embedding'] }} توکن امبدینگ</span><span>{{ $day['input'] }} ورودی و {{ $day['output'] }} خروجی پاسخ</span>
                            </li>
                        @endforeach
                    </ul>
                </details>
            @else
                <p class="rounded-xl bg-gray-50 p-4 text-sm text-gray-700">در این بازه هنوز مصرفی ثبت نشده است.</p>
            @endif
            @if ($byModel->isNotEmpty())
                <details>
                    <summary class="min-h-11 cursor-pointer py-3 text-sm font-semibold text-green-950">مصرف به تفکیک مدل</summary>
                    <ul class="grid gap-2">
                        @foreach ($byModel as $modelUsage)
                            <li class="grid min-w-0 gap-1 rounded-lg bg-gray-50 p-3 text-sm sm:grid-cols-2">
                                <strong class="break-all"><bdi>{{ $modelUsage->model }}</bdi> · {{ $modelUsage->operation === 'embedding' ? 'امبدینگ' : 'پاسخ' }}</strong>
                                <span>{{ number_format($modelUsage->requests) }} درخواست · {{ number_format($modelUsage->input) }} توکن ورودی · {{ number_format($modelUsage->output) }} توکن خروجی</span>
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif
            @if ($byExpert->isNotEmpty())
                <details>
                    <summary class="min-h-11 cursor-pointer py-3 text-sm font-semibold text-green-950">مصرف به تفکیک کارشناس</summary>
                    <ul class="grid gap-2">
                        @foreach ($byExpert as $actor)
                            <li class="grid gap-1 rounded-lg bg-gray-50 p-3 text-sm sm:grid-cols-2">
                                <strong>{{ $actor->name ?? 'پردازش خودکار یا حساب حذف‌شده' }}</strong>
                                <span>{{ number_format((int) $actor->requests) }} درخواست · {{ number_format((int) $actor->tokens) }} توکن</span>
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </section>

        <section x-data="assistantHealth" data-health-url="{{ route('admin.assistant.health', [], false) }}"
            class="grid gap-4 rounded-2xl border border-gray-200 bg-white p-4 sm:p-6" aria-labelledby="connection-heading">
            <p x-show="recovered" x-cloak role="status" class="rounded-lg bg-green-50 p-3 text-sm font-semibold text-green-950">خطای امبدینگ برطرف شد و پردازش دوباره انجام شد.</p>
            <h2 id="connection-heading" class="text-lg font-bold">اتصال و بانک دانش</h2>
            <div class="grid gap-2 text-sm">
                <p>{{ number_format($ready) }} منبع دارای امبدینگ · {{ number_format($waiting) }} منبع در انتظار</p>
                <p class="text-gray-700">آخرین اجرای زمان‌بند · {{ $lastSync ? \App\Support\JalaliDate::fromGregorian($lastSync->copy()->setTimezone('Asia/Tehran')).'، '.$lastSync->copy()->setTimezone('Asia/Tehran')->format('H:i') : 'هنوز اجرا نشده' }}</p>
                @if ($lastSync?->lt(now()->subMinutes(3)))
                    <p role="status" class="rounded-lg bg-amber-50 p-3 text-amber-950">زمان‌بند بیش از سه دقیقه اجرا نشده است.</p>
                @endif
                @if ($rebuilding)<p class="rounded-lg bg-green-50 p-3 text-green-800">در حال آماده‌سازی بردارهای مدل جدید. جست‌وجوی واژه‌ای فعال است.</p>@endif
                @if (!$embeddingConfigured)<p class="rounded-lg bg-amber-50 p-3 text-amber-950">برای پردازش منابع در انتظار، کلید امبدینگ را ثبت کنید.</p>@endif
                @foreach ($embeddingErrors as $failure)
                    <p role="status" class="rounded-lg bg-red-50 p-3 text-red-950">{{ number_format($failure->total) }} منبع · {{ \App\Services\AssistantGateway::errorLabel($failure->embedding_error) }}</p>
                @endforeach
                @if ($recovered)
                    <p role="status" class="rounded-lg bg-green-50 p-3 text-green-950">خطای امبدینگ {{ number_format($recovered) }} منبع در ۲۴ ساعت گذشته برطرف شد.</p>
                @endif
            </div>
            <form method="POST" action="{{ route('admin.assistant.update') }}" class="grid gap-3">
                @csrf
                @method('PUT')
                <div class="grid gap-3 md:grid-cols-2">
                    @foreach (['answer' => 'مدل پاسخ', 'embedding' => 'مدل امبدینگ'] as $operation => $label)
                        @php($keyField = $operation === 'answer' ? 'api_key' : 'embedding_api_key')
                        <fieldset class="grid min-w-0 gap-3 rounded-xl border border-gray-200 px-3 pb-3 pt-2">
                            <legend class="px-1 font-bold">{{ $label }}</legend>
                            <label class="grid gap-1 text-sm font-semibold">نشانی پایه API
                                <input type="url" dir="ltr" name="{{ $operation }}_url" value="{{ old($operation.'_url', $connections[$operation]['url']) }}" required maxlength="200" class="min-h-11 min-w-0 rounded-lg border-gray-300 text-sm font-normal focus:border-green-700 focus:ring-green-700">
                                @error($operation.'_url')<span role="alert" class="text-red-800">{{ $message }}</span>@enderror
                            </label>
                            <label class="grid gap-1 text-sm font-semibold">شناسه دقیق مدل
                                <input type="text" dir="ltr" name="{{ $operation }}_model" value="{{ old($operation.'_model', $connections[$operation]['model']) }}" required maxlength="64" class="min-h-11 min-w-0 rounded-lg border-gray-300 text-sm font-normal focus:border-green-700 focus:ring-green-700">
                                @error($operation.'_model')<span role="alert" class="text-red-800">{{ $message }}</span>@enderror
                            </label>
                            @if ($operation === 'answer')
                                <label class="grid gap-1 text-sm font-semibold">نوع API
                                    <select name="answer_protocol" class="min-h-11 rounded-lg border-gray-300 text-sm font-normal focus:border-green-700 focus:ring-green-700">
                                        <option value="responses" @selected(old('answer_protocol', $connections['answer']['protocol']) === 'responses')>Responses</option>
                                        <option value="chat" @selected(old('answer_protocol', $connections['answer']['protocol']) === 'chat')>Chat Completions</option>
                                    </select>
                                </label>
                            @else
                                <label class="grid gap-1 text-sm font-semibold">ابعاد بردار
                                    <input type="number" name="embedding_dimensions" value="{{ old('embedding_dimensions', $connections['embedding']['dimensions']) }}" required min="1" max="4096" class="min-h-11 rounded-lg border-gray-300 text-sm font-normal focus:border-green-700 focus:ring-green-700">
                                    @error('embedding_dimensions')<span role="alert" class="text-red-800">{{ $message }}</span>@enderror
                                </label>
                            @endif
                            <label class="grid gap-1 text-sm font-semibold">کلید {{ $label }}
                                <input type="password" name="{{ $keyField }}" dir="ltr" autocomplete="new-password" spellcheck="false" maxlength="512" class="min-h-11 min-w-0 rounded-lg border-gray-300 focus:border-green-700 focus:ring-green-700">
                                @error($keyField)<span role="alert" class="text-red-800">{{ $message }}</span>@enderror
                            </label>
                            @if ($operation === 'answer')
                                <p class="text-xs text-gray-700">کلید {{ $configured ? 'ثبت شده' : 'ثبت نشده' }} · نسخهٔ پرامپت {{ config('assistant.prompt_version') }}</p>
                            @else
                                <p class="text-xs text-gray-700">{{ $separateEmbeddingKey ? 'کلید جداگانه ثبت شده' : ($embeddingConfigured ? 'از کلید مشترک استفاده می‌کند' : 'کلید امبدینگ ثبت نشده') }}</p>
                            @endif
                            @if ($latest = $lastByOperation[$operation])
                                <p class="text-xs leading-6 text-gray-700">آخرین درخواست · {{ $latest->successful ? 'موفق' : \App\Services\AssistantGateway::errorLabel($latest->error_code) }}
                                    @if($latest->duration_ms !== null) · {{ number_format($latest->duration_ms) }} ms @endif
                                </p>
                            @endif
                        </fieldset>
                    @endforeach
                </div>
                <p class="text-xs leading-6 text-gray-700">کادر کلید خالی، کلید قبلی را برای همان دامنه حفظ می‌کند. برای دو نشانی متفاوت، کلید هر اتصال را جدا وارد کنید.</p>
                @if ($separateEmbeddingKey)
                    <label class="inline-flex min-h-11 w-fit items-center gap-2 text-sm font-medium">
                        <input type="checkbox" name="use_shared_embedding_key" value="1" class="rounded border-gray-400 text-green-800 focus:ring-green-700"> حذف کلید جداگانه و استفاده از کلید مشترک
                    </label>
                @endif
                <button class="min-h-11 rounded-xl bg-green-800 px-4 text-sm font-bold text-white sm:w-fit">ذخیره تنظیمات اتصال</button>
            </form>
            @if ($configured || $embeddingConfigured)
                <form method="POST" action="{{ route('admin.assistant.test') }}" class="flex flex-wrap gap-2">
                    @csrf
                    @if ($configured)
                        <button type="submit" name="operation" value="answer" class="min-h-11 rounded-xl border border-green-800 px-4 text-sm font-bold text-green-950">آزمون مدل پاسخ</button>
                    @endif
                    @if ($embeddingConfigured)
                        <button type="submit" name="operation" value="embedding" class="min-h-11 rounded-xl border border-green-800 px-4 text-sm font-bold text-green-950">آزمون امبدینگ</button>
                    @endif
                </form>
            @endif
        </section>
    </div>
</x-app-layout>
