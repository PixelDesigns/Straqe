<?php

declare(strict_types=1);

namespace App\Shop\Mail;

use App\Content\PublicUrls;
use App\Shop\Customers\Customer;
use App\Shop\Storefront\AccountPages;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To a customer: confirm the address ("verify"), a new password ("reset"), or that there is an account already ("exists"). */
class CustomerMail extends Mailable implements ShouldQueue
{
    use Queueable;

    /** @param string|null $url the link of the letter, with its token */
    public function __construct(public string $customerId, public string $kind, public ?string $url = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: (string) __("shop_public.account.mail.{$this->kind}.subject"));
    }

    public function content(): Content
    {
        $customer = Customer::query()->findOrFail($this->customerId);

        return new Content(markdown: 'shop.mail-customer', with: [
            'name' => $customer->name,
            'kind' => $this->kind,
            // Who forgot that they have an account gets the way in.
            'url' => $this->url ?? url(app(PublicUrls::class)->to('/'.AccountPages::PATH.'/belepes', $customer->locale)),
        ]);
    }
}
