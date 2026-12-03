<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class DemoEmailOtp extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $otp) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your MDE demo verification code',
        );
    }

    public function content(): Content
    {
        $otp = htmlspecialchars($this->otp, ENT_QUOTES, 'UTF-8');

        return new Content(
            htmlString: <<<HTML
                <p>Use this code to verify your email and access the MDE Point of Sale demo:</p>
                <p style="font-size: 24px; font-weight: bold; letter-spacing: 6px;">{$otp}</p>
                <p>This code expires in 10 minutes. If you did not request it, you can ignore this email.</p>
                HTML,
        );
    }
}
