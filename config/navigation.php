<?php

use App\Enums\WorkspacePermission;

return [
    'items' => [
        ['label' => 'داشبورد', 'route' => 'dashboard', 'icon' => 'layout-dashboard'],
        ['label' => 'گلخانه‌ها', 'route' => 'greenhouses.index', 'active' => 'greenhouses.*', 'icon' => 'warehouse'],
        ['label' => 'مشتریان', 'route' => 'customers.index', 'permission' => WorkspacePermission::ViewContact, 'icon' => 'users'],
        ['label' => 'دستیار هوش مصنوعی', 'route' => 'assistant.general', 'active' => 'assistant.*', 'icon' => 'bot'],
        ['label' => 'گزارش‌ها', 'route' => 'reports.overview', 'active' => 'reports.*', 'permissions' => WorkspacePermission::reports(), 'icon' => 'clipboard-check'],
        ['label' => 'پیامک', 'route' => 'sms.index', 'permission' => WorkspacePermission::ShareReports, 'icon' => 'layers'],
        ['label' => 'تنظیمات', 'route' => 'settings.index', 'icon' => 'sliders-horizontal'],
    ],
    'settings' => [
        ['label' => 'قالب‌های پیامک', 'route' => 'admin.sms-templates', 'roles' => ['super_admin']],
        ['label' => 'تنظیمات پیامک', 'route' => 'admin.sms-settings', 'roles' => ['super_admin']],
        ['label' => 'مدیریت دستیار', 'route' => 'admin.assistant', 'roles' => ['super_admin']],
        ['label' => 'منابع بانک دانش', 'route' => 'assistant.sources', 'roles' => null, 'permission' => WorkspacePermission::ManageAssistantSources],
        ['label' => 'مدیریت کارشناسان', 'route' => 'admin.experts', 'roles' => ['super_admin']],
        ['label' => 'سربرگ گزارش', 'route' => 'admin.report-branding', 'roles' => ['super_admin']],
        ['label' => 'سابقه فعالیت‌ها', 'route' => 'admin.activity', 'roles' => ['super_admin']],
        ['label' => 'گزینه‌های پیشنهادی', 'route' => 'admin.catalog', 'roles' => ['super_admin']],
    ],
];
