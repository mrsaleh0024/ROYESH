<?php

namespace App\Enums;

enum WorkspacePermission: string
{
    case AllGreenhouses = 'all_greenhouses';
    case CreateGreenhouse = 'create_greenhouse';
    case EditGreenhouse = 'edit_greenhouse';
    case ViewContact = 'view_contact';
    case ViewInternalNotes = 'view_internal_notes';
    case ViewLabResults = 'view_lab_results';
    case ViewVisits = 'view_visits';
    case RecordVisits = 'record_visits';
    case FinalizeVisits = 'finalize_visits';
    case EditFinalVisits = 'edit_final_visits';
    case ManageVisitIssues = 'manage_visit_issues';

    case WriteReports = 'write_reports';
    case FinalizeReports = 'finalize_reports';
    case ShareReports = 'share_reports';
    case ManageAssistantSources = 'manage_assistant_sources';

    public static function reports(): array
    {
        return [self::WriteReports, self::FinalizeReports, self::ShareReports];
    }

    public static function visits(): array
    {
        return [self::ViewVisits, self::RecordVisits, self::FinalizeVisits, self::EditFinalVisits, self::ManageVisitIssues];
    }

    public function label(): string
    {
        return match ($this) {
            self::AllGreenhouses => 'مشاهده همه گلخانه‌ها',
            self::CreateGreenhouse => 'ایجاد گلخانه',
            self::EditGreenhouse => 'ویرایش پرونده، بخش‌ها و کشت‌ها',
            self::ViewContact => 'مشاهده اطلاعات تماس و نشانی',
            self::ViewInternalNotes => 'مشاهده یادداشت‌های داخلی',
            self::ViewLabResults => 'مشاهده نتایج آزمایش',
            self::ViewVisits => 'مشاهده بازدیدها و تحلیل‌ها',
            self::RecordVisits => 'برنامه‌ریزی و ثبت بازدید',
            self::FinalizeVisits => 'نهایی‌سازی بازدید',
            self::EditFinalVisits => 'ویرایش بازدید نهایی',
            self::ManageVisitIssues => 'مدیریت مشکلات و اقدامات',
            self::WriteReports => 'ساخت و ویرایش پیش‌نویس گزارش',
            self::FinalizeReports => 'نهایی‌سازی گزارش',
            self::ShareReports => 'مدیریت لینک گزارش و ارسال پیامک',
            self::ManageAssistantSources => 'مدیریت منابع بانک دانش',
        };
    }
}
