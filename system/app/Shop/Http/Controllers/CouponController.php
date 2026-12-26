<?php

declare(strict_types=1);

namespace App\Shop\Http\Controllers;

use App\Content\Locales;
use App\Content\Models\Term;
use App\Core\Activity\ActivityLogger;
use App\Core\Models\User;
use App\Core\Money\Price;
use App\Core\Settings\SiteTime;
use App\Shop\Coupons\Coupon;
use App\Shop\Http\Requests\CouponRequest;
use App\Shop\ShopSettings;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Webshop → Kuponok (M15.10). */
final class CouponController
{
    public function index(ShopSettings $shop, SiteTime $time, Locales $locales): Response
    {
        $currency = $shop->currency();
        $input = fn (?\DateTimeInterface $at): ?string => $at === null ? null : $time->toInput($at);

        return Inertia::render('shop/Coupons', [
            'coupons' => Coupon::query()->orderByDesc('created_at')->get()->map(fn (Coupon $coupon): array => [
                'id' => $coupon->id,
                'code' => $coupon->code,
                'kind' => $coupon->kind,
                'percent' => $coupon->percent,
                'amount' => $coupon->amount === null ? null : Price::decimal($coupon->amount),
                'amount_text' => $coupon->amount === null ? null : Price::format($coupon->amount, $currency),
                'min_total' => $coupon->min_total === null ? null : Price::decimal($coupon->min_total),
                'max_uses' => $coupon->max_uses,
                'used' => $coupon->used,
                'once_per_email' => $coupon->once_per_email,
                'not_on_sale' => $coupon->not_on_sale,
                'categories' => $coupon->categories ?? [],
                'starts_at' => $input($coupon->starts_at),
                'ends_at' => $input($coupon->ends_at),
                'enabled' => $coupon->enabled,
                'note' => $coupon->note,
            ]),
            'categories' => $this->categories($locales->default()),
            'currency' => $currency,
        ]);
    }

    public function store(CouponRequest $request, ActivityLogger $log): RedirectResponse
    {
        $coupon = new Coupon;
        $coupon->forceFill($request->coupon())->save();
        $log->log('coupon.created', $coupon, ['name' => $coupon->code], $this->user($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('shop.coupons.saved')]);

        return back();
    }

    public function update(CouponRequest $request, Coupon $coupon, ActivityLogger $log): RedirectResponse
    {
        $coupon->forceFill($request->coupon())->save();
        $log->log('coupon.updated', $coupon, ['name' => $coupon->code], $this->user($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('shop.coupons.saved')]);

        return back();
    }

    public function destroy(CouponRequest $request, Coupon $coupon, ActivityLogger $log): RedirectResponse
    {
        // The orders keep its code.
        $coupon->delete();
        $log->log('coupon.deleted', null, ['name' => $coupon->code], $this->user($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('shop.coupons.deleted')]);

        return back();
    }

    /** @return list<array{group: string, name: string, depth: int}> the product categories, as a tree */
    private function categories(string $locale): array
    {
        $terms = Term::query()->where('taxonomy', 'product_category')->where('locale', $locale)->orderBy('sort_order')->orderBy('name')->get(['id', 'parent_id', 'translation_group', 'name']);
        $children = $terms->groupBy(fn (Term $term): string => (string) $term->parent_id);
        $list = [];
        $walk = function (string $parent, int $depth) use (&$walk, &$list, $children): void {
            foreach ($depth > 10 ? [] : $children->get($parent, []) as $term) {
                $list[] = ['group' => $term->translation_group, 'name' => $term->name, 'depth' => $depth];
                $walk($term->id, $depth + 1);
            }
        };
        $walk('', 0);

        return $list;
    }

    private function user(CouponRequest $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
