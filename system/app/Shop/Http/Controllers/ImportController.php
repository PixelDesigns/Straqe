<?php

declare(strict_types=1);

namespace App\Shop\Http\Controllers;

use App\Content\Access\ContentScope;
use App\Core\Models\User;
use App\Shop\Import\ProductExport;
use App\Shop\Import\ProductImport;
use App\Shop\Import\ShopImport;
use App\Shop\Products\ProductService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Webshop → Import és export (M15.10). */
final class ImportController
{
    public function index(): Response
    {
        return Inertia::render('shop/Import', [
            'imports' => ShopImport::query()->latest('created_at')->limit(10)->get()->map(self::present(...)),
        ]);
    }

    public function store(Request $request, ProductImport $imports): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        // A file reaches every product (D-181), and what is in it gets on the site.
        abort_if(ContentScope::isLimited($user) || ! array_all(['create', 'edit', 'edit_others', 'publish'], fn (string $action): bool => $user->hasCapability('entries.'.ProductService::TYPE.'.'.$action)), 403);
        $request->validate([
            'file' => ['required', 'file', 'max:'.(ProductImport::MAX_BYTES / 1024), 'mimetypes:text/plain,text/csv,application/csv,text/x-csv,application/vnd.ms-excel'],
            'gross' => ['required', 'boolean'],
        ], [], ['file' => __('shop.import.file')]);
        /** @var UploadedFile $file */
        $file = $request->file('file');
        $result = $imports->start($file, $request->boolean('gross'), $user);

        if (is_string($result)) {
            return back()->withErrors(['file' => $result]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('shop.import.started')]);

        return back();
    }

    /** How far it got: the page asks while it runs. */
    public function show(ShopImport $import): JsonResponse
    {
        return response()->json(self::present($import));
    }

    public function export(ProductExport $export): StreamedResponse
    {
        return $export->download();
    }

    /** @return array<string, mixed> */
    private static function present(ShopImport $import): array
    {
        return [
            'id' => $import->id,
            'name' => $import->name,
            'status' => $import->status,
            'total' => $import->total,
            'done' => $import->done,
            'created' => $import->created,
            'updated' => $import->updated,
            'images' => $import->images,
            'problems' => array_slice($import->problems ?? [], 0, 200),
            'created_at' => $import->created_at->toIso8601String(),
        ];
    }
}
