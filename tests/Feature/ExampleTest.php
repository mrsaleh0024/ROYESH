<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_login_page_is_available_from_the_home_page(): void
    {
        $this->withoutVite();
        $this->followingRedirects()->get('/')->assertOk()->assertSee('ورود به سامانه');
    }
}
