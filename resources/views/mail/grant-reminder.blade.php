<!doctype html>
<html lang="vi"><body>
<h1>{{ __('maintenance.reminder_title') }}</h1>
<p>{{ __('maintenance.reminder_body', ['company' => $companyName, 'job' => $jobTitle, 'end' => $end]) }}</p>
<p><a href="{{ url('/app') }}">{{ __('maintenance.open_app') }}</a></p>
</body></html>
