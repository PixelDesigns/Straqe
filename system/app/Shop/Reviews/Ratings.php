<?php

declare(strict_types=1);

namespace App\Shop\Reviews;

use App\Core\System\Value;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\DB;

/** How many reviews the products have and their average: asked once for a whole list. */
#[Singleton]
final class Ratings
{
    /** @var array<string, array{count: int, average: float}|null> by the group of the product */
    private array $known = [];

    public function __construct(private readonly ReviewSettings $settings) {}

    /** @param list<string> $groups */
    public function prepare(array $groups): void
    {
        $missing = array_values(array_diff($groups, array_keys($this->known)));

        if ($missing === [] || ! $this->settings->isEnabled()) {
            return;
        }

        $this->known += array_fill_keys($missing, null);

        foreach (DB::table('shop_reviews')->whereIn('product_group', $missing)->where('status', Review::APPROVED)->groupBy('product_group')->selectRaw('product_group, count(*) as reviews, avg(rating) as average')->get() as $row) {
            $this->known[Value::string($row->product_group)] = ['count' => Value::int($row->reviews), 'average' => round(Value::float($row->average), 1)];
        }
    }

    /** @return array{count: int, average: float}|null null: nobody said anything yet */
    public function of(string $group): ?array
    {
        $this->prepare([$group]);

        return $this->known[$group] ?? null;
    }

    public function forget(): void
    {
        $this->known = [];
    }
}
