<?php

declare(strict_types=1);

namespace App\Shop\Mail;

use App\Content\PublicUrls;
use App\Core\Http\SiteUrl;
use App\Core\Mail\QueuedMail;
use App\Shop\Customers\Customer;
use App\Shop\Storefront\AccountPages;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To a customer: confirm the address ("verify"), a new password ("reset"), that there is an account already ("exists"), or that the unused one will be deleted ("inactive"). */
class CustomerMail extends QueuedMail
{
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
            // Not "url": the letter's own property of that name would hide it.
            'link' => $this->url ?? SiteUrl::to(app(PublicUrls::class)->to('/'.AccountPages::PATH.'/belepes', $customer->locale)),
        ]);
    }
}
