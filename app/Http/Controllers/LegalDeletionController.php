<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Policies\ApplicationPolicy;
use App\Services\LegalDeletionRequests;
use App\Support\LegalDeletionInput;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class LegalDeletionController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('manageLegalDeletions', Application::class);
        $raw = $request->query('ulid');
        $id = LegalDeletionInput::id($raw);
        abort_if($raw !== null && $id === null, 422, __('legal.invalid'));
        $service = app(LegalDeletionRequests::class);
        $status = $id ? $service->status($request->user(), $id) : ['state' => 'none', 'active' => null];
        $preview = $id && $status['state'] !== 'completed' ? app(ApplicationPolicy::class)->legalDeletionPreview($request->user(), $id) : null;

        return view('legal-deletion.index', compact('id', 'status', 'preview') + ['enabled' => $service->enabled()]);
    }

    public function submit(Request $request, string $id)
    {
        return $this->perform($request, $id, false);
    }

    public function retry(Request $request, string $id)
    {
        return $this->perform($request, $id, true);
    }

    private function perform(Request $request, string $id, bool $retry)
    {
        try {
            $result = app(LegalDeletionRequests::class)->submit($request->user(), $id,
                $request->only('basis', 'external_ticket', 'confirm_ulid', 'identity_confirmed', 'code'), $retry, $request);

            return $request->expectsJson() ? response()->json($result, 202) : redirect()->route('legal-deletions.index', ['ulid' => $id]);
        } catch (ValidationException $exception) {
            if (isset($exception->errors()['code'])) {
                $request->attributes->set('legal-deletion-result', 'rejected_mfa');
            }

            return $request->expectsJson() ? response()->json(['message' => __('legal.invalid'), 'errors' => $exception->errors()], 422)
                : redirect()->route('legal-deletions.index', ['ulid' => $id])->withErrors($exception->errors());
        } catch (AuthorizationException $exception) {
            $request->attributes->set('legal-deletion-result', 'rejected_access');
            throw $exception;
        } catch (HttpExceptionInterface $exception) {
            throw $exception;
        } catch (Throwable) {
            $request->attributes->set('legal-deletion-result', 'rejected_unavailable');
            abort(503, __('legal.unavailable'));
        }
    }
}
