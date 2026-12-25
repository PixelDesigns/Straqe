<?php

declare(strict_types=1);

namespace App\Rendering\Consent;

use Illuminate\Http\Response;

/**
 * An empty page with the measuring codes only (D-146). The page of an order
 * has a secret address and the customer's data on it, so no code of others
 * runs there: it opens this one unseen, and hands over what was bought.
 */
final readonly class MeasureController
{
    public const string PATH = 'cms-meres';

    public function __invoke(Tracking $tracking): Response
    {
        abort_unless($tracking->measures(), 404);

        return response()->view('rendering.measure', ['tracking' => $tracking])
            ->header('Cache-Control', 'no-cache, private')
            ->header('X-Robots-Tag', 'noindex');
    }
}
