<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\Customer;
use App\Models\User;
use App\Services\CustomerLinker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAuth;
use Tests\TestCase;

class CustomerLinkingTest extends TestCase
{
    use InteractsWithAuth, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAuth();
    }

    public function test_linker_refuses_an_unverified_user_even_if_called_directly(): void
    {
        $customer = Customer::create(['full_name' => 'مشتری', 'mobile' => '09123456789']);
        $user = User::factory()->unverified()->role(Role::GreenhouseOwner)->create(['mobile' => '09123456789']);

        app(CustomerLinker::class)->linkUserToCustomer($user);

        $this->assertFalse($customer->users()->exists());
    }
}
