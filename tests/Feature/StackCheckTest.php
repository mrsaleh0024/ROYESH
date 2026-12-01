<?php

namespace Tests\Feature;

use Tests\TestCase;

class StackCheckTest extends TestCase
{
    public function test_the_home_page_routes_guests_to_the_private_workspace_login(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }
}
