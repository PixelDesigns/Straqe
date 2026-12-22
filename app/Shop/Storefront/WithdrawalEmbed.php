<?php

declare(strict_types=1);

namespace App\Shop\Storefront;

use App\Content\Embeds\EmbedResult;
use App\Content\Embeds\EmbedSource;
use Illuminate\Http\Request;

/** The link to the withdrawal page for the footer, in the words of the law. */
final readonly class WithdrawalEmbed implements EmbedSource
{
    public const string KIND = 'withdrawal';

    public function __construct(private WithdrawalPage $page) {}

    public function options(): array
    {
        return [['id' => CartEmbed::ID, 'name' => (string) __('shop_public.withdrawal.link')]];
    }

    public function render(string $id): string
    {
        return $this->page->link();
    }

    public function submit(string $id, Request $request): EmbedResult
    {
        return new EmbedResult(false, status: 404);
    }
}
