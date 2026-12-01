<?php

return [
    'items' => [
        ['label' => 'داشبورد', 'route' => 'dashboard', 'roles' => null],
        ['label' => 'مدیریت کارشناسان', 'route' => 'admin.experts', 'roles' => ['super_admin']],
        ['label' => 'سابقه فعالیت‌ها', 'route' => 'admin.activity', 'roles' => ['super_admin']],
        ['label' => 'گزینه‌های پیشنهادی', 'route' => 'admin.catalog', 'roles' => ['super_admin']],
    ],
];
