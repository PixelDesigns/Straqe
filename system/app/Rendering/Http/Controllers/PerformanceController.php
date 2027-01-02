<?php

declare(strict_types=1);

namespace App\Rendering\Http\Controllers;

use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\PublicUrls;
use App\Content\Schema\ContentType;
use App\Content\Schema\SchemaRepository;
use App\Core\System\Value;
use App\Rendering\Performance\MeasureToken;
use App\Rendering\Performance\PerformanceCheck;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Eszközök → Teljesítmény (D-124). The browser of the admin measures the
 * page in a frame, like a visitor's; the server only says what making it
 * cost, and keeps the results to compare with.
 */
final class PerformanceController
{
    public function show(SchemaRepository $schema, PublicUrls $urls): Response
    {
        $types = array_keys(array_filter($schema->get()->types, fn (ContentType $type): bool => $type->public));
        $pages = Entry::query()->whereIn('type', $types)->where('status', EntryStatus::Published)->open()
            ->orderByRaw("type = 'page' desc")->orderByDesc('updated_at')->limit(200)->get();

        return Inertia::render('system/Performance', [
            'pages' => $pages->map(fn (Entry $entry): array => ['title' => $entry->title, 'path' => (string) $urls->entry($entry)])
                ->filter(fn (array $page): bool => str_starts_with($page['path'], '/'))->unique('path')->values(),
            'checks' => PerformanceCheck::query()->latest('created_at')->latest('id')->limit(100)->get()
                ->map(fn (PerformanceCheck $check): array => [
                    'id' => $check->id,
                    'path' => $check->path,
                    'device' => $check->device,
                    'score' => $check->score,
                    'measurement' => $check->measurement,
                    'created_at' => $check->created_at->toIso8601String(),
                ]),
        ]);
    }

    /** The address that says what the page cost, uncached. */
    public function address(Request $request): JsonResponse
    {
        $path = $this->path($request);

        return response()->json(['url' => $path.'?'.http_build_query([MeasureToken::QUERY => MeasureToken::make($path)])]);
    }

    public function store(Request $request): JsonResponse
    {
        $path = $this->path($request);
        $number = ['required', 'numeric', 'min:0', 'max:1000000000'];
        /** @var array{device: string, score: int|string, measurement: array<string, mixed>} $input */
        $input = $request->validate([
            'device' => ['required', Rule::in(PerformanceCheck::DEVICES)],
            'score' => ['required', 'integer', 'between:0,100'],
            'measurement' => ['required', 'array:lcp,cls,ttfb,requests,weight,types,hosts,oversized,unsized,lazy_lcp,server'],
            'measurement.lcp' => ['present', 'nullable', 'numeric', 'min:0', 'max:1000000'],
            'measurement.cls' => ['present', 'nullable', 'numeric', 'min:0', 'max:1000'],
            'measurement.ttfb' => $number,
            'measurement.requests' => ['required', 'integer', 'min:0', 'max:100000'],
            'measurement.weight' => $number,
            'measurement.types' => ['present', 'array:image,script,style,font,other'],
            'measurement.types.*' => $number,
            'measurement.hosts' => ['present', 'list', 'max:50'],
            'measurement.hosts.*' => ['string', 'max:255'],
            'measurement.oversized' => ['present', 'list', 'max:50'],
            'measurement.oversized.*' => ['array:url,natural,needed,wasted'],
            'measurement.oversized.*.url' => ['required', 'string', 'max:1000'],
            'measurement.oversized.*.natural' => $number,
            'measurement.oversized.*.needed' => $number,
            'measurement.oversized.*.wasted' => $number,
            'measurement.unsized' => ['present', 'list', 'max:50'],
            'measurement.unsized.*' => ['string', 'max:1000'],
            'measurement.lazy_lcp' => ['present', 'nullable', 'string', 'max:1000'],
            'measurement.server' => ['present', 'nullable', 'array:ms,queries,repeated,query_ms,memory_mb'],
            'measurement.server.*' => $number,
        ]);
        $check = PerformanceCheck::query()->create([
            'path' => $path, 'device' => $input['device'], 'score' => (int) $input['score'], 'measurement' => $input['measurement'], 'user_id' => $request->user()?->id, 'created_at' => now(),
        ]);
        $same = PerformanceCheck::query()->where('path', $path)->where('device', $check->device);
        $kept = (clone $same)->latest('created_at')->latest('id')->limit(PerformanceCheck::KEPT)->pluck('id');
        $same->whereKeyNot($kept)->delete();

        return response()->json(['id' => $check->id, 'created_at' => $check->created_at->toIso8601String()]);
    }

    /** An address of the public site: not of another one, nor of the admin. */
    private function path(Request $request): string
    {
        $request->validate(['path' => ['required', 'string', 'max:300', 'regex:~^/(?!/)[^\s?#\\\\]*$~', function (string $attribute, mixed $value, Closure $fail): void {
            $first = explode('/', trim(Value::string($value), '/'))[0];

            if (in_array($first, [trim(config()->string('cms.admin_path'), '/'), 'install'], true)) {
                $fail((string) __('system.performance_not_public'));
            }
        }]]);

        return '/'.trim($request->string('path')->toString(), '/');
    }
}
