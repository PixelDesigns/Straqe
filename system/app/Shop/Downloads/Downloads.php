<?php

declare(strict_types=1);

namespace App\Shop\Downloads;

use App\Content\Fields\MediaLibrary;
use App\Content\PublicUrls;
use App\Core\Http\SiteUrl;
use App\Core\Models\User;
use App\Shop\Mail\OrderMail;
use App\Shop\Orders\Order;
use App\Shop\Orders\OrderChanged;
use App\Shop\Orders\OrderLine;
use App\Shop\Orders\OrderService;
use App\Shop\ShopSettings;
use App\Shop\Storefront\ShopPages;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/**
 * The files of the products to download (M15.9, D-118). Paid: every file
 * of the order gets a secret link that works for some days and some times;
 * the file itself is a protected one of the media library, never public.
 */
final readonly class Downloads
{
    public function __construct(private MediaLibrary $media, private ShopSettings $shop, private OrderService $orders, private PublicUrls $urls) {}

    public function changed(OrderChanged $event): void
    {
        if ($event->what === 'payment' && $event->order->payment_status === 'paid') {
            $this->grant($event->order);
        }
    }

    /** The links of a paid order, once; the customer gets them by e-mail too. */
    public function grant(Order $order): int
    {
        if (Download::query()->where('order_id', $order->id)->exists()) {
            return 0;
        }

        $defaults = $this->shop->downloads();
        $rows = [];

        foreach ($order->lines()->with('variantModel.product')->where('product_kind', 'download')->get() as $line) {
            /** @var OrderLine $line */
            $product = $line->variantModel?->product;

            foreach ($product->downloads ?? [] as $file) {
                $found = $this->media->privateFile($file['media']);

                if ($found !== null) {
                    $rows[$file['media']] = [
                        'order_id' => $order->id, 'media_id' => $file['media'], 'name' => mb_substr($found['name'], 0, 200), 'token' => Str::random(40),
                        'max_count' => $product->download_count ?? $defaults['count'],
                        'expires_at' => now()->addDays($product->download_days ?? $defaults['days']),
                    ];
                }
            }
        }

        foreach ($rows as $row) {
            (new Download)->forceFill($row)->save();
        }

        if ($rows !== [] && $order->email !== '') {
            Mail::to($order->email)->locale($order->locale)->queue(new OrderMail($order->id, 'downloads'));
        }

        return count($rows);
    }

    /** @return list<array{name: string, url: string, usable: bool, count: int, max_count: int, expires_at: string}> */
    public function links(Order $order): array
    {
        return array_values(Download::query()->where('order_id', $order->id)->orderBy('name')->get()->map(fn (Download $download): array => [
            'name' => $download->name,
            'url' => SiteUrl::to($this->urls->to('/'.ShopPages::DOWNLOAD.'/'.$download->token, $order->locale)),
            'usable' => $download->isUsable(),
            'count' => $download->count,
            'max_count' => $download->max_count,
            'expires_at' => $download->expires_at->toIso8601String(),
        ])->all());
    }

    /** The file, counted; null when the link is wrong, used up or old. */
    public function serve(string $token, Request $request): ?BinaryFileResponse
    {
        if (preg_match('/^[A-Za-z0-9]{40}$/', $token) !== 1) {
            return null;
        }

        $download = Download::query()->where('token', $token)->first();
        $file = $download === null ? null : $this->media->privateFile($download->media_id);

        // Given back the money: the links of the letter end too.
        if ($download === null || $file === null || ! $download->isUsable() || ! Order::query()->whereKey($download->order_id)->where('payment_status', 'paid')->exists()) {
            return null;
        }

        // A player or a download manager asks for the rest in pieces: only the start counts.
        if (preg_match('/^bytes=(?!0-)/', (string) $request->headers->get('Range')) !== 1) {
            $counted = DB::table('shop_downloads')->where('id', $download->id)->where('count', '<', $download->max_count)->increment('count');

            if ($counted === 0) {
                return null;
            }
        }

        $response = new BinaryFileResponse($file['path'], 200, ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex'], false);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $download->name, Str::ascii($download->name) ?: 'download');

        return $response;
    }

    /** Again for the days and times of the shop: the customer asked, or the file changed. */
    public function renew(Order $order, User $user): void
    {
        $defaults = $this->shop->downloads();
        foreach (Download::query()->where('order_id', $order->id)->get() as $download) {
            $download->forceFill(['count' => 0, 'expires_at' => now()->addDays($defaults['days']), 'max_count' => max($download->max_count, $defaults['count'])])->save();
        }
        $this->orders->note($order, 'downloads', '', $user);
    }
}
