<?php

namespace App\Livewire\Greenhouse;

use App\Models\CatalogItem;
use App\Models\Greenhouse;
use App\Services\ActivityLogger;
use App\Support\Mobile;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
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

    public function save(): void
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
        $record = DB::transaction(function () {
            $user = auth()->user();
            $city = CatalogItem::where('type', 'city')->where('status', 'approved')->where('parent_id', $this->province_id)->find($this->city);
            abort_unless($city, 422);

            $record = Greenhouse::create([
                'name' => $this->name, 'province_id' => (int) $this->province_id, 'city_id' => $city->id, 'status' => 'active',
                'responsible_expert_id' => $user->id,
                'contact_mobile' => $this->contact_mobile ?: null,
                'address' => $this->address !== '' ? $this->address : null,
            ]);
            if (! $user->isSeniorExpert()) {
                $user->assignedGreenhouses()->attach($record);
                app(ActivityLogger::class)->log($record, 'greenhouse_assigned', description: (string) $user->id, actor: $user);
            }

            return $record;
        });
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
