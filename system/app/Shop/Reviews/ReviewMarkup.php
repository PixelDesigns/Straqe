<?php

declare(strict_types=1);

namespace App\Shop\Reviews;

use App\Content\Embeds\EmbedResult;
use App\Content\PublicUrls;
use App\Core\Settings\SiteTime;
use Carbon\CarbonImmutable;

/** How the reviews look: the stars beside the price, the list under the product, the form. */
final readonly class ReviewMarkup
{
    public const string ANCHOR = 'ertekelesek';

    /** The newest ones go into the page; the average is that of all. */
    private const int SHOWN = 100;

    private const string STAR = '<path d="M12 2.6l2.9 5.9 6.5.9-4.7 4.6 1.1 6.5L12 17.4l-5.8 3.1 1.1-6.5L2.6 9.4l6.5-.9z"/>';

    public function __construct(private ReviewSettings $settings, private Ratings $ratings, private PublicUrls $urls, private SiteTime $time) {}

    /** "4,7 (12)" with its stars, beside the name or the price; a link to the reviews on the product's own page. */
    public function summary(string $group, bool $link): string
    {
        $rating = $this->ratings->of($group);

        if ($rating === null) {
            return '';
        }

        $inside = self::stars($rating['average']).'<span class="b-rating-count" aria-hidden="true">'.self::number($rating['average']).' ('.$rating['count'].')</span>'
            .'<span class="b-review-sr">'.self::e((string) trans_choice('shop_public.reviews.summary', $rating['count'], ['average' => self::number($rating['average']), 'count' => $rating['count']])).'</span>';

        return $link ? '<a class="b-product-stars" href="#'.self::ANCHOR.'">'.$inside.'</a>' : '<span class="b-product-stars">'.$inside.'</span>';
    }

    /**
     * Everything under the product.
     *
     * @param  string  $action  where the form goes
     * @param  string  $embed  the value of "_embed"
     */
    public function section(string $group, ?EmbedResult $state, string $action, string $embed): string
    {
        $reviews = Review::query()->with('photos')->where('product_group', $group)->where('status', Review::APPROVED)->orderByDesc('approved_at')->orderByDesc('id')->limit(self::SHOWN)->get();
        $rows = $reviews->map(fn (Review $review): array => [
            'name' => $review->name, 'rating' => $review->rating, 'body' => (string) $review->body, 'reply' => (string) $review->reply, 'verified' => $review->verified, 'at' => $review->created_at, 'locale' => $review->locale,
            'photos' => array_values($review->photos->map(fn (ReviewPhoto $photo): array => ['url' => $this->photo($photo), 'small' => $this->photo($photo, small: true)])->all()),
        ])->values()->all();

        /** @var list<array{name: string, rating: int, body: string, reply: string, verified: bool, at: CarbonImmutable, locale: string, photos: list<array{url: string, small: string}>}> $rows */
        return $this->draw($rows, $this->ratings->of($group), $this->settings->everyone()
            ? $this->write($state, $action, $embed)
            : '<p class="b-review-note">'.self::e(__('shop_public.reviews.buyers_only')).'</p>');
    }

    /** For the builder's canvas. */
    public function sample(): string
    {
        $row = fn (string $key, int $rating, bool $verified): array => ['name' => (string) __("shop_public.reviews.sample.{$key}_name"), 'rating' => $rating, 'body' => (string) __("shop_public.reviews.sample.{$key}"), 'reply' => '', 'verified' => $verified, 'at' => CarbonImmutable::parse('2026-03-14 10:00'), 'locale' => '', 'photos' => []];

        return $this->draw([$row('first', 5, true), $row('second', 4, false)], ['count' => 2, 'average' => 4.5], '');
    }

    /**
     * @param  list<array{name: string, rating: int, body: string, reply: string, verified: bool, at: CarbonImmutable, locale: string, photos: list<array{url: string, small: string}>}>  $rows
     * @param  array{count: int, average: float}|null  $rating
     */
    private function draw(array $rows, ?array $rating, string $form): string
    {
        $html = '<div class="b-reviews" id="'.self::ANCHOR.'" data-cms-reviews><h2>'.self::e(__('shop_public.reviews.title')).'</h2>';

        if ($rating === null) {
            return $html.'<p>'.self::e(__('shop_public.reviews.none')).'</p>'.$form.'</div>';
        }

        $per = array_count_values(array_column($rows, 'rating'));
        $html .= '<div class="b-review-head"><p class="b-review-average"><strong>'.self::number($rating['average']).'</strong>'.self::stars($rating['average']).'<span>'.self::e((string) trans_choice('shop_public.reviews.count', $rating['count'], ['count' => $rating['count']])).'</span></p><ul class="b-review-bars" role="list">';

        foreach ([5, 4, 3, 2, 1] as $stars) {
            $part = (int) round(100 * ($per[$stars] ?? 0) / max(1, count($rows)));
            $html .= '<li><span>'.self::e(__('shop_public.reviews.stars', ['count' => $stars])).'</span><span class="b-review-bar" aria-hidden="true"><i style="width:'.$part.'%"></i></span><span>'.($per[$stars] ?? 0).'</span></li>';
        }

        $html .= '</ul></div>';

        // Only what could change the list is offered; the script (reviews.js) shows them.
        if (count($rows) > 1) {
            $filter = fn (string $name, bool $useful): string => $useful ? '<label><input type="checkbox" data-filter="'.$name.'"> '.self::e(__("shop_public.reviews.filter.{$name}")).'</label>' : '';
            $some = fn (int $count): bool => $count > 0 && $count < count($rows);
            $html .= '<div class="b-review-tools" data-tools hidden>'
                .$filter('photos', $some(count(array_filter($rows, fn (array $row): bool => $row['photos'] !== []))))
                .$filter('verified', $some(count(array_filter($rows, fn (array $row): bool => $row['verified']))))
                .'<label>'.self::e(__('shop_public.reviews.sort')).' <select class="b-form-input" data-sort>'.implode('', array_map(fn (string $key): string => '<option value="'.$key.'">'.self::e(__("shop_public.reviews.orders.{$key}")).'</option>', ['new', 'high', 'low'])).'</select></label></div>';
        }

        $html .= '<ol class="b-review-list" role="list">'.implode('', array_map($this->one(...), $rows)).'</ol><p role="status" class="b-review-sr" data-status></p>'
            .'<button type="button" class="b-button" data-more hidden>'.self::e(__('shop_public.reviews.more')).'</button>'
            // Where the reviews come from has to be said (Fttv., Omnibus directive).
            .'<p class="b-review-note">'.self::e(__('shop_public.reviews.about')).'</p>';

        return $html.$form.'</div>';
    }

    /** @param array{name: string, rating: int, body: string, reply: string, verified: bool, at: CarbonImmutable, locale: string, photos: list<array{url: string, small: string}>} $row */
    private function one(array $row): string
    {
        $day = substr($this->time->toInput($row['at']), 0, 10);
        $photos = implode('', array_map(fn (array $photo, int $index): string => '<li><a href="'.self::e($photo['url']).'"><img src="'.self::e($photo['small']).'" alt="'.self::e(__('shop_public.reviews.photo', ['name' => $row['name'], 'number' => $index + 1])).'" width="96" height="96" loading="lazy" decoding="async"></a></li>', $row['photos'], array_keys($row['photos'])));

        return '<li class="b-review" data-rating="'.$row['rating'].'"'.($row['photos'] === [] ? '' : ' data-photos').($row['verified'] ? ' data-verified' : '').'><p class="b-review-meta">'.self::stars($row['rating'])
            .'<span class="b-review-sr">'.self::e(__('shop_public.reviews.stars', ['count' => $row['rating']])).'</span><strong>'.self::e($row['name']).'</strong>'
            .($row['verified'] ? '<span class="b-review-verified">'.self::e(__('shop_public.reviews.verified')).'</span>' : '')
            .'<time datetime="'.$day.'">'.self::e(CarbonImmutable::parse($day)->isoFormat('LL')).'</time></p>'
            .($row['body'] === '' ? '' : '<div class="b-review-body"'.($row['locale'] === '' || $row['locale'] === app()->getLocale() ? '' : ' lang="'.self::e($row['locale']).'"').'>'.self::paragraphs($row['body']).'</div>')
            .($photos === '' ? '' : '<ul class="b-review-photos" role="list">'.$photos.'</ul>')
            .($row['reply'] === '' ? '' : '<div class="b-review-reply"><p><strong>'.self::e(__('shop_public.reviews.reply')).'</strong></p>'.self::paragraphs($row['reply']).'</div>').'</li>';
    }

    private function write(?EmbedResult $state, string $action, string $embed): string
    {
        if ($state !== null && $state->ok) {
            return '<p class="b-review-thanks" role="status" id="ertekeles-urlap">'.self::e($state->message !== '' ? $state->message : __('shop_public.reviews.thanks')).'</p>';
        }

        return '<details class="b-review-write" id="ertekeles-urlap"'.($state === null ? '' : ' open').'><summary class="b-button">'.self::e(__('shop_public.reviews.write')).'</summary>'
            .$this->form($state, $action.'#ertekeles-urlap', ['_embed' => $embed], 'termek').'</details>';
    }

    /**
     * @param  array<string, string>  $hidden
     * @param  string  $id  tells the fields of more forms on a page apart
     */
    public function form(?EmbedResult $state, string $action, array $hidden, string $id): string
    {
        $errors = $state->errors ?? [];
        $old = $state->old ?? [];
        $value = fn (string $key): string => is_string($old[$key] ?? null) ? $old[$key] : '';
        $error = fn (string $key): string => isset($errors[$key]) ? '<p class="b-form-error" id="'.$id.'-'.$key.'-hiba">'.self::e($errors[$key]).'</p>' : '';
        $about = fn (string $key, string $more = ''): string => ($ids = trim((isset($errors[$key]) ? "{$id}-{$key}-hiba " : '').$more)) === '' ? '' : (isset($errors[$key]) ? ' aria-invalid="true"' : '')." aria-describedby=\"{$ids}\"";
        $stars = '';

        foreach (range(1, 5) as $number) {
            $stars .= '<label><input type="radio" name="rating" value="'.$number.'" required'.($value('rating') === (string) $number ? ' checked' : '').'>'.self::star().'<span class="b-review-sr">'.self::e(__('shop_public.reviews.stars', ['count' => $number])).'</span></label>';
        }

        $privacy = $this->urls->page('shop.privacy_page') ?? $this->urls->page('consent.privacy_page');

        return '<form class="b-review-form" method="post" action="'.self::e($action).'" enctype="multipart/form-data" data-cms-review-form data-max="'.ReviewPhotos::MAX.'">'
            .implode('', array_map(fn (string $name, string $content): string => '<input type="hidden" name="'.self::e($name).'" value="'.self::e($content).'">', array_keys($hidden), $hidden))
            .'<input type="hidden" name="_elapsed" value=""><div class="b-review-trap" aria-hidden="true"><label>'.self::e(__('forms.public.trap')).'<input type="text" name="_website" tabindex="-1" autocomplete="off"></label></div>'
            .($state !== null && ! $state->ok && $state->message !== '' ? '<p class="b-form-error" role="alert">'.self::e($state->message).'</p>' : '')
            .'<fieldset class="b-review-rate"'.$about('rating').'><legend class="b-form-label">'.self::e(__('shop_public.reviews.rating')).'</legend><div class="b-review-pick">'.$stars.'</div></fieldset>'.$error('rating')
            .'<label><span class="b-form-label">'.self::e(__('shop_public.reviews.name')).'</span><input class="b-form-input" type="text" name="name" maxlength="100" autocomplete="nickname" required value="'.self::e($value('name')).'"'.$about('name', "{$id}-name-sugo").'></label><p class="b-review-note" id="'.$id.'-name-sugo">'.self::e(__('shop_public.reviews.name_help')).'</p>'.$error('name')
            .'<label><span class="b-form-label">'.self::e(__('shop_public.reviews.body')).' <span class="b-review-optional">('.self::e(__('shop_public.checkout.optional')).')</span></span><textarea class="b-form-input" name="body" rows="4" maxlength="'.ReviewForm::MAX_BODY.'"'.$about('body').'>'.self::e($value('body')).'</textarea></label>'.$error('body')
            .($this->settings->photos() ? '<label><span class="b-form-label">'.self::e(__('shop_public.reviews.photos', ['max' => ReviewPhotos::MAX])).' <span class="b-review-optional">('.self::e(__('shop_public.checkout.optional')).')</span></span><input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple'.$about('photos').'></label>'.$error('photos') : '')
            .($privacy === null ? '' : '<p class="b-review-note"><a href="'.self::e($privacy).'">'.self::e(__('public.comments_privacy_link')).'</a></p>')
            .'<button type="submit" class="b-button">'.self::e(__('shop_public.reviews.send')).'</button></form>';
    }

    public function photo(ReviewPhoto $photo, bool $small = false): string
    {
        return $this->urls->to('/'.ReviewPages::PATH.'/'.ReviewPages::PHOTO.'/'.$photo->id.($small ? '-s' : '').'.'.$photo->extension);
    }

    public static function css(): string
    {
        return trim((string) file_get_contents(resource_path('builder/elements/product-reviews/style.css'))).trim((string) file_get_contents(resource_path('builder/elements/product-rating/style.css')));
    }

    /** Five stars, filled as far as the rating goes; what it says is in a text beside it. */
    private static function stars(float $rating): string
    {
        $five = str_repeat(self::star(), 5);

        return '<span class="b-stars" aria-hidden="true"><span>'.$five.'</span><span style="width:'.round($rating * 20, 1).'%">'.$five.'</span></span>';
    }

    private static function star(): string
    {
        return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">'.self::STAR.'</svg>';
    }

    private static function number(float $value): string
    {
        return str_replace('.', app()->getLocale() === 'en' ? '.' : ',', (string) $value);
    }

    private static function paragraphs(string $text): string
    {
        return implode('', array_map(fn (string $part): string => '<p>'.nl2br(self::e($part), false).'</p>', array_filter(preg_split('/\R{2,}/', trim($text)) ?: [])));
    }

    private static function e(mixed $text): string
    {
        return htmlspecialchars(is_string($text) ? $text : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
