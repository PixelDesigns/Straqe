<?php

declare(strict_types=1);

namespace App\Rendering\Http\Controllers;

use App\Core\Activity\ActivityLogger;
use App\Rendering\Cache\PageCache;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** System → Cache: how many pages are stored, and emptying it by hand. */
final readonly class CacheController
{
    public function show(PageCache $cache): Response
    {
        return Inertia::render('system/Cache', ['pages' => $cache->count()]);
    }

    public function clear(PageCache $cache, ActivityLogger $log): RedirectResponse
    {
        $cache->clear();
        $log->log('system.cache_cleared');
        Inertia::flash('toast', ['type' => 'success', 'message' => __('public.cache_cleared')]);

        return back();
    }
}
