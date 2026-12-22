<?php

declare(strict_types=1);

namespace App\Core\Dashboard;

use App\Core\Models\User;
use Closure;
use Throwable;

/**
 * The cards of the dashboard (D-124): each module registers its own in its
 * provider, with the right it needs. A card that has nothing to say is null.
 */
final class DashboardCards
{
    /** @var array<string, array{capability: string, order: int, card: Closure(): ?DashboardCard}> */
    private array $cards = [];

    /** @param Closure(): ?DashboardCard $card */
    public function register(string $key, string $capability, int $order, Closure $card): void
    {
        $this->cards[$key] = compact('capability', 'order', 'card');
    }

    /** @return list<DashboardCard> what the user may see */
    public function for(User $user): array
    {
        $visible = array_filter($this->cards, fn (array $item): bool => $user->hasCapability($item['capability']));
        uasort($visible, fn (array $a, array $b): int => $a['order'] <=> $b['order']);
        $cards = [];

        foreach ($visible as $item) {
            try {
                $cards[] = $item['card']();
            } catch (Throwable $error) {
                // One broken figure must not take the whole dashboard with it.
                report($error);
            }
        }

        return array_values(array_filter($cards));
    }
}
