<?php

declare(strict_types=1);

namespace App\Rendering\Redirects;

use App\Content\Events\EntryExpired;
use App\Content\Events\ListPrefixChanged;
use App\Content\Models\Entry;
use App\Content\PublicUrls;

/**
 * The redirects the system makes, without an author: the old address of an
 * expired entry leads where the editor said (M13.1), and the old address of
 * a list with a new address part leads to the new one (M13.3). Being the
 * system's, they go again when the address is used once more; a rule of
 * someone's own is never touched.
 */
final readonly class SystemRedirects
{
    public function __construct(private PublicUrls $urls, private NotFoundLog $notFound) {}

    public function expired(EntryExpired $event): void
    {
        if ($event->path === '/' || Redirect::query()->where('source', $event->path)->exists()) {
            return;
        }

        $rule = new Redirect(['source' => $event->path, 'prefix' => false, 'target' => $event->target, 'status' => 301]);
        $rule->save();
        $this->notFound->forget($event->path);
    }

    /**
     * A list's new address part (M13.3): everything below the old one leads
     * below the new one. Going back, the rule made for it goes away, and the
     * rules that led to the old one lead to the new one.
     */
    public function listMoved(ListPrefixChanged $event): void
    {
        Redirect::query()->where('source', $event->to)->whereNull('created_by')->delete();
        Redirect::query()->whereNull('created_by')->where('prefix', true)->where('target', $event->from)->update(['target' => $event->to]);

        if ($event->from !== '/' && ! Redirect::query()->where('source', $event->from)->exists()) {
            (new Redirect(['source' => $event->from, 'prefix' => true, 'target' => $event->to, 'status' => 301]))->save();
        }
    }

    public function released(Entry $entry): void
    {
        if (! $entry->wasChanged('status') || ! $entry->status->isReleased()) {
            return;
        }

        $path = $this->urls->entry($entry);

        if ($path !== null) {
            Redirect::query()->where('source', $path)->whereNull('created_by')->delete();
        }
    }
}
