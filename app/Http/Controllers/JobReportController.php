<?php

namespace App\Http\Controllers;

use App\Models\Job;
use App\Services\SubmitJobReport;
use App\Services\VerifyTurnstile;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class JobReportController extends Controller
{
    public function show(Request $request, string $id, SubmitJobReport $service)
    {
        abort_unless($service->validId($id), 404);
        abort_unless(Job::publiclyViewable()->whereKey($id)->exists(), 404);
        abort_unless($service->available(), 503, __('reports.unavailable'));
        $request->attributes->set('report-form', true);

        return view('public.report-job', ['jobId' => $id, 'siteKey' => app(VerifyTurnstile::class)->siteKey()]);
    }

    public function store(Request $request, string $id, SubmitJobReport $service)
    {
        try {
            $service->submit($id, (string) $request->ip(), $request->only('reason', 'cf-turnstile-response'));
        } catch (ValidationException $exception) {
            if ($request->expectsJson()) {
                return response()->json(['message' => __('reports.invalid'), 'errors' => $exception->errors()], 422);
            }

            // Never flash tokens, IP, or forged free-text fields into the session.
            return redirect()->route('reports.create', $id)->withErrors($exception->errors());
        } catch (HttpExceptionInterface $exception) {
            throw $exception;
        } catch (\Throwable) {
            abort(503, __('reports.unavailable'));
        }

        return redirect()->route('reports.thanks');
    }
}
