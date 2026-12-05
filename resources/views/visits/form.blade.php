<x-app-layout>
    @php
        $planned = $visit?->scheduled_at?->copy()->setTimezone('Asia/Tehran');
        $visited = $visit?->visited_at?->copy()->setTimezone('Asia/Tehran');
        $today = \App\Support\JalaliDate::fromGregorian(now('Asia/Tehran'));
        $back = $visit ? route('visits.show', [$greenhouse, $visit]) : route('greenhouses.show', $greenhouse);
        $canAddIssue = auth()->user()->hasWorkspacePermission(\App\Enums\WorkspacePermission::ManageVisitIssues);
    @endphp
    <div data-error-scope class="mx-auto w-full min-w-0 px-4 py-6 sm:px-6">
        <a href="{{ $back }}" class="inline-flex min-h-11 items-center gap-2 text-sm font-semibold text-green-800"><x-line-icon name="chevron-left" class="rotate-180" />بازگشت</a>
        <h1 class="text-2xl font-bold">{{ $scheduling ? 'برنامه‌ریزی بازدید' : ($visit?->status === 'completed' ? 'ویرایش بازدید' : 'ثبت بازدید') }}</h1>
        <p class="mt-1 text-sm text-gray-600">{{ $greenhouse->name }}</p>
        @include('visits.feedback')

        <form method="POST" enctype="multipart/form-data" action="{{ $visit ? route('visits.update', [$greenhouse, $visit]) : route('visits.store', $greenhouse) }}"
              x-data="{ submitting: false, type: @js(old('type', $visit?->type ?? 'initial')), issue: @js((string) old('follow_up_issue_id', $visit?->follow_up_issue_id ?? '')), action: @js((string) old('follow_up_action_id', $visit?->follow_up_action_id ?? '')), items: @js(array_values((array) old('items', []))), nextItem: {{ count((array) old('items', [])) }} }"
              x-on:submit="
                  if (submitting) {
                      $event.preventDefault();
                  } else if ($refs.scheduleDate && !$refs.scheduleDate.querySelector('input[name=scheduled_date]').value) {
                      $event.preventDefault();
                      $fieldError($refs.scheduleDate.querySelector('[data-error-control]'), 'تاریخ بازدید را انتخاب کنید.');
                  } else {
                      submitting = true;
                  }
              "
              x-on:pageshow.window="submitting = false"
              class="mt-5 space-y-4">
            @csrf
            @if ($visit) @method('PUT') @endif
            <input type="hidden" name="mode" value="{{ $scheduling ? 'scheduled' : 'completed' }}">
            @if ($scheduling)
                <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-4 sm:p-6">
                    <div x-ref="scheduleDate">
                        <x-jalali-calendar name="scheduled_date" label="تاریخ برنامه" :minimum="$today" :value="old('scheduled_date', $planned ? \App\Support\JalaliDate::fromGregorian($planned) : '')" />
                    </div>
                    <label class="block text-sm font-semibold">ساعت بازدید (اختیاری)
                        <input type="time" name="scheduled_time" value="{{ old('scheduled_time', $planned?->format('H:i')) }}" class="mt-2 block rounded-xl border-gray-300" dir="ltr">
                    </label>
                    <label class="block text-sm font-semibold">توضیح <span class="font-normal text-gray-600">(اختیاری)</span>
                        <textarea name="schedule_note" rows="3" maxlength="3000" class="mt-2 block w-full rounded-xl border-gray-300">{{ old('schedule_note', $visit?->schedule_note) }}</textarea>
                    </label>
                </section>
            @else
            <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-4 sm:p-6">
                <div class="grid gap-4 sm:grid-cols-2">
                    <fieldset class="min-w-0">
                        <legend class="text-sm font-semibold">نوع بازدید</legend>
                        <div class="mt-2 grid grid-cols-4 gap-1">
                            @foreach (\App\Models\Visit::TYPES as $value => $label)
                                <label class="min-w-0 cursor-pointer">
                                    <input type="radio" name="type" value="{{ $value }}" x-model="type" @checked(old('type', $visit?->type ?? 'initial') === $value) class="peer sr-only">
                                    <span class="grid min-h-11 place-items-center rounded-lg border border-gray-300 px-1 text-xs font-semibold text-gray-700 hover:bg-green-50 peer-checked:border-green-700 peer-checked:bg-green-100 peer-checked:text-green-800 peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-green-700">{{ $label }}</span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                    <x-jalali-calendar name="visit_date" label="تاریخ بازدید" :maximum="$today" :value="old('visit_date', $visited ? \App\Support\JalaliDate::fromGregorian($visited) : $today)" />
                    @if ($visited)
                        <input type="hidden" name="visit_time" value="{{ $visited->format('H:i') }}">
                    @endif
                </div>
                <div x-show="type === 'emergency'" x-cloak>
                    <label class="block text-sm font-medium">علت فوریت<textarea name="urgency_reason" x-bind:required="type === 'emergency'" rows="2" maxlength="3000" class="mt-1 block w-full rounded-lg border-gray-300">{{ old('urgency_reason', $visit?->urgency_reason) }}</textarea></label>
                </div>
                <div x-show="type === 'follow_up'" x-cloak class="grid gap-4 sm:grid-cols-2">
                    <label class="block text-sm font-medium">مشکل قبلی
                        <select name="follow_up_issue_id" x-model="issue" x-on:change="action = ''" x-bind:required="type === 'follow_up'" class="mt-1 block min-h-11 w-full rounded-lg border-gray-300">
                            <option value="">انتخاب مشکل</option>
                            @foreach ($issues as $problem)<option value="{{ $problem->id }}">{{ $problem->title }}</option>@endforeach
                        </select>
                    </label>
                    <label class="block text-sm font-medium">اقدام مرتبط (اختیاری)
                        <select name="follow_up_action_id" x-model="action" class="mt-1 block min-h-11 w-full rounded-lg border-gray-300">
                            <option value="">انتخاب اقدام</option>
                            @foreach ($issues as $problem)
                                @foreach ($problem->actions as $item)
                                    <option value="{{ $item->id }}" x-bind:hidden="issue !== '{{ $problem->id }}'" x-bind:disabled="issue !== '{{ $problem->id }}'">{{ $item->title }}</option>
                                @endforeach
                            @endforeach
                        </select>
                    </label>
                    @if ($issues->isEmpty())<p class="text-sm text-gray-600 sm:col-span-2">برای پیگیری، ابتدا یک مشکل در یکی از بازدیدهای قبلی همین گلخانه ثبت کنید.</p>@endif
                </div>
                <label class="block text-sm font-semibold">جمع‌بندی کارشناسی<textarea name="summary" required rows="3" maxlength="6000" class="mt-2 block w-full rounded-xl border-gray-300">{{ old('summary', $visit?->summary) }}</textarea></label>
            </section>

            <details class="rounded-2xl border border-gray-200 bg-white p-4 sm:p-6" @if($selectedZones || $selectedCycles || $visit?->recommendation || old('recommendation')) open @endif>
                <summary class="min-h-8 cursor-pointer font-semibold">محدوده بازدید و پیشنهاد <span class="text-xs font-normal text-gray-600">اختیاری</span></summary>
                <div class="mt-3 grid gap-4 sm:grid-cols-2">
                    @foreach (['zones' => ['سالن‌ها', $zones, 'name', $selectedZones], 'cycles' => ['دوره‌های کشت', $cycles, 'cycle_code', $selectedCycles]] as $field => [$label, $options, $display, $selected])
                        <fieldset class="min-w-0">
                            <legend class="mb-2 text-sm font-semibold">{{ $label }}</legend>
                            @forelse ($options as $option)
                                <label class="flex min-h-11 items-center gap-2 rounded-lg border-b px-2"><input type="checkbox" name="{{ $field }}[]" value="{{ $option->id }}" @checked(in_array((string) $option->id, (array) old($field, $selected), true))><bdi>{{ $option->{$display} }}</bdi></label>
                            @empty <p class="text-sm text-gray-600">هنوز موردی ثبت نشده است.</p> @endforelse
                        </fieldset>
                    @endforeach
                </div>
                <label class="mt-4 block text-sm font-medium">پیشنهاد بعدی<textarea name="recommendation" rows="2" maxlength="6000" class="mt-1 block w-full rounded-lg border-gray-300">{{ old('recommendation', $visit?->recommendation) }}</textarea></label>
            </details>

            @if ($visit?->status !== 'completed')
                @include('visits.items')
            @endif
            @endif
            <div class="sticky bottom-0 flex justify-end rounded-xl bg-white p-2 shadow-sm">
                <button type="submit" x-bind:disabled="submitting" class="workspace-button w-full sm:w-auto">
                    <span x-show="!submitting">{{ $scheduling ? 'ثبت برنامه' : ($visit?->status === 'completed' ? 'ذخیره تغییرات' : 'ثبت بازدید') }}</span>
                    <span x-show="submitting" x-cloak>در حال ذخیره…</span>
                </button>
            </div>
        </form>
    </div>
</x-app-layout>
