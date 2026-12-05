@props(['work'])

@php
    $sections = [
        'issues' => ['label' => 'مشکلات باز', 'icon' => 'layers', 'heading' => 'مشکلات در جریان', 'empty' => 'مشکل بازی در این نما وجود ندارد.'],
        'visits' => ['label' => 'موعد بازدید', 'icon' => 'calendar-days', 'heading' => 'بازدیدهای برنامه‌ریزی‌شده', 'empty' => 'هنوز موعد بازدیدی در انتظار انجام نیست.'],
        'actions' => ['label' => 'نتیجه ثبت‌نشده', 'icon' => 'clipboard-check', 'heading' => 'اقدام‌های انجام‌شده در انتظار نتیجه', 'empty' => 'اقدام انجام‌شده‌ای در انتظار ثبت نتیجه نیست.'],
    ];
    $persian = fn ($value) => str_replace(range(0, 9), mb_str_split('۰۱۲۳۴۵۶۷۸۹'), (string) $value);
    $section = $work['section'];
    $focus = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-green-700';
@endphp

<section id="worklist" data-dashboard-entry style="--entry-order: 8" x-data="{
    section: @js($section), expert: @js((string) ($work['expert']?->id ?? '')), withoutAction: @js($work['withoutAction']),
    page: @js($work['page']), counts: {}, rows: [], queues: {}, transitionRevision: 0,
    init() { this.queues = Object.freeze(JSON.parse(this.$refs.data.textContent)); this.refresh(false) },
    refresh(reset = true) {
        if (reset) this.page = 1;
        for (const [key, items] of Object.entries(this.queues)) {
            const visible = this.expert ? items.filter(item => String(item.expert_id) === this.expert) : items;
            this.counts[key] = visible.length;
            if (key === this.section) this.rows = key === 'issues' && this.withoutAction ? visible.filter(item => item.without_action) : visible;
        }
        this.page = Math.min(this.page, Math.max(1, Math.ceil(this.rows.length / 4)));
    },
    navigate(key) {
        this.transitionResults(() => {
            this.section = key;
            this.refresh();
        });
    },
    changeExpert(value) {
        this.transitionResults(() => {
            this.expert = value;
            this.refresh();
        });
    },
    toggleWithoutAction() {
        this.transitionResults(() => {
            this.withoutAction = !this.withoutAction;
            this.refresh();
        });
    },
    paginate(direction) {
        const next = this.page + direction;
        if (next < 1 || next > Math.ceil(this.rows.length / 4)) return;
        this.transitionResults(() => { this.page = next });
    },
    async transitionResults(update) {
        const revision = ++this.transitionRevision;
        const results = this.$refs.results;
        const apply = () => { update(); this.sync() };
        const opacity = getComputedStyle(results).opacity;
        results.getAnimations({ subtree: true }).forEach(animation => animation.cancel());
        if (!results.animate || matchMedia('(prefers-reduced-motion: reduce)').matches) {
            apply();
            return;
        }

        const exit = results.animate([{ opacity }, { opacity: 0 }], {
            duration: 65, easing: 'ease-in', fill: 'forwards',
        });
        await exit.finished.catch(() => {});
        if (revision !== this.transitionRevision || !results.isConnected) return;

        apply();
        await this.$nextTick();
        if (revision !== this.transitionRevision || !results.isConnected) return;

        const incoming = results.querySelectorAll(this.rows.length ? 'li' : '[data-worklist-empty]');
        incoming.forEach((row, index) => {
            row.animate(
                [{ opacity: 0, transform: 'translateY(5px)' }, { opacity: 1, transform: 'none' }],
                { duration: 120, delay: index * 22, easing: 'cubic-bezier(0.2, 0.75, 0.25, 1)', fill: 'backwards' },
            );
        });
        exit.cancel();
    },
    sync() {
        const url = new URL(location.href);
        for (const [key, value] of Object.entries({work: this.section, work_expert: this.expert, work_page: this.page > 1 ? this.page : '', work_without_action: this.withoutAction ? '1' : ''})) {
            if (value) url.searchParams.set(key, value); else url.searchParams.delete(key);
        }
        history.replaceState(history.state, '', url);
    },
    number(value) { return Number(value).toLocaleString('fa-IR') }
}" aria-labelledby="worklist-title" class="mt-6 scroll-mt-24 xl:grid xl:grid-cols-[minmax(15rem,1fr)_minmax(0,3fr)] overflow-hidden rounded-[1.5rem] border border-green-700/15 bg-white sm:mt-8">
    <script type="application/json" x-ref="data">{!! \Illuminate\Support\Js::encode($work['queues'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
    <div class="border-b border-gray-200 xl:border-b-0 xl:border-e xl:bg-gray-50 px-3.5 pb-3.5 pt-4 sm:px-5 sm:pt-5">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
            <h2 id="worklist-title" class="text-lg font-bold text-gray-900 sm:text-xl">میز کار بازدیدها</h2>
            <a href="{{ route('greenhouses.index') }}" class="inline-flex min-h-11 items-center gap-1.5 rounded-lg px-2 text-xs font-semibold text-green-800 hover:bg-green-50 {{ $focus }}">
                گلخانه‌ها <x-line-icon name="chevron-left" class="!size-4" />
            </a>
        </div>
        <nav aria-label="فهرست‌های میز کار" class="grid grid-cols-3 gap-1.5 sm:gap-2 xl:grid-cols-1">
            @foreach ($sections as $key => $item)
                <button type="button" @click="navigate('{{ $key }}')" :aria-pressed="section === '{{ $key }}'"
                    :class="section === '{{ $key }}' ? 'border-green-800 bg-green-800 text-white' : 'border-gray-200 bg-white text-gray-700 hover:border-green-800'"
                    class="grid min-w-0 content-start gap-1.5 rounded-xl border px-2 py-2.5 motion-safe:transition-colors motion-safe:duration-150 sm:px-3 xl:flex xl:flex-row-reverse xl:items-center xl:justify-between {{ $focus }}">
                    <span class="flex items-center justify-between gap-1 xl:gap-2">
                        <x-line-icon :name="$item['icon']" class="!size-4 sm:!size-5" />
                        <bdi x-text="number(counts.{{ $key }})" class="text-lg font-bold leading-none tabular-nums sm:text-2xl">{{ $persian(number_format($work['counts'][$key], thousands_separator: '٬')) }}</bdi>
                    </span>
                    <span class="text-[11px] font-semibold leading-5 sm:text-sm">{{ $item['label'] }}</span>
                </button>
            @endforeach
        </nav>
    </div>

    <div class="min-w-0 px-3.5 pb-3 pt-3 sm:px-5 sm:pb-4">
        @if ($work['experts']->count() > 1)
            <div class="mb-3 flex flex-wrap items-center gap-2 rounded-xl bg-gray-50 p-3">
                <label for="work-expert" class="col-span-2 sm:col-span-1 flex items-center gap-1.5 text-xs font-semibold text-gray-800"><x-line-icon name="users" class="!size-4 text-green-900" />کارشناس مسئول</label>
                <select id="work-expert" :value="expert" @change="changeExpert($event.target.value)" name="work_expert" class="min-h-11 min-w-0 flex-1 max-w-sm rounded-lg border-gray-300 bg-white ps-2 text-base focus:border-green-800 focus:ring-green-800 sm:text-sm">
                    <option value="">همه کارشناسان</option>
                    @foreach ($work['experts'] as $expert)
                        <option value="{{ $expert->id }}" @selected($work['expert']?->id === $expert->id)>{{ $expert->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif

        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 class="py-2 text-sm font-bold" x-text="({issues: 'مشکلات در جریان', visits: 'بازدیدهای برنامه‌ریزی‌شده', actions: 'اقدام‌های انجام‌شده در انتظار نتیجه'})[section]"></h3>
            <button x-cloak x-show="section === 'issues' && counts.issues" @click="toggleWithoutAction()" :aria-pressed="withoutAction" class="min-h-11 rounded-lg px-2 text-xs font-semibold text-green-800 hover:bg-green-50 motion-safe:transition-colors motion-safe:duration-150" x-text="withoutAction ? 'نمایش همه مشکلات' : 'فقط بدون اقدام'"></button>
        </div>
        <div x-ref="results" aria-live="polite">
            <p data-worklist-empty x-cloak x-show="!rows.length" class="rounded-xl border border-dashed border-gray-300 px-4 py-6 text-center text-sm text-gray-700" x-text="({issues: 'مشکلی با این فیلتر پیدا نشد.', visits: 'هنوز موعد بازدیدی در انتظار انجام نیست.', actions: 'اقدامی در انتظار ثبت نتیجه نیست.'})[section]"></p>
            <ul class="divide-y divide-gray-200">
                <template x-for="item in rows.slice((page - 1) * 4, page * 4)" :key="item.url">
                    <li>
                        <a :href="item.url" class="flex min-h-14 items-center justify-between gap-3 rounded-lg px-2 py-3 hover:bg-green-50 motion-safe:transition-colors motion-safe:duration-150 {{ $focus }}">
                            <div class="min-w-0 break-words">
                                <p class="text-sm font-bold" x-text="item.title"></p>
                                <p class="text-xs leading-6 text-gray-700" x-text="[section !== 'visits' ? item.greenhouse : '', section === 'issues' && item.days_open != null ? (item.days_open ? number(item.days_open) + ' روز باز' : 'ثبت امروز') : item.date?.replace(/[0-9]/g, digit => number(digit))].filter(Boolean).join(' · ')"></p>
                                <p class="text-xs leading-5 text-gray-600" x-text="item.detail"></p>
                            </div>
                            @if ($work['canRecord'])
                                <span class="sr-only" x-show="section === 'visits'">ثبت انجام بازدید</span>
                            @endif
                            <span class="shrink-0 rounded-lg px-2 py-1 text-xs font-semibold" :class="item.status === 'عقب‌افتاده' ? 'bg-amber-100 text-amber-950' : 'bg-green-50 text-green-800'" x-text="item.status"></span>
                        </a>
                    </li>
                </template>
            </ul>
        </div>
        <nav x-cloak x-show="rows.length > 4" aria-label="صفحه‌بندی میز کار" class="mt-2 flex items-center gap-3 border-t pt-2 text-sm text-green-800">
            <button @click="paginate(-1)" :disabled="page <= 1" class="min-h-11 rounded-lg px-2 enabled:hover:bg-green-50 disabled:opacity-40 motion-safe:transition-colors motion-safe:duration-150">موارد قبلی</button>
            <span x-text="number(page) + ' / ' + number(Math.ceil(rows.length / 4))"></span>
            <button @click="paginate(1)" :disabled="page * 4 >= rows.length" class="min-h-11 rounded-lg px-2 enabled:hover:bg-green-50 disabled:opacity-40 motion-safe:transition-colors motion-safe:duration-150">موارد بعدی</button>
        </nav>
    </div>
</section>
