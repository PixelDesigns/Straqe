<?php

declare(strict_types=1);

namespace App\Core\Leads;

use App\Core\Settings\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Where a lead came from (D-123): what the visitor's browser kept of the
 * visit (only with marketing consent, rendering/partials/lead-source), sent
 * along with a form or an order, sorted into a channel here.
 */
final readonly class LeadSources
{
    public const string SETTING = 'leads.enabled';

    public const array CHANNELS = ['paid', 'organic', 'social', 'ai', 'email', 'referral', 'campaign', 'direct'];

    /** The field the forms send it in. */
    public const string FIELD = 'cms_lead';

    private const array SEARCH = ['google', 'bing', 'duckduckgo', 'yahoo', 'ecosia', 'yandex', 'baidu', 'startpage', 'qwant', 'brave'];

    private const array AI = ['chatgpt.com' => 'chatgpt', 'chat.openai.com' => 'chatgpt', 'perplexity.ai' => 'perplexity', 'claude.ai' => 'claude', 'gemini.google.com' => 'gemini', 'copilot.microsoft.com' => 'copilot', 'you.com' => 'you', 'phind.com' => 'phind'];

    private const array SOCIAL = ['facebook', 'instagram', 'linkedin', 'lnkd', 'tiktok', 'youtube', 'pinterest', 'x', 'twitter', 't', 'reddit', 'threads'];

    private const array PAID_MEDIUMS = ['cpc', 'ppc', 'paid', 'paidsearch', 'paid_search', 'paidsocial', 'paid_social', 'paid-social', 'display', 'cpm', 'banner', 'ads'];

    public function __construct(private Settings $settings) {}

    public function enabled(): bool
    {
        return $this->settings->get(self::SETTING) === true;
    }

    /** What the browser sent with a form or an order, kept with it. */
    public function record(Request $request, string $subjectType, string $subjectId, ?int $value = null, ?string $currency = null): void
    {
        $raw = $request->input(self::FIELD);

        if (! $this->enabled() || ! is_string($raw) || strlen($raw) > 4000) {
            return;
        }

        $data = json_decode($raw, true);

        if (! is_array($data)) {
            return;
        }

        DB::table('lead_sources')->insertOrIgnore([
            ...self::classify($data),
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'value' => $value,
            'currency' => $currency,
            'created_at' => now(),
        ]);
    }

    /**
     * The channel and the cleaned values of a visit.
     *
     * @param  array<mixed>  $data  utm_source …, gclid, click (fbclid, msclkid …), referrer (a host), landing (a path)
     * @return array{channel: string, source: string|null, medium: string|null, campaign: string|null, content: string|null, term: string|null, gclid: string|null, landing_page: string|null}
     */
    public static function classify(array $data): array
    {
        $text = fn (string $key, int $max): ?string => is_string($data[$key] ?? null) && trim($data[$key]) !== '' ? mb_substr(trim((string) preg_replace('/[\x00-\x1f]/u', '', $data[$key])), 0, $max) : null;
        $source = ($value = $text('utm_source', 100)) === null ? null : mb_strtolower($value);
        $medium = ($value = $text('utm_medium', 100)) === null ? null : mb_strtolower($value);
        $gclid = $text('gclid', 200);
        $gclid = $gclid !== null && preg_match('/^[A-Za-z0-9_-]+$/', $gclid) === 1 ? $gclid : null;
        $click = is_string($data['click'] ?? null) ? $data['click'] : '';
        $referrer = ($value = $text('referrer', 200)) === null ? null : mb_strtolower((string) preg_replace('/^www\./', '', $value));
        $landing = $text('landing', 500);
        $landing = $landing !== null && str_starts_with($landing, '/') && ! str_starts_with($landing, '//') ? $landing : null;

        [$channel, $guessed] = match (true) {
            $gclid !== null => ['paid', 'google'],
            $click === 'msclkid' => ['paid', 'bing'],
            $click === 'ttclid' => ['paid', 'tiktok'],
            $medium !== null && in_array($medium, self::PAID_MEDIUMS, true) => ['paid', null],
            $medium !== null && in_array($medium, ['email', 'e-mail', 'newsletter', 'hirlevel'], true) => ['email', null],
            $medium !== null && in_array($medium, ['social', 'social-network', 'social_media', 'sm'], true) => ['social', null],
            $medium === 'organic' => ['organic', null],
            $medium === 'referral' => ['referral', null],
            $source !== null => ['campaign', null],
            $click === 'fbclid' => ['social', 'facebook'],
            $referrer === null => ['direct', null],
            default => self::fromReferrer($referrer),
        };

        return [
            'channel' => $channel,
            'source' => $source ?? $guessed,
            'medium' => $medium ?? ($gclid !== null || in_array($click, ['msclkid', 'ttclid'], true) ? 'cpc' : null),
            'campaign' => $text('utm_campaign', 150),
            'content' => $text('utm_content', 150),
            'term' => $text('utm_term', 150),
            'gclid' => $gclid,
            'landing_page' => $landing,
        ];
    }

    /** @return array{string, string} the channel and the source of a site that sent the visitor */
    private static function fromReferrer(string $host): array
    {
        foreach (self::AI as $site => $name) {
            if ($host === $site || str_ends_with($host, ".{$site}")) {
                return ['ai', $name];
            }
        }

        $parts = explode('.', $host);
        $name = count($parts) > 1 ? $parts[count($parts) - 2] : $host;
        // google.co.uk, bing.com, m.facebook.com …
        $name = in_array($name, ['co', 'com'], true) && count($parts) > 2 ? $parts[count($parts) - 3] : $name;

        return match (true) {
            in_array($name, self::SEARCH, true) => ['organic', $name],
            in_array($name, self::SOCIAL, true) => ['social', match ($name) {
                't', 'x' => 'twitter', 'lnkd' => 'linkedin', default => $name
            }],
            default => ['referral', mb_substr($host, 0, 100)],
        };
    }

    /** @return array<string, mixed>|null where one came from */
    public function of(string $subjectType, string $subjectId): ?array
    {
        $row = DB::table('lead_sources')->where('subject_type', $subjectType)->where('subject_id', $subjectId)->first();

        return $row === null ? null : (array) $row;
    }

    /** For the privacy tools: everything kept of it, in one text; empty without any. */
    public function text(string $subjectType, string $subjectId): string
    {
        $kept = array_diff_key($this->of($subjectType, $subjectId) ?? [], array_flip(['id', 'subject_type', 'subject_id', 'value', 'currency', 'created_at']));

        return implode(', ', array_map(fn (string $key, mixed $value): string => $key.': '.(is_scalar($value) ? (string) $value : ''), array_keys(array_filter($kept)), array_filter($kept)));
    }

    /**
     * With its subject: a submission deleted, an order anonymized.
     *
     * @param  list<string>  $subjectIds
     */
    public function forget(string $subjectType, array $subjectIds): void
    {
        foreach (array_chunk($subjectIds, 500) as $chunk) {
            DB::table('lead_sources')->where('subject_type', $subjectType)->whereIn('subject_id', $chunk)->delete();
        }
    }
}
