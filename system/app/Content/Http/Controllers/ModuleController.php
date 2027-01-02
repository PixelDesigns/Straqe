<?php

declare(strict_types=1);

namespace App\Content\Http\Controllers;

use App\Content\Models\Entry;
use App\Content\Schema\ContentType;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\User;
use App\Core\Modules\ModuleOffers;
use App\Core\Modules\Modules;
use App\Core\Modules\ModuleState;
use App\Core\System\Value;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * System → Modules: built-in modules and the content types of the site.
 * Here and not in the core, because the types belong to the content layer.
 * Access is checked by the "can" middleware of the routes.
 */
class ModuleController
{
    public function __construct(private readonly Modules $modules, private readonly ModuleState $state) {}

    public function index(SchemaRepository $schema): Response
    {
        $counts = Entry::query()->toBase()->groupBy('type')->selectRaw('type, count(*) as aggregate')->pluck('aggregate', 'type');

        return Inertia::render('system/Modules', [
            'modules' => array_map(fn (string $key, array $module): array => [
                'key' => $key,
                'group' => $module['group'],
                'name' => __("modules.{$key}.name"),
                'description' => __("modules.{$key}.description"),
                'enabled' => $this->modules->isEnabled($key),
                'requires' => array_map(fn (string $other): string => __("modules.{$other}.name"), $module['requires']),
                'dependents' => array_map(fn (string $other): string => __("modules.{$other}.name"), $this->modules->dependents($key)),
            ], array_keys($this->modules->all()), $this->modules->all()),
            'groups' => Modules::GROUPS,
            'types' => array_values(array_map(fn (ContentType $type): array => [
                'key' => $type->key,
                'name' => $type->plural,
                'icon' => $type->icon,
                'enabled' => $this->state->isTypeEnabled($type->key),
                'entries' => Value::int($counts[$type->key] ?? 0),
            ], array_filter($schema->all()->types, fn (ContentType $type): bool => $schema->origin($type->key) === 'site'))),
        ]);
    }

    public function update(Request $request, string $module): RedirectResponse
    {
        abort_unless(isset($this->modules->all()[$module]), 404);
        $this->modules->set($module, $request->boolean('enabled'), $this->user($request));

        return $this->done();
    }

    /** The dashboard does not offer it any more. */
    public function hideOffer(ModuleOffers $offers, string $module): RedirectResponse
    {
        abort_unless(isset($this->modules->all()[$module]), 404);
        $offers->hide($module);

        return back();
    }

    public function updateType(Request $request, SchemaRepository $schema, string $type): RedirectResponse
    {
        abort_unless(isset($schema->all()->types[$type]) && $schema->origin($type) === 'site', 404);
        $this->modules->setType($type, $request->boolean('enabled'), $this->user($request));

        return $this->done();
    }

    private function done(): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __('modules.saved')]);

        return back();
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
