@php($title = $customer->exists ? 'ویرایش اطلاعات مشتری' : 'افزودن مشتری')
@php($back = $returnUrl ?? ($customer->exists ? route('customers.show', $customer) : route('customers.index')))

<x-app-layout :title="$title">
    <div class="space-y-5 px-4 pb-20 pt-6 sm:px-6 lg:px-8">
        <a href="{{ $back }}" class="inline-flex min-h-11 items-center gap-2 rounded-lg px-2 text-sm font-semibold text-green-900 hover:bg-green-50"><x-line-icon name="arrow-left" class="!size-4 rotate-180" />بازگشت</a>
        <x-workspace-page-heading :title="$title" icon="user" />
        <form method="POST" action="{{ $formAction ?? ($customer->exists ? route('customers.update', $customer) : route('customers.store')) }}" class="max-w-3xl space-y-5 rounded-2xl border border-gray-200 bg-white p-4 sm:p-6">
            @csrf
            @if ($customer->exists)
                @method('PATCH')
            @endif
            @isset($ownerGreenhouse)
                <p class="rounded-xl bg-gray-50 p-3 text-sm text-gray-700">این مشتری پس از ثبت به‌عنوان مالک به گلخانه <strong>{{ $ownerGreenhouse->name }}</strong> متصل می‌شود.</p>
            @endisset
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach (['full_name' => ['نام و نام خانوادگی', 'text', 150, 'name'], 'mobile' => ['موبایل', 'tel', 25, 'mobile tel'], 'phone' => ['تلفن ثابت', 'tel', 20, 'tel'], 'email' => ['ایمیل', 'email', 190, 'email']] as $field => [$label, $type, $limit, $autocomplete])
                    <div class="min-w-0">
                        <x-input-label :for="$field" :value="$label" />
                        <x-text-input :id="$field" :name="$field" :type="$type" :maxlength="$limit" :autocomplete="$autocomplete" :value="old($field, $customer->{$field})"
                            :required="$field === 'full_name' || ($field === 'mobile' && (!$customer->exists || filled($customer->mobile)))"
                            :dir="$field === 'full_name' ? 'auto' : 'ltr'" :aria-invalid="$errors->has($field) ? 'true' : 'false'"
                            :aria-describedby="$errors->has($field) ? $field.'-error' : null" class="mt-1 w-full" />
                        <x-input-error :id="$field.'-error'" :field="$field" :messages="$errors->get($field)" class="mt-1" />
                    </div>
                @endforeach
                <div class="sm:col-span-2">
                    <x-input-label for="address" value="نشانی" />
                    <textarea id="address" name="address" rows="2" maxlength="5000" autocomplete="street-address" @error('address') aria-invalid="true" aria-describedby="address-error" @enderror class="mt-1 w-full rounded-lg border-gray-300">{{ old('address', $customer->address) }}</textarea>
                    <x-input-error id="address-error" :field="'address'" :messages="$errors->get('address')" class="mt-1" />
                </div>
                @if (auth()->user()->hasWorkspacePermission(\App\Enums\WorkspacePermission::ViewInternalNotes))
                    <div class="sm:col-span-2">
                        <x-input-label for="notes" value="توضیحات داخلی" />
                        <textarea id="notes" name="notes" rows="3" maxlength="10000" @error('notes') aria-invalid="true" aria-describedby="notes-error" @enderror class="mt-1 w-full rounded-lg border-gray-300">{{ old('notes', $customer->notes) }}</textarea>
                        <x-input-error id="notes-error" :field="'notes'" :messages="$errors->get('notes')" class="mt-1" />
                    </div>
                @endif
            </div>
            <div class="flex flex-wrap justify-start gap-2">
                <button type="submit" class="workspace-button">ذخیره مشتری</button>
                <a href="{{ $back }}" class="workspace-button workspace-button--secondary">انصراف</a>
            </div>
        </form>
    </div>
</x-app-layout>
