<?php

declare(strict_types=1);

namespace App\Builder\Design;

use App\Builder\Models\StyleClass;
use App\Builder\Styles\StyleValue;
use App\Core\System\Value;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The global classes: saved together with a page in the builder, or on the Design page. */
final readonly class StyleClasses
{
    public function __construct(private DesignSystem $design) {}

    /** @return list<array{id: string, name: string, style: object, css: string|null}> */
    public function all(): array
    {
        return array_values(StyleClass::query()->orderBy('sort_order')->orderBy('name')->get()
            ->map(fn (StyleClass $class): array => $class->toBuilder())
            ->all());
    }

    /** @return array<string, string> name by id, for the renderer */
    public function names(): array
    {
        /** @var array<string, string> */
        return StyleClass::query()->pluck('name', 'id')->all();
    }

    /**
     * Creates or updates the given classes. An id that does not exist yet is
     * created with that id, so the elements of the builder can point to it.
     *
     * @param  array<mixed>  $classes
     *
     * @throws ValidationException
     */
    public function save(array $classes): void
    {
        /** @var list<string> $problems */
        $problems = [];
        $clean = [];

        foreach (array_values(array_filter($classes, is_array(...))) as $class) {
            $id = is_string($class['id'] ?? null) ? strtolower($class['id']) : '';
            $name = is_string($class['name'] ?? null) ? trim($class['name']) : '';
            $css = is_string($class['css'] ?? null) && trim($class['css']) !== '' ? $class['css'] : null;

            if (preg_match('/^[0-9a-hjkmnp-tv-z]{26}$/', $id) !== 1 || preg_match(DesignCompiler::CLASS_NAME, $name) !== 1) {
                $problems[] = (string) __('builder.design.bad_class', ['name' => mb_substr($name, 0, 60)]);

                continue;
            }

            if ($css !== null && ! StyleValue::isSafeCss($css)) {
                $problems[] = (string) __('builder.errors.bad_css', ['element' => ".c-{$name}"]);

                continue;
            }

            $style = $this->design->style(is_array($class['style'] ?? null) ? $class['style'] : [], ".c-{$name}", $problems);
            $clean[] = compact('id', 'name', 'style', 'css');
        }

        $names = array_column($clean, 'name');
        $taken = StyleClass::query()->whereIn('name', $names)->whereNotIn('id', array_column($clean, 'id'))->pluck('name')->all();

        foreach (array_unique([...Value::strings($taken), ...array_diff_assoc($names, array_unique($names))]) as $name) {
            $problems[] = (string) __('builder.design.class_taken', ['name' => $name]);
        }

        if ($problems !== []) {
            throw ValidationException::withMessages(['classes' => array_values(array_unique($problems))]);
        }

        DB::transaction(function () use ($clean): void {
            foreach ($clean as $class) {
                $model = StyleClass::query()->find($class['id']) ?? new StyleClass;
                $model->forceFill([...$class, 'style' => (object) $class['style']])->save();
            }
        });
    }

    /**
     * How many entries use each class, by id.
     *
     * @return array<string, int>
     */
    public function usage(): array
    {
        $counts = [];

        foreach (Value::strings(StyleClass::query()->pluck('id')->all()) as $id) {
            $counts[$id] = DB::table('entries')->where('blocks', 'like', '%"'.$id.'"%')->count();
        }

        return $counts;
    }

    public function delete(StyleClass $class): void
    {
        $class->delete();
    }
}
