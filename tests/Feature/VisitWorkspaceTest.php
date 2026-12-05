<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\WorkspacePermission;
use App\Models\Customer;
use App\Models\Greenhouse;
use App\Models\User;
use App\Models\VisitPhoto;
use App\Models\Zone;
use App\Support\JalaliDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VisitWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_sms_workspace_personalizes_messages_for_linked_owners_only(): void
    {
        $this->withoutVite();
        $first = Customer::create(['full_name' => 'مالک اول', 'mobile' => '09123456789']);
        $second = Customer::create(['full_name' => 'مالک دوم', 'mobile' => '09123456788']);
        $outside = Customer::create(['full_name' => 'مالک دیگر', 'mobile' => '09123456787']);
        $greenhouse = Greenhouse::create(['name' => 'گلخانه پیامک', 'customer_id' => $first->id]);
        $greenhouse->additionalOwners()->attach($second);
        $expert = $this->expert($greenhouse, [WorkspacePermission::ViewContact, WorkspacePermission::ShareReports]);
        $page = route('sms.index', ['greenhouse' => $greenhouse]);
        $send = route('greenhouses.schedule.store', $greenhouse);
        $input = ['kind' => 'sms', 'sms_workspace' => 1, 'message' => 'سلام {{customer}}'];

        $this->actingAs($expert)->get($page)->assertOk()->assertSee($second->full_name)
            ->assertSee($greenhouse->greenhouse_code)->assertSee('نام یا کد گلخانه')
            ->assertSee('یادآوری بازدید')->assertSee('ارسال لینک گزارش')->assertDontSee($outside->full_name);
        $this->post($send, $input)->assertSessionHasErrors('recipients');
        $this->post($send, $input + ['recipients' => [$first->id, $outside->id]])->assertSessionHasErrors('recipients');
        $this->assertDatabaseCount('greenhouse_schedules', 0);
        $this->post($send, $input + ['recipients' => [$first->id, $second->id]])->assertRedirect($page);
        $messages = $greenhouse->schedules()->orderBy('customer_id')->get();
        $this->assertSame(['سلام مالک اول', 'سلام مالک دوم'], $messages->pluck('message')->all());
        $this->assertSame(['simulated', 'simulated'], $messages->pluck('status')->all());
    }

    public function test_record_events_and_simulated_owner_messages_respect_access_and_schedule(): void
    {
        $this->withoutVite();
        $customer = Customer::create(['full_name' => 'مالک گلخانه', 'mobile' => '09123456789']);
        $greenhouse = Greenhouse::create(['name' => 'گلخانه برنامه', 'customer_id' => $customer->id]);
        $operator = $this->expert($greenhouse, [
            WorkspacePermission::ViewVisits, WorkspacePermission::RecordVisits,
            WorkspacePermission::ViewContact, WorkspacePermission::ShareReports,
        ]);
        $reader = $this->expert($greenhouse, [WorkspacePermission::ViewVisits]);
        $url = route('greenhouses.schedule.store', $greenhouse);
        $date = JalaliDate::fromGregorian(now('Asia/Tehran')->addDay());
        $planned = ['schedule_date' => $date, 'schedule_time' => '09:30'];

        $this->actingAs($reader)->post($url, ['kind' => 'sms', 'message' => 'پیام خصوصی'])->assertForbidden();
        $this->post($url, ['kind' => 'event', 'title' => 'جلسه کشت'] + $planned)->assertForbidden();
        $this->actingAs($operator)->post($url, ['kind' => 'event', 'title' => 'جلسه کشت'] + $planned)->assertSessionHasNoErrors();
        $this->post($url, ['kind' => 'reminder', 'message' => 'متن یادآوری'] + $planned)->assertSessionHasNoErrors();
        $this->post($url, ['kind' => 'sms', 'message' => 'پیام خصوصی'])->assertSessionHasNoErrors();
        $this->post(route('visits.store', $greenhouse), [
            'mode' => 'scheduled', 'scheduled_date' => $date, 'scheduled_time' => '09:30',
        ])->assertSessionHasNoErrors();
        $this->assertSame('09:30', $greenhouse->visits()->sole()->scheduled_at->tz('Asia/Tehran')->format('H:i'));
        $this->get(route('greenhouses.show', $greenhouse))->assertOk()
            ->assertSee('جلسه کشت')->assertSee('در انتظار ارسال')->assertSee('ارسال آزمایشی')->assertSee('ثبت بازدید');
        $this->get(route('dashboard'))->assertOk()->assertSee('جلسه کشت');

        $reminder = $greenhouse->schedules()->where('kind', 'reminder')->sole();
        $this->artisan('greenhouses:send-reminders')->assertSuccessful();
        $this->assertSame('pending', $reminder->refresh()->status);
        $this->patch(route('greenhouses.schedule.update', [$greenhouse, $reminder]), ['message' => 'متن جدید', 'schedule_time' => '10:30'] + $planned)->assertSessionHasNoErrors();
        $this->assertSame('متن جدید', $reminder->refresh()->message);
        $this->assertSame('10:30', $reminder->scheduled_at->tz('Asia/Tehran')->format('H:i'));
        $this->travelTo($reminder->scheduled_at->copy()->addMinute());
        $this->artisan('greenhouses:send-reminders')->assertSuccessful();
        $this->assertSame('simulated', $reminder->refresh()->status);
        $this->delete(route('greenhouses.schedule.destroy', [$greenhouse, $reminder]))->assertStatus(409);
        $this->assertDatabaseHas('greenhouse_schedules', ['kind' => 'sms', 'status' => 'simulated']);
        $this->actingAs($reader)->get(route('greenhouses.show', $greenhouse))->assertOk()
            ->assertDontSee('پیام خصوصی')->assertDontSee('ارسال آزمایشی');
    }

    public function test_schedule_management_is_scoped_and_preserves_cancelled_history(): void
    {
        $this->withoutVite();
        $greenhouse = Greenhouse::create(['name' => 'گلخانه برنامه']);
        $other = Greenhouse::create(['name' => 'گلخانه دیگر']);
        $operator = $this->expert($greenhouse, [WorkspacePermission::ViewVisits, WorkspacePermission::RecordVisits]);
        $operator->assignedGreenhouses()->attach($other);
        $reader = $this->expert($greenhouse, [WorkspacePermission::ViewVisits]);
        $input = ['title' => 'جلسه کشت', 'schedule_date' => JalaliDate::fromGregorian(now('Asia/Tehran')->addDay()), 'schedule_time' => '09:30'];

        $this->actingAs($operator)->post(route('greenhouses.schedule.store', $greenhouse), ['kind' => 'event'] + $input)->assertSessionHasNoErrors();
        $item = $greenhouse->schedules()->sole();
        $edit = route('greenhouses.schedule.update', [$greenhouse, $item]);
        $cancel = route('greenhouses.schedule.destroy', [$greenhouse, $item]);
        $this->get(route('greenhouses.show', $greenhouse))->assertOk()->assertSee('مدیریت رویداد');
        $this->patch(route('greenhouses.schedule.update', [$other, $item]), $input)->assertNotFound();
        $this->actingAs($reader)->delete($cancel)->assertForbidden();
        $this->actingAs($operator)->patch($edit, ['schedule_date' => 'invalid'] + $input)
            ->assertSessionHasErrors('schedule_date', null, 'schedule'.$item->id);
        $this->patch($edit, ['title' => 'جلسه جابه‌جاشده'] + $input)->assertSessionHasNoErrors();
        $this->assertSame('جلسه جابه‌جاشده', $item->refresh()->title);
        $this->delete($cancel)->assertRedirect();
        $this->patch($edit, $input)->assertStatus(409);
        $this->assertSame('cancelled', $item->refresh()->status);
        $this->get(route('dashboard'))->assertOk()->assertDontSee('جلسه جابه‌جاشده');
        $this->get(route('greenhouses.show', $greenhouse))->assertOk()->assertSee('لغوشده');
    }

    public function test_visit_with_observation_sample_issue_and_action_can_be_finalized_and_keeps_recognizable_history(): void
    {
        $this->withoutVite();
        Storage::fake('local');
        $greenhouse = Greenhouse::create(['name' => 'گلخانه بازدید']);
        $zone = Zone::create(['greenhouse_id' => $greenhouse->id, 'name' => 'سالن یک']);
        $expert = $this->expert($greenhouse, [WorkspacePermission::ViewVisits, WorkspacePermission::RecordVisits, WorkspacePermission::ManageVisitIssues]);
        $this->actingAs($expert);
        $this->get(route('visits.create', $greenhouse))->assertOk()->assertSee('محدوده بازدید');
        $fields = ['type' => 'initial', 'mode' => 'completed', 'visit_date' => JalaliDate::fromGregorian(now()->subDay()), 'summary' => 'جمع‌بندی اولیه', 'zones' => [$zone->id]];
        $this->post(route('visits.store', $greenhouse), $fields + ['items' => [
            ['kind' => 'observation', 'title' => 'بررسی گیاه', 'description' => 'توضیح بررسی', 'zone_id' => $zone->id, 'photos' => [$this->photo()]],
            ['kind' => 'sample', 'title' => 'نمونه برگ', 'sample_code' => 'S-001', 'zone_id' => $zone->id, 'photos' => [$this->photo()]],
            ['kind' => 'issue', 'title' => 'مشکل آبیاری', 'description' => 'بررسی فشار آب', 'zone_id' => $zone->id, 'photos' => [$this->photo()]],
        ]])->assertSessionHasNoErrors()->assertRedirect();
        $visit = $greenhouse->visits()->sole();
        $this->assertSame('completed', $visit->status);
        $this->assertDatabaseHas('zone_visit', ['visit_id' => $visit->id, 'zone_id' => $zone->id]);
        foreach (['observations', 'samples', 'issues'] as $directory) {
            $this->assertTrue(VisitPhoto::where('path', 'like', "%/$directory/%")->exists());
        }
        $issue = $visit->issues()->sole();
        $this->post(route('visits.actions.store', [$greenhouse, $visit, $issue]), [
            'title' => 'تعمیر پمپ', 'status' => 'completed', 'result' => 'فشار پایدار شد',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('visit_actions', ['visit_issue_id' => $issue->id, 'result' => 'فشار پایدار شد']);

        $this->put(route('visits.update', [$greenhouse, $visit]), $fields)->assertForbidden();
        $this->assertDatabaseHas('visit_revisions', ['visit_id' => $visit->id, 'event' => 'visit_created', 'user_id' => $expert->id]);
        $expert->forceFill(['workspace_permissions' => [WorkspacePermission::ViewVisits->value, WorkspacePermission::EditFinalVisits->value]])->save();
        $this->actingAs($expert->fresh())->put(route('visits.update', [$greenhouse, $visit]), array_replace($fields, ['summary' => 'جمع‌بندی اصلاح‌شده']))
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('visit_revisions', ['visit_id' => $visit->id, 'event' => 'visit_updated', 'user_id' => $expert->id]);

        $newExpert = $this->expert($greenhouse, [WorkspacePermission::ViewVisits]);
        $expert->assignedGreenhouses()->detach($greenhouse);
        $photo = VisitPhoto::latest('id')->firstOrFail();
        Storage::disk('local')->assertExists($photo->path);
        $this->actingAs($expert->fresh())->get(route('visits.photos.show', [$greenhouse, $visit, $photo]))->assertForbidden();
        $this->actingAs($newExpert)->get(route('visits.show', [$greenhouse, $visit]))->assertOk()
            ->assertSee('جمع‌بندی اصلاح‌شده')->assertSee('فشار پایدار شد')->assertSee('سابقه تغییرات بازدید');
        $issueContext = ['greenhouse' => $greenhouse, 'context' => 'visits:'.$visit->id.':'.$issue->id];
        $this->get(route('assistant.panel', $issueContext))->assertOk()->assertSee('مشکل آبیاری');
        $this->actingAs($expert->fresh())->get(route('assistant.panel', $issueContext))->assertNotFound();
        $this->actingAs($newExpert);
        $this->get(route('visits.photos.show', [$greenhouse, $visit, $photo]))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_follow_up_and_emergency_validate_their_own_context_and_reject_other_greenhouse_records(): void
    {
        $greenhouse = Greenhouse::create(['name' => 'گلخانه اول']);
        $other = Greenhouse::create(['name' => 'گلخانه دوم']);
        $expert = $this->expert($greenhouse, [WorkspacePermission::ViewVisits, WorkspacePermission::RecordVisits]);
        $visit = $other->visits()->create(['expert_id' => $expert->id, 'type' => 'initial', 'status' => 'draft']);
        $issue = $visit->issues()->make(['title' => 'مشکل دیگر', 'description' => 'شرح']);
        $issue->forceFill(['greenhouse_id' => $other->id, 'status' => 'open'])->save();

        $this->actingAs($expert)->post(route('visits.store', $greenhouse), ['type' => 'emergency'])
            ->assertSessionHasErrors('urgency_reason');
        $this->post(route('visits.store', $greenhouse), ['type' => 'follow_up', 'follow_up_issue_id' => $issue->id, 'visit_date' => JalaliDate::fromGregorian(today('Asia/Tehran')), 'summary' => 'پیگیری'])
            ->assertSessionHasErrors('follow_up_issue_id');
        $this->get(route('visits.show', [$greenhouse, $visit]))->assertNotFound();
        $this->assertDatabaseCount('visits', 1);
    }

    public function test_visit_filters_use_open_problems_and_the_latest_completed_visit(): void
    {
        $this->withoutVite();
        $greenhouse = Greenhouse::create(['name' => 'گلخانه واجد فیلتر']);
        $other = Greenhouse::create(['name' => 'گلخانه بازدید تازه‌تر']);
        $expert = $this->expert($greenhouse, [WorkspacePermission::ViewVisits]);
        $expert->assignedGreenhouses()->attach($other);
        $day = now()->subDays(5)->startOfDay()->addHours(9);
        foreach ([$greenhouse, $other] as $record) {
            $visit = $record->visits()->create(['expert_id' => $expert->id, 'type' => 'periodic', 'status' => 'completed', 'visited_at' => $day]);
            $visit->issues()->make(['title' => 'مشکل', 'description' => 'شرح', 'status' => 'open'])->forceFill(['greenhouse_id' => $record->id])->save();
        }
        $other->visits()->create(['expert_id' => $expert->id, 'type' => 'periodic', 'status' => 'completed', 'visited_at' => $day->copy()->addDay()]);
        $date = JalaliDate::fromGregorian($day);
        $this->actingAs($expert)->get(route('greenhouses.index', ['open_issue' => '1', 'visit_from' => $date, 'visit_to' => $date]))
            ->assertOk()
            ->assertViewHas('greenhouses', fn ($records) => $records->pluck('id')->all() === [$greenhouse->id]);
        $this->get(route('dashboard', ['work' => 'issues']))->assertOk()
            ->assertViewHas('work', fn ($work) => $work['counts']['issues'] === 2);
    }

    public function test_visit_plan_uses_only_a_date_and_note_and_can_be_completed_directly(): void
    {
        $greenhouse = Greenhouse::create(['name' => 'گلخانه پیگیری']);
        $senior = User::factory()->role(Role::SuperAdmin)->create();
        $day = now('Asia/Tehran')->addDay();

        $this->actingAs($senior)->post(route('visits.store', $greenhouse), [
            'mode' => 'scheduled', 'scheduled_date' => JalaliDate::fromGregorian($day), 'schedule_note' => 'بررسی فشار',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $visit = $greenhouse->visits()->latest('id')->firstOrFail();
        $this->assertSame('scheduled', $visit->status);
        $this->assertSame($senior->id, $visit->expert_id);
        $this->assertSame('بررسی فشار', $visit->schedule_note);
        $this->assertSame($day->toDateString().' 00:00', $visit->scheduled_at->setTimezone('Asia/Tehran')->format('Y-m-d H:i'));

        $this->post(route('visits.status', [$greenhouse, $visit]), ['status' => 'draft'])->assertSessionHasErrors('status');
        $this->put(route('visits.update', [$greenhouse, $visit]), [
            'mode' => 'completed', 'type' => 'periodic', 'visit_date' => JalaliDate::fromGregorian(now('Asia/Tehran')), 'summary' => 'بازدید انجام شد.',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('completed', $visit->fresh()->status);
        $this->assertSame('بررسی فشار', $visit->fresh()->schedule_note);
    }

    public function test_invalid_inline_item_rolls_back_visit_and_preceding_photo(): void
    {
        Storage::fake('local');
        $greenhouse = Greenhouse::create(['name' => 'گلخانه آزمون']);
        $expert = $this->expert($greenhouse, [WorkspacePermission::ViewVisits, WorkspacePermission::RecordVisits]);

        $this->actingAs($expert)->post(route('visits.store', $greenhouse), [
            'type' => 'initial', 'visit_date' => JalaliDate::fromGregorian(now('Asia/Tehran')), 'summary' => 'بازدید',
            'items' => [
                ['kind' => 'observation', 'title' => 'مشاهده', 'description' => 'شرح', 'photos' => [$this->photo()]],
                ['kind' => 'sample', 'title' => 'نمونه بدون کد'],
            ],
        ])->assertSessionHasErrors('items.1.sample_code');

        $this->assertDatabaseCount('visits', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('visits'));
    }

    private function expert(Greenhouse $greenhouse, array $permissions): User
    {
        $user = User::factory()->role(Role::Expert)->create();
        $user->forceFill(['workspace_permissions' => array_column($permissions, 'value')])->save();
        $user->assignedGreenhouses()->attach($greenhouse);

        return $user;
    }

    private function photo(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('visit.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jR1kAAAAASUVORK5CYII='));
    }
}
