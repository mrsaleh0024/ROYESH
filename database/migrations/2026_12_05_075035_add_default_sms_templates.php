<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sms_templates', function (Blueprint $table): void {
            $table->string('default_key', 40)->nullable()->unique();
        });

        $now = now();
        $templates = [
            'visit-confirmation' => ['اعلام زمان بازدید', '{{customer}} عزیز، بازدید گلخانه «{{greenhouse}}» برای {{visit}} برنامه‌ریزی شد. هوکارو'],
            'visit-reminder' => ['یادآوری بازدید', '{{customer}} عزیز، یادآوری می‌کنیم بازدید گلخانه «{{greenhouse}}» در {{visit}} انجام می‌شود. هوکارو'],
            'visit-rescheduled' => ['تغییر زمان بازدید', '{{customer}} عزیز، زمان بازدید گلخانه «{{greenhouse}}» به {{visit}} تغییر کرد. هوکارو'],
            'visit-cancelled' => ['لغو بازدید', '{{customer}} عزیز، بازدید برنامه‌ریزی‌شدهٔ گلخانه «{{greenhouse}}» لغو شد. زمان جدید پس از هماهنگی اطلاع‌رسانی می‌شود. هوکارو'],
            'report-ready' => ['ارسال لینک گزارش', '{{customer}} عزیز، گزارش گلخانه «{{greenhouse}}» آماده است. مشاهدهٔ گزارش: {{report}}'],
            'follow-up' => ['پیگیری پس از بازدید', '{{customer}} عزیز، برای پیگیری نتیجهٔ بازدید گلخانه «{{greenhouse}}» آمادهٔ هماهنگی با شما هستیم. لطفاً در صورت نیاز با کارشناس خود تماس بگیرید. هوکارو'],
        ];

        $rows = [];
        foreach ($templates as $key => [$name, $body]) {
            $rows[] = ['default_key' => $key, 'name' => $name, 'body' => $body, 'created_at' => $now, 'updated_at' => $now];
        }
        DB::table('sms_templates')->insert($rows);
    }

    public function down(): void
    {
        DB::table('sms_templates')->whereNotNull('default_key')->delete();

        Schema::table('sms_templates', function (Blueprint $table): void {
            $table->dropUnique(['default_key']);
            $table->dropColumn('default_key');
        });
    }
};
