<?php

declare(strict_types=1);

namespace App\Documents\Shop\Http;

use App\Content\Models\Entry;
use App\Core\Activity\ActivityLogger;
use App\Core\Models\User;
use App\Core\System\Value;
use App\Documents\DocumentService;
use App\Documents\Files\QrCode;
use App\Documents\Shop\Models\DocumentProduct;
use App\Documents\Shop\Notices;
use App\Documents\Shop\ProductLinks;
use App\Documents\Shop\ShopDocuments;
use App\Shop\Models\Variant;
use App\Shop\Products\ProductService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** The documents of the products, from both editors. */
final readonly class ProductLinkController
{
    public function __construct(private ProductLinks $links, private ShopDocuments $documents, private Notices $notices, private DocumentService $library, private ActivityLogger $log) {}

    public function store(Request $request, Entry $document): JsonResponse
    {
        Gate::authorize('update', $document);
        $input = $request->validate(['target' => ['required', Rule::in(DocumentProduct::TARGETS)], 'id' => ['required', 'string', 'size:26'], 'excluded' => ['boolean']]);
        $target = Value::string($input['target']);
        // The picker knows the pages, the library the product behind its translations.
        $id = $target === DocumentProduct::PRODUCT ? self::group(ProductService::TYPE, Value::string($input['id'])) : Value::string($input['id']);
        abort_unless($id !== null && $this->links->exists($target, $id), 422);
        $this->links->add(DocumentService::idOf($document), $target, $id, $target === DocumentProduct::PRODUCT && $request->boolean('excluded'));

        return response()->json($this->documents->panel($document));
    }

    public function destroy(Entry $document, DocumentProduct $link): JsonResponse
    {
        Gate::authorize('update', $document);
        abort_unless($link->document_id === DocumentService::idOf($document), 404);
        $this->links->remove($link);

        return response()->json($this->documents->panel($document));
    }

    /** Tells the customers who asked for it. */
    public function notify(Request $request, Entry $document): JsonResponse
    {
        Gate::authorize('publish', $document);
        $sent = $this->notices->send($this->library->of($document));
        /** @var User $user */
        $user = $request->user();
        $sent === 0 ?: $this->log->log('document.notified', $document, ['title' => $document->title, 'count' => $sent], $user);

        return response()->json([...$this->documents->panel($document), 'sent' => $sent]);
    }

    public function storeFor(Request $request, Entry $product): JsonResponse
    {
        $this->authorizeProduct($product);
        $input = $request->validate(['id' => ['required', 'string', 'size:26'], 'excluded' => ['boolean']]);
        $id = self::group(DocumentService::TYPE, Value::string($input['id']));
        abort_unless($id !== null, 422);
        $this->links->add($id, DocumentProduct::PRODUCT, $product->translation_group, $request->boolean('excluded'));

        return response()->json($this->links->ofProduct($product));
    }

    public function destroyFor(Entry $product, DocumentProduct $link): JsonResponse
    {
        $this->authorizeProduct($product);
        abort_unless($link->target === DocumentProduct::PRODUCT ? $link->target_id === $product->translation_group
            : $link->target === DocumentProduct::VARIANT && Variant::query()->whereKey($link->target_id)->whereHas('product', fn ($query) => $query->where('translation_group', $product->translation_group))->exists(), 404);
        $this->links->remove($link);

        return response()->json($this->links->ofProduct($product));
    }

    public function qr(Entry $product): Response
    {
        $this->authorizeProduct($product);

        return QrCode::download($this->links->address($product->translation_group), $product->title);
    }

    private function authorizeProduct(Entry $product): void
    {
        Gate::authorize('update', $product);
        Gate::authorize('entries.'.DocumentService::TYPE.'.view');
    }

    /** By the id of a page of it, or of all its translations. */
    private static function group(string $type, string $id): ?string
    {
        return Entry::query()->where('type', $type)->where(fn ($some) => $some->whereKey($id)->orWhere('translation_group', $id))->first('translation_group')?->translation_group;
    }
}
