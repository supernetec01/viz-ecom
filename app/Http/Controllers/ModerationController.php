<?php

namespace App\Http\Controllers;

use App\Models\JobReport;
use App\Services\AccessGrantLifecycle;
use App\Services\CompanyModeration;
use App\Services\ReportModeration;
use App\Support\ApplicationRestriction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class ModerationController extends Controller
{
    public function job(Request $request, string $id, ReportModeration $moderation)
    {
        $job = $moderation->job($request->user(), $id);

        return view('moderation.job', ['job' => $job, 'removed' => app(ApplicationRestriction::class)->jobRemoved($job->id),
            'history' => DB::table('job_moderations')->where('job_id', $job->id)->orderByDesc('id')->limit(100)->get(),
            'reports' => JobReport::where('job_id', $job->id)->where('status', 'pending')->orderBy('id')->limit(50)->get()]);
    }

    public function company(Request $request, string $id, ReportModeration $moderation, AccessGrantLifecycle $lifecycle)
    {
        $company = $moderation->company($request->user(), $id);
        $grants = $lifecycle->companyAffected($company->id);

        return view('moderation.company', ['company' => $company, 'grants' => $grants,
            'signature' => $lifecycle->companySignature($request->user(), $company->id, $grants),
            'blocked' => app(ApplicationRestriction::class)->companyBlocked($company->id),
            'history' => DB::table('company_moderations')->where('company_id', $company->id)->orderByDesc('id')->limit(100)->get()]);
    }

    public function jobAction(Request $request, string $id, string $action)
    {
        return $this->perform($request, fn () => app(ReportModeration::class)->changeJob($request->user(), $id, $action, $request->only('reason'), $request));
    }

    public function companyAction(Request $request, string $id, string $action)
    {
        return $this->perform($request, fn () => app(CompanyModeration::class)->change($request->user(), $id, $action, $request->only('reason', 'code'), $request));
    }

    public function revoke(Request $request, string $id)
    {
        return $this->perform($request, fn () => app(AccessGrantLifecycle::class)->revokeCompany($request->user(), $id, $request->only('reason', 'preview_signature'), $request));
    }

    public function dismiss(Request $request, string $id)
    {
        return $this->perform($request, fn () => app(ReportModeration::class)->dismiss($request->user(), $id, $request->only('reason'), $request));
    }

    private function perform(Request $request, callable $callback)
    {
        try {
            $callback();
        } catch (ValidationException $exception) {
            return $request->expectsJson() ? response()->json(['message' => __('reports.invalid'), 'errors' => $exception->errors()], 422)
                : back()->withErrors($exception->errors());
        } catch (AuthorizationException|HttpExceptionInterface $exception) {
            throw $exception;
        } catch (Throwable) {
            abort(503, __('reports.unavailable'));
        }

        return $request->expectsJson() ? response()->json(['message' => __('reports.done')]) : back()->with('status', __('reports.done'));
    }
}
