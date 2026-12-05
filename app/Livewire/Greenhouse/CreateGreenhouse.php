<?php

namespace App\Livewire\Greenhouse;

use App\Models\CatalogItem;
use App\Models\Customer;
use App\Models\Greenhouse;
use App\Services\WorkspaceRecords;
use App\Support\Mobile;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class CreateGreenhouse extends Component
{
    public string $name = '';

    public string $province_id = '';

    public string $city = '';

    public string $contact_mobile = '';

    public string $address = '';

    public bool $includeCustomer = false;

    public array $customer = [
        'full_name' => '',
        'mobile' => '',
        'phone' => '',
        'email' => '',
        'address' => '',
    ];

    public function updatedProvinceId(): void
    {
        $this->city = '';
    }

    public function mount(): void
    {
        $this->authorizeCreation();
    }

    private function authorizeCreation(): void
    {
        Gate::authorize('create', Greenhouse::class);
    }

    public function save(WorkspaceRecords $records): void
    {
        $this->authorizeCreation();
        $this->name = trim($this->name);
        $this->city = trim($this->city);
        $this->contact_mobile = Mobile::normalize($this->contact_mobile);
        $this->address = trim($this->address);
        $this->validate([
            'name' => 'required|string|max:120',
            'city' => ['required', 'integer', Rule::exists('catalog_items', 'id')->where('type', 'city')->where('status', 'approved')->where('parent_id', $this->province_id)],
            'province_id' => ['required', 'integer', Rule::exists('catalog_items', 'id')->where('type', 'province')->where('status', 'approved')],
            'contact_mobile' => ['nullable', 'regex:/^09\d{9}$/'],
            'address' => ['nullable', 'string', 'max:2000'],
        ], [
            'contact_mobile.regex' => 'شماره موبایل گلخانه‌دار معتبر نیست.',
            'address.max' => 'نشانی حداکثر ۲۰۰۰ نویسه باشد.',
        ], ['name' => 'نام گلخانه', 'city' => 'شهر', 'province_id' => 'استان']);
        $data = [
            'name' => $this->name, 'province_id' => $this->province_id, 'city_id' => $this->city,
            'contact_mobile' => $this->contact_mobile ?: null, 'address' => $this->address ?: null,
        ];
        $actor = auth()->user();
        if ($this->includeCustomer) {
            Gate::authorize('create', Customer::class);
            $record = DB::transaction(function () use ($actor, $data, $records): Greenhouse {
                $fields = array_intersect_key($this->customer, array_flip(['full_name', 'mobile', 'phone', 'email', 'address']));
                $fields = array_map(fn ($value) => is_string($value) ? (trim($value) ?: null) : $value, $fields);
                try {
                    $owner = $records->createCustomer($actor, $fields);
                } catch (ValidationException $exception) {
                    $errors = [];
                    foreach ($exception->errors() as $field => $messages) {
                        $errors['customer.'.$field] = $messages;
                    }

                    throw ValidationException::withMessages($errors);
                }

                return $records->createGreenhouse($actor, $data, $owner);
            }, 3);
        } else {
            $record = $records->createGreenhouse($actor, $data);
        }
        $route = Gate::allows('update', $record) ? 'greenhouses.complete' : 'greenhouses.show';
        $parameters = ['greenhouse' => $record->id];
        if ($route === 'greenhouses.complete') {
            $parameters['created'] = 1;
        }
        $this->redirectRoute($route, $parameters, navigate: true);
    }

    public function render(): View
    {
        return view('livewire.greenhouse.create-greenhouse', ['provinces' => CatalogItem::where('type', 'province')->where('status', 'approved')->orderBy('label_fa')->get(), 'cities' => CatalogItem::where('type', 'city')->where('status', 'approved')->where('parent_id', $this->province_id ?: null)->orderBy('label_fa')->get()]);
    }
}
