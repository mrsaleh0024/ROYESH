<?php

namespace App\Http\Controllers;

use App\Enums\WorkspacePermission as Permission;
use App\Models\Customer;
use App\Models\Greenhouse;
use App\Models\Report;
use App\Models\ReportLink;
use App\Models\ReportVersion;
use App\Services\ActivityLogger;
use App\Services\AssistantGateway;
use App\Services\ReportWorkspace;
use App\Services\Sms\ReportSmsGateway;
use App\Services\WorkspaceRecords;
use App\Support\Mobile;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ReportController extends Controller
{
    public function __construct(private ReportWorkspace $workspace, private ActivityLogger $audit) {}

    public function index(Request $request, Greenhouse $greenhouse): View
    {
        $this->authorizeReport($request, $greenhouse);
        $customerArchive = $request->boolean('customer') && $greenhouse->customer_id;
        $reports = Report::query()
            ->when($customerArchive, fn ($query) => $query
                ->where('customer_id', $greenhouse->customer_id)
                ->whereIn('greenhouse_id', Greenhouse::withTrashed()->visibleTo($request->user())->select('id')),
                fn ($query) => $query->where('greenhouse_id', $greenhouse->id))
            ->with(['greenhouse' => fn ($query) => $query->withTrashed()->select('id', 'name')])->withCount('versions')->latest('id')->paginate(20)->withQueryString();

        return view('reports.index', compact('greenhouse', 'reports', 'customerArchive'));
    }

    public function create(Request $request, Greenhouse $greenhouse): View
    {
        $this->authorizeReport($request, $greenhouse, Permission::WriteReports);
        $visitId = $request->validate(['visit' => ['nullable', 'integer']])['visit'] ?? null;
        $visit = $visitId ? $this->workspace->visits($request, $greenhouse)->findOrFail($visitId) : null;

        return $this->form($request, $greenhouse, selectedVisit: $visit?->id, initial: $visit ? $this->workspace->visitContent($visit) : []);
    }

    public function visitSource(Request $request, Greenhouse $greenhouse, int $visit): JsonResponse
    {
        $this->authorizeReport($request, $greenhouse, Permission::WriteReports);
        $source = $this->workspace->visits($request, $greenhouse)->findOrFail($visit);

        return response()->json($this->workspace->visitContent($source), headers: ['Cache-Control' => 'private, no-store']);
    }

    public function visitDraft(Request $request, Greenhouse $greenhouse, int $visit, AssistantGateway $assistant): JsonResponse
    {
        $this->authorizeReport($request, $greenhouse, Permission::WriteReports);
        $notes = $this->workspace->visitContent($this->workspace->visits($request, $greenhouse)->findOrFail($visit));
        $headers = ['Cache-Control' => 'private, no-store'];
        if (! array_filter($notes)) {
            return response()->json(['message' => 'این بازدید هنوز یادداشت قابل استفاده ندارد.'], 422, $headers);
        }

        $draft = $assistant->reportDraft($notes, $request->user()->id);

        return $draft === null
            ? response()->json(['message' => 'دستیار فعلاً در دسترس نیست. می‌توانید یادداشت بازدید را از فرم ویرایش کنید.'], 503, $headers)
            : response()->json($draft, 200, $headers);
    }

    public function store(Request $request, Greenhouse $greenhouse): RedirectResponse
    {
        $this->authorizeReport($request, $greenhouse, Permission::WriteReports);
        $report = $this->persist(function (array &$paths) use ($request, $greenhouse): Report {
            $greenhouse = Greenhouse::whereKey($greenhouse->id)->lockForUpdate()->firstOrFail();
            if (! $greenhouse->customer_id) {
                $data = $request->validate(['customer_name' => ['required', 'string', 'max:120']], [], ['customer_name' => 'نام مشتری']);
                $customer = Customer::create(['full_name' => $data['customer_name']]);
                $greenhouse->customer()->associate($customer)->save();
            }
            $report = Report::create([
                'greenhouse_id' => $greenhouse->id,
                'customer_id' => $greenhouse->customer_id,
                'author_id' => $request->user()->id,
            ]);
            $data = $this->workspace->input($request, $greenhouse, null, $paths);
            $data['content'] += [
                'greenhouse_name' => $greenhouse->name,
                'customer_name' => $greenhouse->customer->full_name,
                'expert_name' => $request->user()->name,
            ];
            $report->versions()->create(['number' => 1] + $data);
            $this->audit->log($greenhouse, 'report_draft_saved', description: $report->number);

            return $report;
        });

        return $this->backToReport($greenhouse, $report, 'پیش‌نویس گزارش ذخیره شد.');
    }

    public function show(Request $request, Greenhouse $greenhouse, Report $report): Response
    {
        $this->authorizeReport($request, $greenhouse, report: $report);
        $versions = $report->versions()->select('id', 'report_id', 'number', 'finalized_at')->latest('number')->get();
        $number = $request->validate(['version' => ['nullable', 'integer', 'min:1']])['version'] ?? $versions->first()->number;
        $version = $report->versions()->where('number', $number)->firstOrFail();
        $version->setRelation('report', $report);
        $canShare = $request->user()->hasWorkspacePermission(Permission::ShareReports);
        $links = $canShare ? $version->links()->available()->orderBy('id')->get() : collect();
        $owners = $canShare ? $this->workspace->recipients($greenhouse) : collect();
        $activeVersion = $canShare ? $this->activeLinks($report)->available()->value('report_version_id') : null;
        $canSeeLabs = Gate::allows('viewLabResults', $greenhouse);
        $this->audit->log($greenhouse, 'report_viewed', description: $report->number.'/'.$version->number);

        return response()->view('reports.show', compact('greenhouse', 'report', 'versions', 'version', 'links', 'owners', 'activeVersion', 'canSeeLabs'), 200, [
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    public function edit(Request $request, Greenhouse $greenhouse, Report $report): View
    {
        $this->authorizeReport($request, $greenhouse, Permission::WriteReports, $report);
        $draft = $report->versions()->whereNull('finalized_at')->firstOrFail();

        return $this->form($request, $greenhouse, $report, $draft, $draft->visit_id);
    }

    public function update(Request $request, Greenhouse $greenhouse, Report $report): RedirectResponse
    {
        $this->authorizeReport($request, $greenhouse, Permission::WriteReports, $report);
        $this->persist(function (array &$paths) use ($request, $greenhouse, $report): void {
            $this->lock($report);
            $draft = $report->versions()->whereNull('finalized_at')->firstOrFail();
            $draft->update($this->workspace->input($request, $greenhouse, $draft, $paths));
            $this->audit->log($greenhouse, 'report_draft_saved', description: $report->number.'/'.$draft->number);
        });

        return $this->backToReport($greenhouse, $report, 'پیش‌نویس گزارش ذخیره شد.');
    }

    public function revise(Request $request, Greenhouse $greenhouse, Report $report): RedirectResponse
    {
        $this->authorizeReport($request, $greenhouse, Permission::WriteReports, $report);
        DB::transaction(function () use ($greenhouse, $report): void {
            $this->lock($report);
            $latest = $report->versions()->latest('number')->firstOrFail();
            if (! $latest->finalized_at) {
                return;
            }
            $report->versions()->create([
                'number' => $latest->number + 1,
                'visit_id' => $latest->visit_id,
                'report_date' => now('Asia/Tehran')->toDateString(),
                'content' => $latest->content,
            ]);
            $this->audit->log($greenhouse, 'report_revision_started', description: $report->number);
        });

        return redirect()->route('reports.edit', [$greenhouse, $report]);
    }

    public function finalize(Request $request, Greenhouse $greenhouse, Report $report): RedirectResponse
    {
        $this->authorizeReport($request, $greenhouse, Permission::FinalizeReports, $report);
        $data = $request->validate(['version' => ['required', 'integer']]);
        DB::transaction(function () use ($request, $greenhouse, $report, $data): void {
            $this->lock($report);
            $draft = $report->versions()->where('number', $data['version'])->whereNull('finalized_at')->firstOrFail();
            $content = $draft->content;
            Validator::make($content, [
                'greenhouse_name' => 'required|string',
                'customer_name' => 'required|string',
                'expert_name' => 'required|string',
                'findings' => 'required|string',
                'conclusion' => 'required|string',
                'follow_up' => 'required_with:recommendation|nullable|string',
            ], [], ['findings' => 'یافته‌ها', 'conclusion' => 'جمع‌بندی', 'follow_up' => 'موعد یا شرط پیگیری'])->validate();
            abort_if((filled($content['lab_results'] ?? null) || ! empty($content['samples'])) && Gate::denies('viewLabResults', $greenhouse), 403);
            $content['branding'] = json_decode(DB::table('report_branding')->where('id', 1)->value('assets') ?? '{}', true);
            $draft->update(['content' => $content, 'finalized_at' => now(), 'finalized_by' => $request->user()->id]);
            $this->audit->log($greenhouse, 'report_finalized', description: $report->number.'/'.$draft->number);
        });

        return $this->backToReport($greenhouse, $report, 'گزارش نهایی شد.');
    }

    public function createOwner(Request $request, Greenhouse $greenhouse, Report $report): View
    {
        $this->authorizeReportOwnerCreation($request, $greenhouse, $report);

        return view('workspace.customer-form', [
            'customer' => new Customer,
            'ownerGreenhouse' => $greenhouse,
            'formAction' => route('reports.owners.store', [$greenhouse, $report]),
            'returnUrl' => route('reports.show', [$greenhouse, $report]).'#report-delivery',
        ]);
    }

    public function storeOwner(Request $request, Greenhouse $greenhouse, Report $report, WorkspaceRecords $records): RedirectResponse
    {
        $this->authorizeReportOwnerCreation($request, $greenhouse, $report);

        DB::transaction(function () use ($request, $greenhouse, $records): void {
            $record = Greenhouse::query()->lockForUpdate()->findOrFail($greenhouse->id);
            $customer = $records->createCustomer($request->user(), $request->all());

            if ($record->customer_id === null && ! $record->additionalOwners()->exists()) {
                $record->update(['customer_id' => $customer->id]);
            } else {
                $record->additionalOwners()->attach($customer->id);
            }

            $this->audit->log($record, 'owner_added', ['owner_customer_id' => ['old' => null, 'new' => $customer->id]]);
        }, 3);

        return redirect()->to(route('reports.show', [$greenhouse, $report]).'#report-delivery')
            ->with('status', 'مشتری ثبت و به گلخانه متصل شد. اکنون می‌توانید او را به‌عنوان گیرنده انتخاب کنید.');
    }

    private function authorizeReportOwnerCreation(Request $request, Greenhouse $greenhouse, Report $report): void
    {
        $this->authorizeReport($request, $greenhouse, Permission::ShareReports, $report);
        Gate::authorize('create', Customer::class);
        Gate::authorize('manageOwners', $greenhouse);
    }

    public function issue(Request $request, Greenhouse $greenhouse, Report $report): RedirectResponse
    {
        $this->authorizeReport($request, $greenhouse, Permission::ShareReports, $report);
        $data = $request->validate([
            'version' => ['required', 'integer'],
            'recipients' => ['required_with:days', 'array', 'min:1', 'max:50'],
            'recipients.*' => ['required', 'integer', 'distinct'],
            'days' => ['sometimes', 'required', 'integer', 'in:1,7,30'],
        ]);
        DB::transaction(function () use ($greenhouse, $report, $data): void {
            $this->lock($report);
            $version = $report->versions()->whereNotNull('finalized_at')->latest('number')->firstOrFail();
            abort_unless($version->number === (int) $data['version'], 409);
            $greenhouse = Greenhouse::whereKey($greenhouse->id)->lockForUpdate()->firstOrFail();
            $owners = $this->workspace->recipients($greenhouse);
            $recipients = [];
            if (isset($data['recipients'])) {
                foreach ($data['recipients'] as $id) {
                    if (! $owners->has($id)) {
                        throw ValidationException::withMessages(['link' => 'فقط مالکان همین گلخانه می‌توانند گیرنده گزارش باشند.']);
                    }
                    $recipients[$id] = $owners->get($id)['mobile'];
                }
            } else {
                $recipients[0] = $this->workspace->recipient($report, $greenhouse);
                if (! Mobile::isValid($recipients[0])) {
                    throw ValidationException::withMessages(['link' => 'ابتدا شماره موبایل معتبر گلخانه‌دار را در پرونده ثبت کنید.']);
                }
            }

            $revoked = $this->activeLinks($report)->available()->where('report_version_id', '!=', $version->id)->update(['revoked_at' => now()]);
            if ($revoked) {
                $this->audit->log($greenhouse, 'report_link_revoked', description: $report->number);
            }
            foreach ($recipients as $id => $mobile) {
                $recipientId = $id ?: null;
                if ($version->links()->available()->where('recipient_id', $recipientId)->exists()) {
                    continue;
                }
                $this->workspace->issue($version, $mobile, $recipientId, (int) ($data['days'] ?? 7));
                $this->audit->log($greenhouse, 'report_link_issued', description: $report->number.'/'.$version->number);
            }
        });

        return $this->backToReport($greenhouse, $report, 'لینک اختصاصی صادر شد.', (int) $data['version']);
    }

    public function revoke(Request $request, Greenhouse $greenhouse, Report $report, int $link): RedirectResponse
    {
        $this->authorizeReport($request, $greenhouse, Permission::ShareReports, $report);
        $number = DB::transaction(function () use ($greenhouse, $report, $link): int {
            $this->lock($report);
            $link = $this->activeLinks($report)->with('version')->findOrFail($link);
            if (! $link->revoked_at) {
                $link->update(['revoked_at' => now()]);
                $this->audit->log($greenhouse, 'report_link_revoked', description: $report->number.'/'.$link->version->number);
            }

            return $link->version->number;
        });

        return $this->backToReport($greenhouse, $report, 'لینک لغو شد.', $number);
    }

    public function sms(Request $request, Greenhouse $greenhouse, Report $report, int $link, ReportSmsGateway $gateway): RedirectResponse
    {
        $this->authorizeReport($request, $greenhouse, Permission::ShareReports, $report);
        try {
            [$delivered, $number] = DB::transaction(function () use ($gateway, $greenhouse, $report, $link, $request): array {
                $this->lock($report);
                $link = $this->activeLinks($report)->with('version')->available()->findOrFail($link);
                $greenhouse = Greenhouse::whereKey($greenhouse->id)->lockForUpdate()->firstOrFail();
                $mobile = $link->recipient_id === null
                    ? $this->workspace->recipient($report, $greenhouse)
                    : ($this->workspace->recipients($greenhouse)->get($link->recipient_id)['mobile'] ?? '');
                if (! Mobile::isValid($mobile) || $link->mobile !== $mobile) {
                    throw ValidationException::withMessages(['link' => 'شماره گیرنده تغییر کرده است. لینک را لغو و دوباره صادر کنید.']);
                }
                if ($link->last_sms_at?->isAfter(now()->subMinute())) {
                    throw ValidationException::withMessages(['link' => 'برای ارسال دوباره یک دقیقه صبر کنید.']);
                }
                $url = $link->publicUrl();
                $title = $link->version->number > 1 ? 'نسخه اصلاحی گزارش گلخانه' : 'گزارش گلخانه';
                $message = "{$title}\n{$url}";
                if ($link->recipient_id === null) {
                    $message .= "\nکلید مشاهده: {$link->code}";
                }
                try {
                    $delivered = $gateway->sendReport($link->mobile, $message);
                } catch (\RuntimeException $exception) {
                    if ($exception::class !== \RuntimeException::class) {
                        throw $exception;
                    }
                    $delivered = null;
                }
                $now = now();
                $greenhouse->schedules()->create([
                    'actor_id' => $request->user()->id,
                    'customer_id' => $link->recipient_id ?? $report->customer_id,
                    'kind' => 'sms',
                    'title' => 'پیامک گزارش '.$report->number,
                    'status' => match ($delivered) {
                        true => 'sent', false => 'simulated', null => 'failed'
                    },
                    'scheduled_at' => $now,
                    'processed_at' => $now,
                ]);
                if ($delivered === null) {
                    $this->audit->log($greenhouse, 'report_sms_failed', description: $report->number.'/'.$link->version->number);

                    return [null, $link->version->number];
                }
                $link->update(['last_sms_at' => $now]);
                $this->audit->log($greenhouse, $delivered ? 'report_sms_sent' : 'report_sms_logged', description: $report->number.'/'.$link->version->number);

                return [$delivered, $link->version->number];
            });
        } catch (\RuntimeException $exception) {
            if ($exception::class !== \RuntimeException::class) {
                throw $exception;
            }

            return back()->withErrors(['link' => 'ثبت ارسال پیامک انجام نشد.']);
        }

        if ($delivered === null) {
            return back()->withErrors(['link' => 'ثبت ارسال پیامک انجام نشد.']);
        }

        return $this->backToReport($greenhouse, $report, $delivered ? 'پیامک ارسال شد.' : 'پیامک آزمایشی در لاگ ثبت شد.', $number);
    }

    public function asset(Request $request, Greenhouse $greenhouse, Report $report, int $version, string $asset): StreamedResponse
    {
        $this->authorizeReport($request, $greenhouse, report: $report);
        $record = $report->versions()->where('number', $version)->firstOrFail();
        $response = PublicReportController::file($record, $asset);
        $this->audit->log($greenhouse, 'report_attachment_downloaded', description: $report->number.'/'.$version);

        return $response;
    }

    public function branding(): View
    {
        return view('reports.branding', ['assets' => json_decode(DB::table('report_branding')->where('id', 1)->value('assets') ?? '{}', true)]);
    }

    public function brandingAsset(string $asset): StreamedResponse
    {
        $assets = json_decode(DB::table('report_branding')->where('id', 1)->value('assets') ?? '{}', true);
        $file = $assets[$asset] ?? null;
        $storage = Storage::disk('local');
        abort_unless($file && $storage->exists($file['path']), 404);

        return $storage->response($file['path'], null, [
            'Cache-Control' => 'private, no-store',
            'Content-Type' => $file['mime'],
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function updateBranding(Request $request): RedirectResponse
    {
        $rules = [];
        foreach (['logo', 'stamp', 'signature'] as $field) {
            $rules[$field] = ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=2400,max_height=2400'];
            $rules['remove_'.$field] = ['nullable', 'boolean'];
        }
        $data = $request->validate($rules);
        $this->persist(function (array &$paths) use ($data): void {
            DB::table('report_branding')->insertOrIgnore(['id' => 1, 'assets' => '{}']);
            $assets = json_decode(DB::table('report_branding')->where('id', 1)->lockForUpdate()->value('assets'), true);
            foreach (['logo', 'stamp', 'signature'] as $field) {
                if (isset($data[$field])) {
                    $assets[$field] = $this->workspace->storeAsset($data[$field], $paths);
                } elseif ($data['remove_'.$field] ?? false) {
                    unset($assets[$field]);
                }
            }
            DB::table('report_branding')->where('id', 1)->update(['assets' => json_encode($assets, JSON_THROW_ON_ERROR)]);
        });

        return back()->with('status', 'سربرگ گزارش ذخیره شد.');
    }

    private function form(Request $request, Greenhouse $greenhouse, ?Report $report = null, ?ReportVersion $draft = null, ?int $selectedVisit = null, array $initial = []): View
    {
        $canSeeLabs = Gate::allows('viewLabResults', $greenhouse);
        $visits = $this->workspace->visits($request, $greenhouse)->latest('visited_at')->get(['id', 'type', 'visited_at']);
        $samples = $this->workspace->samples($request, $greenhouse)->latest('id')->get(['id', 'visit_id', 'title', 'sample_code']);
        $photos = $this->workspace->photos($request, $greenhouse)->latest('id')->get(['id', 'visit_id']);
        $content = $draft?->content ?? $initial;

        return view('reports.form', compact('greenhouse', 'report', 'draft', 'selectedVisit', 'content', 'visits', 'samples', 'photos', 'canSeeLabs'));
    }

    private function authorizeReport(Request $request, Greenhouse $greenhouse, ?Permission $permission = null, ?Report $report = null): void
    {
        abort_if($report && $report->greenhouse_id !== $greenhouse->id, 404);
        abort_unless($this->workspace->canView($request->user(), $greenhouse), 403);
        abort_if($permission && ! $request->user()->hasWorkspacePermission($permission), 403);
    }

    private function lock(Report $report): void
    {
        Report::whereKey($report->id)->lockForUpdate()->firstOrFail();
    }

    private function activeLinks(Report $report): Builder
    {
        return ReportLink::whereIn('report_version_id', $report->versions()->select('id'));
    }

    private function persist(callable $operation): mixed
    {
        $paths = [];
        try {
            return DB::transaction(function () use ($operation, &$paths): mixed {
                return $operation($paths);
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($paths);

            throw $exception;
        }
    }

    private function backToReport(Greenhouse $greenhouse, Report $report, string $status, ?int $number = null): RedirectResponse
    {
        return redirect()->route('reports.show', array_filter(['greenhouse' => $greenhouse, 'report' => $report, 'version' => $number]))->with('status', $status);
    }
}
