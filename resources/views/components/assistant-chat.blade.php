<section x-data="assistantChat" @assistant-open.window="openChat($event.detail)"
    data-chat-endpoint="{{ route('assistant.chat', [], false) }}"
    data-storage-key="assistant-chat:v1:{{ auth()->id() }}:{{ hash('sha256', session()->getId()) }}"
    class="assistant-panel grid min-w-0 overflow-hidden bg-white" aria-labelledby="assistant-dialog-title">
    <header class="flex items-center justify-between gap-3 border-b border-gray-200 px-4 py-3 sm:px-5">
        <div class="flex min-w-0 items-center gap-3">
            <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-green-50 text-green-700"><x-line-icon name="bot" /></span>
            <div class="min-w-0">
                <h2 id="assistant-dialog-title" class="font-bold text-gray-900">دستیار {{ config('branding.name') }}</h2>
                <p x-text="contextName || 'جست‌وجو در پرونده‌های گلخانه‌ها'" class="break-words text-xs leading-6 text-gray-600"></p>
            </div>
        </div>
        <div class="flex shrink-0 items-center gap-1">
            <button type="button" @click="newChat" aria-label="گفت‌وگوی جدید" title="گفت‌وگوی جدید" class="inline-flex min-h-11 items-center gap-1 rounded-lg px-2 text-xs font-bold text-green-700 hover:bg-green-50">
                <span aria-hidden="true" class="text-lg leading-none">+</span><span class="hidden sm:inline">گفت‌وگوی جدید</span><span class="sm:hidden">جدید</span>
            </button>
            <button type="button" @click="closeChat" title="بستن گفت‌وگو" aria-label="بستن گفت‌وگو" class="grid size-11 place-items-center rounded-lg text-gray-600 hover:bg-gray-100"><x-line-icon name="x" /></button>
        </div>
    </header>
    <div x-ref="thread" aria-label="پیام‌های گفت‌وگو" class="grid min-h-0 content-start gap-5 overflow-y-auto overscroll-contain bg-gray-50 p-4 sm:p-6">
        <div x-show="!messages.length && !busy" class="grid gap-2 rounded-2xl bg-white p-4">
            <h3 class="text-sm font-bold text-gray-900">چه چیزی را بررسی کنیم؟</h3>
            <p x-show="!contextName" class="text-sm leading-7 text-gray-600">دربارهٔ موارد مشابه یا نتیجهٔ اقدام‌ها در گلخانه‌ها بپرسید.</p>
            <button x-show="contextName && canSeeHistory" type="button" @click="send('تاریخچه این گلخانه و موارد باز چیست؟', 'history')" class="min-h-11 w-fit rounded-lg bg-green-50 px-3 text-start text-sm font-semibold text-green-700 hover:bg-green-100">تاریخچه و مشکلات باز</button>
        </div>
        <template x-for="(turn, index) in messages" :key="index">
            <div data-chat-turn tabindex="-1" role="group" aria-label="پرسش و پاسخ" class="grid min-w-0 gap-3 outline-none">
                <p x-text="turn.question" class="max-w-[90%] justify-self-start whitespace-pre-wrap break-words rounded-2xl rounded-tr-sm bg-green-700 px-4 py-3 text-sm leading-7 text-white"></p>
                <div class="grid min-w-0 gap-3 rounded-2xl rounded-tl-sm border border-gray-200 bg-white p-4 sm:p-5">
                    <p class="flex items-center gap-2 text-sm font-bold text-green-700"><x-line-icon name="bot" /> دستیار {{ config('branding.name') }}</p>
                    <template x-if="!turn.result.findings?.length">
                        <p x-text="turn.result.text" class="whitespace-pre-wrap break-words text-sm leading-8 text-gray-800"></p>
                    </template>
                    <template x-if="turn.result.findings?.length">
                        <div class="grid gap-2">
                            <template x-for="(finding, findingIndex) in turn.result.findings" :key="findingIndex">
                                <p class="break-words text-sm leading-8 text-gray-800">
                                    <span x-text="finding.text"></span>
                                    <template x-for="number in finding.sources" :key="number">
                                        <button type="button" @click="showEvidence(index, number)" :aria-label="'مشاهده شاهد ' + number" x-text="number" class="mx-0.5 inline-flex min-h-8 min-w-8 items-center justify-center rounded-lg bg-green-100 px-1.5 text-xs font-bold text-green-800 hover:bg-green-100"></button>
                                    </template>
                                </p>
                            </template>
                            <p x-show="turn.result.confidence" class="text-xs leading-6 text-gray-600">میزان اتکا · <span x-text="turn.result.confidence"></span></p>
                            <p x-show="turn.result.question" x-text="turn.result.question" class="rounded-lg bg-green-50 p-3 text-sm font-medium leading-7 text-green-800"></p>
                        </div>
                    </template>
                    <template x-if="relatedFiles(turn.result.cards).length > 1">
                        <div class="grid gap-2 border-t border-gray-100 pt-3">
                            <p class="text-xs font-bold text-gray-700">گلخانه‌های مرتبط</p>
                            <div class="flex flex-wrap gap-2">
                                <template x-for="file in relatedFiles(turn.result.cards)" :key="file.file_url">
                                    <a :href="localUrl(file.file_url)" class="inline-flex min-h-11 max-w-full items-center gap-2 rounded-lg bg-green-50 px-3 text-sm font-semibold text-green-800 hover:bg-green-100"><x-line-icon name="greenhouse" class="shrink-0" /><span x-text="file.name" class="min-w-0 break-words"></span></a>
                                </template>
                            </div>
                        </div>
                    </template>
                    <template x-if="turn.result.cards.length">
                        <div class="grid min-w-0 gap-2 border-t border-gray-100 pt-3">
                            <h3 class="text-xs font-bold text-gray-700">شواهد و منابع</h3>
                            <template x-for="card in turn.result.cards" :key="card.number">
                                <details :data-evidence="index + '-' + card.number" class="min-w-0 rounded-xl border border-green-100 bg-green-50/60">
                                    <summary class="min-h-11 cursor-pointer break-words px-3 py-2 text-sm font-semibold leading-7 text-green-800">
                                        <span class="ms-1" x-text="'[' + card.number + ']'"></span>
                                        <span x-text="card.title || ({issue: 'مشکل و اقدام', visit: 'بازدید', report: 'گزارش', lab: 'آزمایش'}[card.kind] ?? 'شاهد')"></span>
                                        <span class="font-normal text-gray-700" x-text="' · ' + (card.reference?.name ?? 'مورد بی‌نام')"></span>
                                    </summary>
                                    <div class="grid gap-2 border-t border-green-100 p-3 text-sm leading-7 text-gray-800">
                                        <p x-show="card.reference" class="text-xs text-gray-700"><bdi x-text="card.reference?.code"></bdi> <span x-text="card.reference?.date"></span></p>
                                        <p x-show="card.facts.confirmed_experience" class="text-xs font-bold text-green-700">تجربه تأییدشده</p>
                                        <dl class="grid gap-1">
                                            <template x-for="[field, label] in Object.entries({crop: 'محصول', growth: 'مرحله رشد', variety: 'رقم', substrate: 'بستر', structure: 'سازه', season: 'فصل', climate: 'اقلیم', observations: 'علائم و شرایط', lab_test: 'آزمایش', lab_result: 'نتیجه آزمایش', conclusion: 'جمع‌بندی', recommendation: 'توصیه'})" :key="field">
                                                <div x-show="[card.facts[field]].flat().filter(Boolean).length">
                                                    <dt class="inline font-bold" x-text="label"></dt>
                                                    <dd class="inline break-words" x-text="' · ' + [card.facts[field]].flat().filter(Boolean).join('، ')"></dd>
                                                </div>
                                            </template>
                                        </dl>
                                        <p x-show="card.differences.length" x-text="'تفاوت شرایط · ' + card.differences.join('، ')"></p>
                                        <template x-for="(action, actionIndex) in (card.facts.actions ?? [])" :key="actionIndex">
                                            <div class="rounded-lg bg-white p-3">
                                                <p class="font-bold" x-text="(action.action.join('، ') || 'اقدام ثبت‌شده') + ' · ' + action.status"></p>
                                                <p x-text="'نتیجه · ' + (action.result.join('، ') || 'نامشخص')"></p>
                                                <p x-show="action.evaluation_days !== null" x-text="action.evaluation_days + ' روز تا ارزیابی'"></p>
                                            </div>
                                        </template>
                                        <template x-if="card.reference">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <a :href="localUrl(card.reference.url)" class="inline-flex min-h-11 items-center gap-2 rounded-lg bg-green-700 px-3 font-bold text-white hover:bg-green-600">باز کردن منبع <x-line-icon name="arrow-left" /></a>
                                                <a :href="localUrl(card.reference.file_url)" class="inline-flex min-h-11 items-center rounded-lg px-2 font-semibold text-green-800 underline underline-offset-4">پرونده گلخانه</a>
                                            </div>
                                        </template>
                                    </div>
                                </details>
                            </template>
                        </div>
                    </template>
                    <a x-show="turn.result.history_url" :href="localUrl(turn.result.history_url)" class="inline-flex min-h-11 w-fit items-center text-sm font-bold text-green-700 underline underline-offset-4">دیدن تاریخچه کامل پرونده</a>
                </div>
            </div>
        </template>
    </div>
    <form @submit.prevent="send()" class="grid gap-2 border-t border-gray-200 p-3 sm:p-4">
        <label for="assistant-message" class="sr-only">پرسش شما</label>
        <div class="flex items-end gap-2">
            <textarea id="assistant-message" x-ref="composer" x-model="draft" :readonly="busy" rows="2" maxlength="500" enterkeyhint="enter" required
                @keydown.enter="submitOnEnter($event)"
                placeholder="مثلاً کدام گلخانه‌ها زردی برگ خیار داشتند؟"
                class="min-h-12 min-w-0 max-h-36 flex-1 resize-y rounded-xl border-gray-300 text-base leading-6 focus:border-green-700 focus:ring-green-700"></textarea>
            <button type="submit" :disabled="busy || !draft.trim()" class="inline-flex min-h-12 shrink-0 items-center gap-1 rounded-xl bg-green-700 px-3 text-sm font-bold text-white hover:bg-green-600 disabled:opacity-60">
                ارسال <x-line-icon name="arrow-left" />
            </button>
        </div>
        <p x-show="busy" x-cloak role="status" class="text-sm text-green-700">در حال بررسی شواهد…</p>
        <p x-show="error" x-cloak x-text="error" role="alert" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-900"></p>
    </form>
</section>
