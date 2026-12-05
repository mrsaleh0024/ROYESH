@php
    $sections = ['customer' => 'مشتری جدید', 'greenhouse' => 'گلخانه جدید', 'event' => 'رویداد جدید'];
    $labels = [
        'full_name' => 'نام مشتری', 'mobile' => 'موبایل مشتری', 'phone' => 'تلفن ثابت', 'email' => 'ایمیل',
        'address' => 'نشانی', 'notes' => 'توضیحات داخلی', 'name' => 'نام گلخانه', 'province' => 'استان', 'city' => 'شهر',
        'contact_mobile' => 'موبایل تماس گلخانه', 'customer_code' => 'کد مالک موجود (اختیاری)',
        'title' => 'عنوان رویداد', 'date' => 'تاریخ شمسی', 'time' => 'ساعت تهران', 'greenhouse_code' => 'کد گلخانه موجود',
    ];
    $selection = old('selected', array_keys($message->content['draft']));
@endphp

<form method="POST" action="{{ route('assistant.conversations.confirm', [$conversation, $message->id]) }}" class="mt-4 space-y-3 rounded-xl border border-gray-200 bg-gray-50 p-3">
    @csrf
    <input type="hidden" name="context" value="{{ $pageContext }}" />
    @if((int) session('assistant_draft_error_message') === $message->id && $errors->any())
        <ul data-error-summary role="alert" class="assistant-inline-error">
            @foreach ($errors->getMessages() as $field => $messages)
                @foreach ($messages as $message)<li data-field-error="{{ $field }}">{{ $message }}</li>@endforeach
            @endforeach
        </ul>
    @endif
    <div>
        <h3 class="font-bold text-gray-900">پیش‌نویس ثبت</h3>
        <p class="mt-1 leading-6 text-gray-700">مقادیر را بررسی یا اصلاح کنید. برای حذف یک مورد از ثبت، تیک آن را بردارید.</p>
    </div>
    @foreach($message->content['draft'] as $type => $fields)
        <fieldset class="rounded-lg border border-gray-200 bg-white px-3 pb-3">
            <legend class="px-2 font-semibold">
                <label class="inline-flex min-h-11 items-center gap-2">
                    <input type="checkbox" name="selected[]" value="{{ $type }}" @checked(in_array($type, (array) $selection, true)) class="rounded border-gray-300 text-green-800" />
                    {{ $sections[$type] }}
                </label>
            </legend>
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach($fields as $field => $value)
                    @php($id = 'draft-'.$message->id.'-'.$type.'-'.$field)
                    <div class="min-w-0">
                        <x-input-label :for="$id" :value="$labels[$field]" />
                        <x-text-input :id="$id" :name="'draft['.$type.']['.$field.']'" :value="old('draft.'.$type.'.'.$field, $value)"
                            :type="$field === 'time' ? 'time' : 'text'" :dir="in_array($field, ['mobile', 'phone', 'email', 'contact_mobile', 'customer_code', 'greenhouse_code', 'date', 'time'], true) ? 'ltr' : 'auto'"
                            :placeholder="match($field) {'date' => '۱۴۰۶/۰۱/۱۵', 'customer_code' => 'CU-000001', 'greenhouse_code' => 'GH-000001', default => null}" class="mt-1 w-full" />
                        @if($field === 'greenhouse_code')
                            <p class="mt-1 text-xs text-gray-600">برای اتصال به گلخانهٔ جدید همین پیش‌نویس، خالی بگذارید.</p>
                        @elseif($field === 'customer_code')
                            <p class="mt-1 text-xs text-gray-600">اگر خالی باشد، مشتری جدید همین پیش‌نویس مالک گلخانه می‌شود.</p>
                        @endif
                    </div>
                @endforeach
            </div>
        </fieldset>
    @endforeach
    <div class="flex justify-end"><button class="workspace-button" type="submit">تأیید و ثبت موارد انتخاب‌شده</button></div>
</form>
