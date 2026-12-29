<?php

declare(strict_types=1);

namespace App\Documents\Shop;

use App\Core\Access\Person;
use App\Documents\Models\Document;
use App\Shop\Customers\CustomerService;
use App\Shop\Orders\Order;
use App\Shop\Orders\OrderAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Who bought what a document is about: with an account, or by the secret page of an order. */
final readonly class Buyers
{
    /** The access kind of a document only its buyers can open. */
    public const string ACCESS = 'buyers';

    public function __construct(private ProductDocuments $products, private OrderAccess $orders, private CustomerService $customers) {}

    /** @param list<Person> $people */
    public function admits(Document $document, array $people, Request $request): bool
    {
        $customer = array_find($people, fn (Person $person): bool => $person->kind === 'customer');

        return $customer !== null && in_array($document->id, $this->documentsOf($customer->id, $request), true);
    }

    /**
     * Everything the customer has through what they bought: as it was with
     * their orders, and what was added since.
     *
     * @return list<string>
     */
    public function documentsOf(string $customerId, Request $request): array
    {
        // A list asks this of each of its documents.
        $key = "documents.bought.{$customerId}";
        $known = $request->attributes->get($key);

        if (! is_array($known)) {
            $orders = Order::query()->bought()->where('customer_id', $customerId)->pluck('id')->all();
            /** @var list<string> $variants */
            $variants = DB::table('shop_order_lines')->whereIn('order_id', $orders)->whereNotNull('variant_id')->distinct()->pluck('variant_id')->all();
            $known = [...DB::table('document_orders')->whereIn('order_id', $orders)->distinct()->pluck('document_id')->all(), ...$this->products->ofVariants($variants)];
            $request->attributes->set($key, $known);
        }

        /** @var array<string> $known */
        return array_values(array_unique($known));
    }

    /** The order whose secret page this visitor has open. */
    public function order(string $token, Request $request): ?Order
    {
        $order = Order::query()->where('token', $token)->whereNull('anonymized_at')->first();

        return $order !== null && $this->orders->isOpen($order, $request, $this->customers->current($request)) ? $order : null;
    }
}
