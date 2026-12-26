<?php

declare(strict_types=1);

namespace App\Core\Payments;

use App\Core\Models\User;

/** What can be paid online: the orders of the shop, the sends of a form … Each module brings its own (Payments::register). */
interface PaymentSubject
{
    /** Who may see its payments and give the money back. */
    public function capability(): string;

    /** @return Bill|null null when there is nothing to pay (any more) */
    public function bill(string $id): ?Bill;

    /** Where the customer returns from the provider. */
    public function backUrl(string $id): string;

    /**
     * The money is there; called once, in the transaction that keeps it.
     *
     * @return string|null a problem a person has to look at: "twice", "cancelled"
     */
    public function paid(Payment $payment): ?string;

    /** @param string $problem "mismatch" or what paid() said */
    public function problem(Payment $payment, string $problem): void;

    /** @param bool $isAll nothing is left of any payment of it */
    public function refunded(Payment $payment, int $amount, bool $isAll, ?User $user): void;
}
