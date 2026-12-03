<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class TenantAccountCredentials extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $businessName,
        public string $ownerName,
        public string $loginEmail,
        public string $password,
        public string $loginUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Your {$this->businessName} account is ready",
        );
    }

    public function content(): Content
    {
        $businessName = htmlspecialchars($this->businessName, ENT_QUOTES, 'UTF-8');
        $ownerName = htmlspecialchars($this->ownerName, ENT_QUOTES, 'UTF-8');
        $loginEmail = htmlspecialchars($this->loginEmail, ENT_QUOTES, 'UTF-8');
        $password = htmlspecialchars($this->password, ENT_QUOTES, 'UTF-8');
        $loginUrl = htmlspecialchars($this->loginUrl, ENT_QUOTES, 'UTF-8');

        return new Content(
            htmlString: <<<HTML
                <p>Hello {$ownerName},</p>
                <p>Your {$businessName} account is ready. Sign in using the link below:</p>
                <p><a href="{$loginUrl}">Open the {$businessName} login page</a></p>
                <p><strong>Business:</strong> {$businessName}<br>
                <strong>Login email:</strong> {$loginEmail}<br>
                <strong>Temporary password:</strong> {$password}</p>
                <p>Please change your password after signing in and keep these credentials private.</p>
                HTML,
        );
    }
}
