<?php

namespace App\Http\Controllers;

use App\Services\Sms\LogReportSmsGateway;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SmsTemplateController extends Controller
{
    public const VARIABLES = [
        'customer' => ['نام مشتری', 'مریم احمدی'],
        'greenhouse' => ['نام گلخانه', 'گلخانه بهار'],
        'visit' => ['زمان بازدید', '۱۴۰۵/۰۹/۲۰، ساعت ۱۰:۳۰'],
        'report' => ['لینک گزارش', 'https://hookaro.example/r/example'],
    ];

    public function index(Request $request): View
    {
        $templates = DB::table('sms_templates')->orderBy('name')->paginate(20);
        $selected = $request->filled('template')
            ? DB::table('sms_templates')->find($request->integer('template'))
            : null;
        abort_if($request->filled('template') && ! $selected, 404);

        return view('workspace.sms-templates', [
            'templates' => $templates->withQueryString(),
            'selected' => $selected,
            'variables' => self::VARIABLES,
        ]);
    }

    public function testLog(LogReportSmsGateway $gateway): RedirectResponse
    {
        try {
            $gateway->test();
        } catch (\RuntimeException) {
            return back()->withErrors(['connection' => 'ثبت پیام آزمایشی در لاگ انجام نشد.']);
        }

        return back()->with('sms_notice', 'پیام آزمایشی در لاگ سرور ثبت شد.');
    }

    public function save(Request $request, ?int $template = null): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'body' => ['required', 'string', 'max:1000'],
        ], attributes: ['name' => 'نام قالب', 'body' => 'متن پیامک']);

        preg_match_all('/\{\{([^{}]*)\}\}/u', $data['body'], $matches);
        if (array_diff($matches[1], array_keys(self::VARIABLES))) {
            throw ValidationException::withMessages(['body' => 'متغیرها را از دکمه‌های زیر متن انتخاب کنید.']);
        }

        $table = DB::table('sms_templates');
        $data['updated_at'] = now();
        if ($template === null) {
            $template = $table->insertGetId($data + ['created_at' => now()]);
        } else {
            abort_unless($table->where('id', $template)->update($data), 404);
        }

        return to_route('admin.sms-templates', ['template' => $template])->with('sms_notice', 'قالب ذخیره شد.');
    }
}
