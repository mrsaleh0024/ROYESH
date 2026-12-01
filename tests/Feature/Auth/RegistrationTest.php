<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_registration_and_legacy_activation_routes_are_removed(): void
    {
        foreach (['/register', '/activate', '/verify-mobile', '/two-factor', '/reset-password'] as $path) {
            $this->get($path)->assertNotFound();
        }
        $this->post('/register')->assertNotFound();
        $this->assertDatabaseCount('users', 0);
    }
}
