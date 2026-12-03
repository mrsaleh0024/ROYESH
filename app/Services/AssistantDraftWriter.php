<?php

namespace App\Services;

use App\Models\CatalogItem;
use App\Models\Customer;
use App\Models\Greenhouse;
use App\Models\User;
use App\Support\JalaliDate;
use App\Support\Mobile;
use App\Support\PersianText;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AssistantDraftWriter
{
    public function __construct(private WorkspaceRecords $records) {}

    public function write(User $actor, array $draft): array
    {
        $results = [];
        $customer = $greenhouse = null;
        if (isset($draft['customer'])) {
            $customer = $this->records->createCustomer($actor, $draft['customer']);
            $results['customer'] = $customer->id;
        }
        if (isset($draft['greenhouse'])) {
            $data = $draft['greenhouse'];
            $province = $this->location('province', $data['province']);
            $city = $this->location('city', $data['city'], $province->id);
            $owner = $customer;
            if ($data['customer_code'] !== '') {
                $owner = Customer::visibleTo($actor)->where('customer_code', strtoupper(Mobile::latinDigits($data['customer_code'])))->first();
                if (! $owner) {
                    throw ValidationException::withMessages(['customer_code' => 'مشتری با این کد در دسترس نیست.']);
                }
            }
            $greenhouse = $this->records->createGreenhouse($actor, [
                ...$data, 'province_id' => $province->id, 'city_id' => $city->id,
                'contact_mobile' => Mobile::normalize($data['contact_mobile']) ?: null,
            ], $owner);
            $results['greenhouse'] = $greenhouse->id;
        }
        if (isset($draft['event'])) {
            $data = $draft['event'];
            if ($data['greenhouse_code'] !== '') {
                $greenhouse = Greenhouse::visibleTo($actor)->where('greenhouse_code', strtoupper(Mobile::latinDigits($data['greenhouse_code'])))->first();
            }
            if (! $greenhouse) {
                throw ValidationException::withMessages(['greenhouse_code' => 'کد یک گلخانه در دسترس را وارد کنید.']);
            }
            Validator::make($data, ['date' => ['required', 'string', 'max:10'], 'time' => ['required', 'date_format:H:i']])->validate();
            $date = JalaliDate::toGregorian($data['date']);
            $event = $this->records->recordEvent($actor, $greenhouse, $data['title'], Carbon::parse($date.' '.$data['time'], 'Asia/Tehran'));
            $results['event'] = ['id' => $event->id, 'greenhouse_id' => $greenhouse->id];
        }

        return $results;
    }

    private function location(string $type, string $label, ?int $parent = null): CatalogItem
    {
        $matches = CatalogItem::query()->where('type', $type)->where('status', 'approved')
            ->where('normalized_label', PersianText::normalize($label))
            ->when($parent !== null, fn ($query) => $query->where('parent_id', $parent))
            ->limit(2)->get();
        if ($matches->count() !== 1) {
            throw ValidationException::withMessages([$type => $type === 'province'
                ? 'نام استان را مطابق فهرست استان‌های پنل وارد کنید.'
                : 'نام شهر را مطابق فهرست شهرهای استان وارد کنید.']);
        }

        return $matches->first();
    }
}
