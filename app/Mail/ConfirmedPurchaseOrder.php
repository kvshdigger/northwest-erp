<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class ConfirmedPurchaseOrder extends Mailable
{
    public function __construct(public array $document, public string $pdf) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Purchase order '.$this->document['reference'].' — '.$this->document['company']);
    }

    public function content(): Content
    {
        return new Content(view: 'finance.purchase-order-email', with: $this->document);
    }

    public function attachments(): array
    {
        return [Attachment::fromData(fn () => $this->pdf, preg_replace('/[^A-Za-z0-9_-]/', '-', $this->document['reference']).'.pdf')->withMime('application/pdf')];
    }
}
