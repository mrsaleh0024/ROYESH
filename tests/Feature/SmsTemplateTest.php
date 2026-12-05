<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class SmsTemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_sms_connection_check_only_writes_a_safe_log_marker(): void
    {
        $this->seed(RoleSeeder::class);
        $expert = User::factory()->role(Role::Expert)->create();
        $admin = User::factory()->role(Role::SuperAdmin)->create();
        $url = route('admin.sms-settings.test');
        Log::spy();

        $this->actingAs($expert)->post($url)->assertForbidden();
        $this->actingAs($admin)->get(route('admin.sms-settings'))->assertOk();
        $this->post($url, ['api_key' => 'ignored-secret'])->assertSessionHas('sms_notice');
        Log::shouldHaveReceived('info')->once()->with('[SMS:log] Settings test');
    }

    public function test_only_admin_can_manage_templates_and_unknown_variables_are_rejected(): void
    {
        $this->seed(RoleSeeder::class);
        $expert = User::factory()->role(Role::Expert)->create();
        $admin = User::factory()->role(Role::SuperAdmin)->create();
        $template = ['name' => 'یادآوری', 'body' => 'سلام {{customer}}'];

        $this->actingAs($expert)->post(route('admin.sms-templates.store'), $template)->assertForbidden();
        $this->actingAs($admin)->post(route('admin.sms-templates.store'), ['body' => '{{unknown}}'] + $template)
            ->assertSessionHasErrors('body');
        $this->post(route('admin.sms-templates.store'), $template)->assertRedirect();
        $id = DB::table('sms_templates')->whereNull('default_key')->sole()->id;
        $this->get(route('admin.sms-templates', ['template' => $id]))->assertOk()->assertSee($template['body']);
        $this->put(route('admin.sms-templates.update', $id), ['body' => '{{visit}}'] + $template)->assertRedirect();
        $this->assertDatabaseHas('sms_templates', ['id' => $id, 'body' => '{{visit}}']);

        $default = DB::table('sms_templates')->where('default_key', 'report-ready')->sole();
        $this->assertStringContainsString('{{report}}', $default->body);
        $this->put(route('admin.sms-templates.update', $default->id), ['name' => $default->name, 'body' => 'گزارش شما: {{report}}'])
            ->assertRedirect();
        $this->assertDatabaseHas('sms_templates', ['default_key' => 'report-ready', 'body' => 'گزارش شما: {{report}}']);
    }
}
