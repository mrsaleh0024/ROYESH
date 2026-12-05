<div class="record-workspace mx-auto w-full min-w-0 px-4 py-10">
    <a href="{{ route('dashboard') }}" class="text-green-700"><x-line-icon name="arrow-left" class="action-arrow action-arrow-back" /> بازگشت به گلخانه‌های من</a>
    <section class="mt-7 rounded-2xl border border-gray-200 bg-white p-6 sm:p-8">
        <h1 class="text-2xl font-bold">افزودن گلخانه</h1>
        <p class="mt-3 text-sm leading-7 text-gray-600">گلخانه جدید به همین حساب متصل می‌شود. اطلاعات فنی را می‌توانید بعداً تکمیل کنید.</p>
        <form wire:submit="save" class="mt-7 grid gap-5">
            @foreach (['name' => 'نام گلخانه'] as $field => $label)
                <div><label for="new-{{ $field }}">{{ $label }} *</label><input id="new-{{ $field }}" wire:model="{{ $field }}" required maxlength="{{ $field === 'name' ? 120 : 80 }}" class="mt-2 w-full rounded-xl border-gray-300">@error($field)<p data-field-error="{{ $field }}" class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror</div>
            @endforeach
            <div class="grid gap-4 sm:grid-cols-2">
                <x-location-choice :items="$provinces" model="province_id" label="استان" :value="$province_id" />
                <x-location-choice :items="$cities" model="city" label="شهر" :value="$city" :disabled="$province_id === ''" />
            </div>
            <x-auth.input label="موبایل گلخانه‌دار (اختیاری)" name="contact_mobile" wire:model="contact_mobile" type="tel" autocomplete="tel" ltr />
            <div>
                <label for="new-address" class="block text-sm font-semibold text-gray-800">نشانی گلخانه <span class="font-normal text-gray-600">(اختیاری)</span></label>
                <textarea id="new-address" wire:model="address" rows="3" maxlength="2000" class="mt-2 w-full rounded-xl border-gray-300" placeholder="نشانی یا مسیر دسترسی به گلخانه"></textarea>
                @error('address') <p data-field-error="address" class="mt-2 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>
            @can('create', \App\Models\Customer::class)
                <section aria-labelledby="new-greenhouse-owner" class="rounded-2xl border border-green-950/10 bg-green-50/40 p-4 sm:p-5">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="flex min-w-0 items-center gap-3">
                            <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-green-950/[.07] text-green-900"><x-line-icon name="users" /></span>
                            <div class="min-w-0">
                                <h2 id="new-greenhouse-owner" class="font-bold text-gray-900">مالک گلخانه</h2>
                                <p class="text-xs leading-6 text-gray-600">{{ $includeCustomer ? 'مشتری و گلخانه با هم ثبت می‌شوند.' : 'در صورت نیاز، یک مشتری جدید به این گلخانه متصل کنید.' }}</p>
                            </div>
                        </div>
                        <button type="button" wire:click="$toggle('includeCustomer')" wire:loading.attr="disabled" aria-pressed="{{ $includeCustomer ? 'true' : 'false' }}" aria-controls="new-greenhouse-owner-fields"
                            class="workspace-button workspace-button--secondary">
                            <x-assistant-icon :name="$includeCustomer ? 'close' : 'plus'" />
                            {{ $includeCustomer ? 'انصراف از ثبت مشتری' : 'افزودن مشتری' }}
                        </button>
                    </div>

                    <div id="new-greenhouse-owner-fields" @if (!$includeCustomer) hidden @endif>
                        @if ($includeCustomer)
                            <div class="mt-4 grid gap-4 border-t border-green-950/10 pt-4 sm:grid-cols-2">
                                <x-auth.input label="نام و نام خانوادگی *" name="customer.full_name" wire:model="customer.full_name" required maxlength="150" autocomplete="section-owner name" />
                                <x-auth.input label="موبایل *" name="customer.mobile" wire:model="customer.mobile" required type="tel" maxlength="20" autocomplete="section-owner mobile tel" ltr />
                                <x-auth.input label="تلفن (اختیاری)" name="customer.phone" wire:model="customer.phone" type="tel" maxlength="20" autocomplete="section-owner tel" ltr />
                                <x-auth.input label="ایمیل (اختیاری)" name="customer.email" wire:model="customer.email" type="email" maxlength="190" autocomplete="section-owner email" ltr />
                                <div class="sm:col-span-2">
                                    <label for="new-owner-address" class="mb-1 block text-sm font-medium text-gray-700">نشانی مشتری (اختیاری)</label>
                                    <textarea id="new-owner-address" wire:model="customer.address" rows="2" maxlength="5000" autocomplete="section-owner street-address" class="w-full rounded-xl border-gray-300"></textarea>
                                    @error('customer.address') <p data-field-error="customer.address" class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                                </div>
                            </div>
                        @endif
                    </div>
                </section>
            @endcan
            <button wire:loading.attr="disabled" class="workspace-button ms-auto flex w-fit">{{ $includeCustomer ? 'ثبت گلخانه و مشتری' : 'ثبت گلخانه و ادامه' }}</button>
        </form>
    </section>
</div>
