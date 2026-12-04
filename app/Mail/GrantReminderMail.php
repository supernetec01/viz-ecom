<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class GrantReminderMail extends Mailable
{
    public function __construct(public string $companyName, public string $jobTitle, public string $end) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('maintenance.reminder_title'));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.grant-reminder');
    }
}
