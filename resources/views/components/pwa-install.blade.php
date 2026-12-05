<div data-pwa-install hidden>
    <button class="workspace-button workspace-button--secondary" data-pwa-trigger type="button">
        <svg aria-hidden="true" class="size-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
            <path d="M12 3v12m-4-4 4 4 4-4M5 15v4a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-4"/>
        </svg>
        نصب هوکارو
    </button>
    <p data-pwa-status role="status" class="max-w-56 text-sm text-green-950"></p>

    <dialog dir="rtl" aria-labelledby="pwa-install-title" class="m-auto w-[calc(100%_-_2rem)] max-w-sm rounded-2xl border border-green-950/15 bg-white p-5 text-gray-900 shadow-xl backdrop:bg-green-950/40">
        <div class="flex items-center gap-3">
            <img src="{{ url('images/apple-touch-icon.png') }}" width="44" height="44" loading="lazy" alt="" class="rounded-xl">
            <h2 id="pwa-install-title" class="min-w-0 flex-1 text-base font-bold">نصب هوکارو روی آیفون یا آیپد</h2>
            <form method="dialog">
                <button type="submit" aria-label="بستن راهنمای نصب" class="grid size-11 place-items-center rounded-lg text-green-950 hover:bg-green-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-green-900">
                    <x-line-icon name="x" class="!size-4" />
                </button>
            </form>
        </div>
        <ol class="mt-4 list-decimal space-y-2 ps-5 text-sm leading-7">
            <li>این صفحه را در Safari باز کنید و روی «اشتراک‌گذاری» بزنید.</li>
            <li>«افزودن به صفحه اصلی» (<bdi lang="en">Add to Home Screen</bdi>) را انتخاب کنید.</li>
            <li>اگر «باز کردن به‌عنوان وب‌اپ» را می‌بینید، آن را روشن کنید و «افزودن» را بزنید.</li>
        </ol>
        <p class="mt-4 rounded-xl bg-[#faf7ef] p-3 text-sm leading-6 text-green-950">از این پس هوکارو را از آیکن صفحه اصلی باز کنید.</p>
    </dialog>
</div>
