<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class DemoAccessCredentials extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $businessName,
        public string $loginEmail,
        public string $password,
        public string $accessUrl,
        public string $role,
        public string $expiresAt,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your MDE demo account is ready',
        );
    }

    public function content(): Content
    {
        $businessName = htmlspecialchars($this->businessName, ENT_QUOTES, 'UTF-8');
        $loginEmail = htmlspecialchars($this->loginEmail, ENT_QUOTES, 'UTF-8');
        $password = htmlspecialchars($this->password, ENT_QUOTES, 'UTF-8');
        $accessUrl = htmlspecialchars($this->accessUrl, ENT_QUOTES, 'UTF-8');
        $role = htmlspecialchars($this->role, ENT_QUOTES, 'UTF-8');
        $expiresAt = htmlspecialchars($this->expiresAt, ENT_QUOTES, 'UTF-8');

        return new Content(
            htmlString: <<<HTML
                <p>Your {$businessName} demo account is ready.</p>
                <p><strong>Role:</strong> {$role}</p>
                <p><strong>Login email:</strong> {$loginEmail}<br>
                <strong>Password:</strong> {$password}</p>
                <p><a href="{$accessUrl}">Open the demo login page</a></p>
                <p>This demo is available until {$expiresAt}. These credentials are for the demo only; do not reuse this password elsewhere.</p>
                HTML,
        );
    }
}
