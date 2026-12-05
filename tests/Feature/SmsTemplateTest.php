<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SmsTemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admin_can_manage_templates_and_unknown_variables_are_rejected(): void
    {
        $this->seed(RoleSeeder::class);
        $expert = User::factory()->role(Role::Expert)->create();
        $admin = User::factory()->role(Role::SuperAdmin)->create();
        $template = ['name' => 'یادآوری', 'body' => 'سلام {{customer}}'];

        $this->actingAs($expert)->post(route('admin.sms-templates.store'), $template)->assertForbidden();
        $this->actingAs($admin)->post(route('admin.sms-templates.store'), ['body' => '{{unknown}}'] + $template)
            ->assertSessionHasErrors('body');
        $this->post(route('admin.sms-templates.store'), $template)->assertRedirect(route('admin.sms-templates', ['template' => 1]));
        $this->get(route('admin.sms-templates', ['template' => 1]))->assertOk()->assertSee($template['body']);
        $this->put(route('admin.sms-templates.update', 1), ['body' => '{{visit}}'] + $template)->assertRedirect();
        $this->assertDatabaseHas('sms_templates', ['id' => 1, 'body' => '{{visit}}']);
    }
}
