<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SearchIndexingTest extends TestCase
{
    use RefreshDatabase;

    public function test_normal_redirect_and_error_responses_disallow_indexing(): void
    {
        $this->withoutVite();

        $this->get(route('login'))->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $this->get(route('dashboard'))->assertRedirect(route('login'))
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $this->get('/unknown-page')->assertNotFound()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
    }

    public function test_robots_file_disallows_all_paths_for_compliant_crawlers(): void
    {
        $robots = str_replace("\r\n", "\n", file_get_contents(public_path('robots.txt')));

        $this->assertSame("User-agent: *\nDisallow: /", trim($robots));
    }
}
