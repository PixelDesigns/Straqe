<?php

declare(strict_types=1);

namespace App\Core\Http\Controllers;

use App\Core\Install\Installation;
use App\Core\Update\Releases;
use App\Core\Update\Standalone\UpdateRunner;
use App\Core\Update\UpdateException;
use App\Core\Update\Updater;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Access is checked by the "can" middleware of the routes. */
class UpdateController
{
    public function __construct(private readonly Updater $updater, private readonly Releases $releases) {}

    public function show(): Response
    {
        $newer = $this->releases->newer();
        $checked = $this->releases->checkedAt();

        return Inertia::render('system/Update', [
            'version' => Installation::version(),
            'available' => $this->updater->isAvailable(),
            'result' => $this->updater->lastResult(),
            'newer' => $newer === null ? null : ['version' => $newer['version'], 'notes' => $newer['notes']],
            'checkedAt' => $checked === 0 ? null : date(DATE_ATOM, $checked),
            'runnerUrl' => UpdateRunner::PATH,
        ]);
    }

    /** Asks GitHub now, without waiting for the week to pass. */
    public function check(): RedirectResponse
    {
        if (! $this->releases->check()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('update.errors.check')]);
        }

        return to_route('system.update');
    }

    public function download(Request $request): JsonResponse
    {
        $request->validate(['offset' => ['required', 'integer', 'min:0']]);

        return $this->answer(fn (): array => $this->releases->fetch($request->integer('offset')));
    }

    public function upload(Request $request): JsonResponse
    {
        $request->validate(['offset' => ['required', 'integer', 'min:0']]);

        return $this->answer(fn (): array => [
            'received' => $this->updater->receive($request->integer('offset'), (string) $request->getContent()),
        ]);
    }

    public function verify(): JsonResponse
    {
        return $this->answer(fn (): array => $this->updater->verify());
    }

    public function extract(): JsonResponse
    {
        return $this->answer(fn (): array => $this->updater->extract());
    }

    public function start(Request $request): JsonResponse
    {
        return $this->answer(fn (): array => ['token' => $this->updater->start($request->user() ?? abort(401))]);
    }

    /** @param Closure(): array<string, mixed> $action */
    private function answer(Closure $action): JsonResponse
    {
        try {
            return response()->json($action());
        } catch (UpdateException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }
}
