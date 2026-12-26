<?php

declare(strict_types=1);

namespace App\Shop\Http\Controllers;

use App\Content\Entries\EntryLock;
use App\Content\Models\Entry;
use App\Core\Models\User;
use App\Shop\Http\Requests\ProductRequest;
use App\Shop\Products\ProductForm;
use App\Shop\Products\ProductService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** The product panel of the entry editor; saved beside the texts. */
final readonly class ProductController
{
    public function update(ProductRequest $request, Entry $product, ProductService $products, ProductForm $form, EntryLock $lock): JsonResponse
    {
        Gate::authorize('update', $product);
        /** @var User $user */
        $user = $request->user();
        $other = $lock->heldByOther($product, $user);

        if ($other !== null) {
            throw ValidationException::withMessages(['lock' => __('content.errors.locked', ['name' => $other->name])]);
        }

        $products->save($product, $request->product(), $user);

        return response()->json($form->data($product));
    }
}
