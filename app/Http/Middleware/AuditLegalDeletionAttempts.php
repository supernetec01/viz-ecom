<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\RecordAudit;
use App\Support\LegalDeletionInput;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class AuditLegalDeletionAttempts
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('POST') || ! $request->is('app/xoa-ho-so-phap-ly', 'app/xoa-ho-so-phap-ly/*')) {
            return $next($request);
        }
        try {
            $response = $next($request);
        } catch (Throwable $exception) {
            if (! $this->record($request)) {
                return response(__('legal.unavailable'), 503);
            }
            throw $exception;
        }

        return $this->record($request) ? $response : response(__('legal.unavailable'), 503);
    }

    private function record(Request $request): bool
    {
        if ($request->attributes->get('legal-deletion-audited') === true) {
            return true;
        }
        try {
            $actorId = $request->attributes->get('legal-deletion-actor');
            $actor = $actorId ? User::find($actorId) : $request->user();
            app(RecordAudit::class)->legalDeletion($actor, LegalDeletionInput::id($request->route('id')),
                LegalDeletionInput::basis($request->input('basis')), LegalDeletionInput::ticket($request->input('external_ticket')),
                $request->attributes->get('legal-deletion-result', 'rejected_transport'));
            $request->attributes->set('legal-deletion-audited', true);

            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
