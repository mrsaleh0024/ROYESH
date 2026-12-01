<?php

use App\Enums\WorkspacePermission;

return [
    'items' => [
        ['label' => 'داشبورد', 'route' => 'dashboard', 'roles' => null],
        ['label' => 'مدیریت دستیار', 'route' => 'admin.assistant', 'roles' => ['super_admin']],
        ['label' => 'منابع بانک دانش', 'route' => 'assistant.sources', 'roles' => null, 'permission' => WorkspacePermission::ManageAssistantSources],
        ['label' => 'مدیریت کارشناسان', 'route' => 'admin.experts', 'roles' => ['super_admin']],
        ['label' => 'سربرگ گزارش', 'route' => 'admin.report-branding', 'roles' => ['super_admin']],
        ['label' => 'سابقه فعالیت‌ها', 'route' => 'admin.activity', 'roles' => ['super_admin']],
        ['label' => 'گزینه‌های پیشنهادی', 'route' => 'admin.catalog', 'roles' => ['super_admin']],
    ],
];
