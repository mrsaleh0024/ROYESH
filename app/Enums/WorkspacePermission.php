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

    public function label(): string
    {
        return match ($this) {
            self::AllGreenhouses => 'مشاهده همه گلخانه‌ها',
            self::CreateGreenhouse => 'ایجاد گلخانه',
            self::EditGreenhouse => 'ویرایش پرونده، بخش‌ها و کشت‌ها',
            self::ViewContact => 'مشاهده اطلاعات تماس و نشانی',
            self::ViewInternalNotes => 'مشاهده یادداشت‌های داخلی',
            self::ViewLabResults => 'مشاهده نتایج آزمایش',
        };
    }
}
