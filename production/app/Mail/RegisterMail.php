<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The Owner's daily register (Excel) by email (R55). Plain words only; the workbook is attached. */
class RegisterMail extends Mailable
{
    use Queueable;

    public function __construct(public string $file, public string $fileName, public string $dayLabel, public array $lines) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Khulna Turf register · '.$this->dayLabel);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.register', with: ['dayLabel' => $this->dayLabel, 'lines' => $this->lines]);
    }

    /** @return array<int,Attachment> */
    public function attachments(): array
    {
        return [Attachment::fromData(fn () => $this->file, $this->fileName)->withMime('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')];
    }
}
