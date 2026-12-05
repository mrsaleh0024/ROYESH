<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Enums\WorkspacePermission;
use App\Models\CatalogItem;
use App\Models\Customer;
use App\Models\Greenhouse;
use App\Models\Report;
use App\Models\User;
use App\Models\VisitIssue;
use App\Services\ActivityLogger;
use App\Services\AssistantKnowledge;
use App\Services\ExpertInvitation;
use App\Services\ReportWorkspace;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new LogicException('Demo seeding requires a local or testing environment.');
        }

        DB::transaction(function (): void {
            if (User::withTrashed()->exists() || Customer::withTrashed()->exists() || Greenhouse::withTrashed()->exists()
                || DB::table('assistant_settings')->exists() || DB::table('assistant_usage')->exists()) {
                throw new LogicException('Demo seeding requires a fresh database without accounts or workspace records.');
            }

            $this->call([RoleSeeder::class, CatalogSeeder::class]);
            $senior = $this->account('09000000001', 'کارشناس ارشد نمونه', Role::SuperAdmin);
            $expert = $this->account('09000000003', 'کارشناس نمونه', Role::Expert);
            $pending = $this->account('09000000005', 'همکار در انتظار دعوت', Role::Expert, UserStatus::Pending);
            app(ExpertInvitation::class)->issue($pending, $senior);

            $expert->forceFill(['workspace_permissions' => array_map(
                fn (WorkspacePermission $permission) => $permission->value,
                [WorkspacePermission::ViewContact, WorkspacePermission::ViewVisits, WorkspacePermission::RecordVisits,
                    WorkspacePermission::ViewLabResults, WorkspacePermission::ManageVisitIssues, WorkspacePermission::WriteReports],
            )])->save();

            foreach ([
                ['گلخانه نمونه نارون', 'مشتری نمونه یک', '09000000011', 'tomato', true],
                ['گلخانه نمونه سرو', 'مشتری نمونه دو', '09000000012', 'tomato', true],
                ['گلخانه نمونه بهار', 'مشتری نمونه سه', '09000000013', 'cucumber', true],
                ['گلخانه نمونه سپیدار', 'مشتری نمونه چهار', '09000000014', 'cucumber', false],
            ] as [$name, $customerName, $mobile, $crop, $assigned]) {
                $record = $this->greenhouse($name, $customerName, $mobile, $crop, $assigned ? $expert : $senior);
                if ($assigned) {
                    $expert->assignedGreenhouses()->attach($record->id);
                }

                $record->schedules()->create([
                    'kind' => 'event', 'status' => 'recorded', 'title' => 'بررسی برنامه کشت',
                    'actor_id' => $assigned ? $expert->id : $senior->id, 'scheduled_at' => now()->addDay(),
                ]);
                $this->visitsAndReport($record, $assigned ? $expert : $senior, $crop === 'tomato', $mobile);
            }

            app(AssistantKnowledge::class)->sync();
            $this->seedAssistantUsage($senior);
        });
    }

    private function account(string $mobile, string $name, Role $role, UserStatus $status = UserStatus::Active): User
    {
        $user = new User(['mobile' => $mobile, 'name' => $name, 'password' => $status === UserStatus::Active ? 'HookaroDemo2026!' : null]);
        $user->forceFill(['status' => $status, 'mobile_verified_at' => $status === UserStatus::Active ? now() : null])->save();
        $user->assignRole($role->value);

        return $user;
    }

    private function greenhouse(string $name, string $customerName, string $mobile, string $crop, User $expert): Greenhouse
    {
        $province = CatalogItem::where('type', 'province')->where('slug', 'tehran')->firstOrFail();
        $city = CatalogItem::where('type', 'city')->where('slug', 'tehran_city')->where('parent_id', $province->id)->firstOrFail();
        $customer = Customer::create(['full_name' => $customerName, 'mobile' => $mobile, 'registered_via' => 'staff']);
        $record = $customer->greenhouses()->create([
            'name' => $name, 'contact_mobile' => $mobile, 'province_id' => $province->id, 'city_id' => $city->id,
            'area_m2' => 2400, 'address' => 'نشانی ساختگی برای نمایش سامانه', 'responsible_expert_id' => $expert->id,
        ]);
        $zone = $record->zones()->create(['name' => 'سالن تولید']);
        $record->cycles()->create([
            'zone_id' => $zone->id, 'crop_id' => CatalogItem::where('type', 'crop')->where('slug', $crop)->value('id'),
            'planting_date' => today()->subDays(45), 'status' => 'growing',
        ]);

        return $record;
    }

    private function visitsAndReport(Greenhouse $record, User $expert, bool $tomato, string $mobile): void
    {
        $scheduled = now('Asia/Tehran')->setTime(14, 0)->subDays($tomato ? 0 : 1)->utc();
        $record->visits()->create([
            'expert_id' => $expert->id, 'type' => 'periodic', 'status' => 'scheduled',
            'scheduled_at' => $scheduled, 'schedule_note' => 'پایش دوباره وضعیت محصول',
        ]);

        $symptom = $tomato ? 'زردی برگ در مرحله گلدهی' : 'لکه برگی در رشد رویشی';
        $visit = $record->visits()->create([
            'expert_id' => $expert->id, 'type' => 'initial', 'status' => 'completed', 'visited_at' => now()->subDays(8),
            'finalized_at' => now()->subDays(8), 'summary' => $symptom, 'recommendation' => 'پایش علائم در بازدید بعدی',
        ]);
        $zone = $record->zones()->firstOrFail();
        $cycle = $record->cycles()->firstOrFail();
        $location = ['zone_id' => $zone->id, 'cycle_id' => $cycle->id];
        $visit->zones()->attach($zone);
        $visit->cycles()->attach($cycle);
        $visit->entries()->create(['kind' => 'observation', 'title' => $symptom, ...$location]);
        $sample = $visit->entries()->create([
            'kind' => 'sample', 'title' => 'نمونه زه‌آب', 'sample_code' => 'DEMO-'.$record->id, 'lab_test' => 'ec',
            'lab_result' => $tomato ? 'high' : 'normal', ...$location,
        ]);
        $issue = new VisitIssue([
            'title' => $symptom, 'description' => 'علائم روی بخشی از بوته‌های سالن ثبت شد.',
            'status' => $tomato ? 'in_progress' : 'open', ...$location,
        ]);
        $issue->greenhouse_id = $record->id;
        $visit->issues()->save($issue);
        if ($tomato) {
            $issue->actions()->create([
                'expert_id' => $expert->id, 'title' => 'تنظیم آبیاری', 'status' => 'completed',
                'performed_on' => today()->subDays(7), 'evaluated_on' => today()->subDays(3),
                'outcome' => 'partial', 'result' => 'کاهش علائم و بهبود جزئی پس از چهار روز',
            ]);
            $issue->actions()->create([
                'expert_id' => $expert->id, 'title' => 'اندازه‌گیری مجدد شوری', 'status' => 'completed',
                'performed_on' => today()->subDay(),
            ]);
        }

        $reports = app(ReportWorkspace::class);
        $report = Report::create(['greenhouse_id' => $record->id, 'customer_id' => $record->customer_id, 'author_id' => $expert->id]);
        $content = [
            'greenhouse_name' => $record->name, 'customer_name' => $record->customer->full_name, 'expert_name' => $expert->name,
            'findings' => $symptom, 'conclusion' => 'ادامه پایش و مقایسه نتیجه در بازدید بعدی',
            'recommendation' => 'ثبت تغییر علائم', 'follow_up' => 'در بازدید بعدی',
            'primary_visit' => $reports->visitLabel($visit), 'samples' => [$sample->only(['id', 'visit_id', 'title', 'sample_code'])],
        ];
        $version = $report->versions()->create([
            'number' => 1, 'visit_id' => $visit->id, 'report_date' => today()->subDays(7), 'content' => $content,
            'finalized_at' => $tomato ? now()->subDays(7) : null, 'finalized_by' => $tomato ? $expert->id : null,
        ]);
        if ($tomato) {
            $reports->issue($version, $mobile);
            app(ActivityLogger::class)->log($record, 'report_finalized', description: $report->number.'/1', actor: $expert);
        }
    }

    private function seedAssistantUsage(User $senior): void
    {
        foreach ([0 => 5, 1 => 3, 3 => 7, 6 => 2, 14 => 4, 32 => 6] as $daysAgo => $requests) {
            for ($i = 0; $i < $requests; $i++) {
                $operation = $i % 3 === 0 ? 'embedding' : 'answer';
                $successful = $i !== 4;
                DB::table('assistant_usage')->insert([
                    'user_id' => $senior->id, 'operation' => $operation, 'model' => 'demo-'.$operation,
                    'input_tokens' => $successful ? 280 + $daysAgo * 24 : 0,
                    'output_tokens' => $successful && $operation === 'answer' ? 130 + $daysAgo * 4 : 0,
                    'successful' => $successful, 'error_code' => $successful ? null : 'rate_limit_exceeded',
                    'duration_ms' => 300 + $daysAgo * 8, 'created_at' => now()->subDays($daysAgo),
                ]);
            }
        }
    }
}
