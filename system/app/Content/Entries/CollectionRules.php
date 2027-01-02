<?php

declare(strict_types=1);

namespace App\Content\Entries;

use App\Content\Models\Entry;
use App\Content\Models\EntryCollection;
use App\Core\Settings\Settings;
use App\Core\System\Value;

/**
 * What finds its own way into a collection (D-192), as long as nobody has put
 * the entry anywhere or taken it out. Worked out when the list is asked for,
 * so it follows the settings and the addresses.
 */
final class CollectionRules
{
    /** By type: the rules it knows, with the colour each starts with. */
    public const array OF = ['page' => ['home' => 'green', 'legal' => 'gray']];

    /** Whole words of an address: "aszf" is one, the beginning of "aszfaltozas" is not. */
    private const string LEGAL = '(^|-)('
        .'aszf|altalanos-szerzodesi|(adatvedelmi|adatkezelesi)-(tajekoztato|nyilatkozat|szabalyzat)|adatvedelem|adatkezeles'
        .'|jogi-(nyilatkozat|tajekoztato|informaciok)|impresszum|(suti|sutik|cookie)-(szabalyzat|tajekoztato|kezeles)|sutikezeles|felhasznalasi-feltetelek|elallasi-nyilatkozat'
        .'|privacy|gdpr|cookies?-(policy|notice)|terms|legal-notice|disclaimer|imprint'
        .'|agb|datenschutz|datenschutzerklaerung|impressum'
        .')(-|$)';

    /** @var list<string> settings that hold the id of a legal page */
    private array $legalSettings = [];

    public function __construct(private readonly Settings $settings) {}

    /** A module tells which of its settings chooses a legal page. */
    public function addLegalPages(string ...$settings): void
    {
        $this->legalSettings = array_values(array_unique([...$this->legalSettings, ...array_values($settings)]));
    }

    /**
     * The id of the collection an entry counts in, as SQL over "entries".
     *
     * @return array{literal-string, list<string>} with its bindings
     */
    public function sql(string $type): array
    {
        $cases = '';
        $bindings = [];

        foreach (EntryCollection::query()->where('type_key', $type)->whereNotNull('rule')->orderBy('rule')->pluck('id', 'rule') as $rule => $id) {
            // Chosen in one language, meant in all of them.
            $groups = $this->groups($rule === 'home' ? ['content.home'] : $this->legalSettings);
            $tests = $groups === [] ? [] : ['entries.translation_group in ('.implode(', ', array_fill(0, count($groups), '?')).')'];
            $bindings = [...$bindings, ...$groups];

            if ($rule === 'legal') {
                $tests[] = 'entries.slug regexp ?';
                $bindings[] = self::LEGAL;
            }

            if ($tests !== []) {
                $cases .= ' when '.implode(' or ', $tests).' then ?';
                $bindings[] = Value::string($id);
            }
        }

        return $cases === ''
            ? ['entries.collection_id', []]
            : ["case when entries.collection_id is not null or entries.collection_auto = 0 then entries.collection_id{$cases} end", $bindings];
    }

    /**
     * @param  list<string>  $settings
     * @return list<string>
     */
    private function groups(array $settings): array
    {
        $ids = array_values(array_filter(array_map(fn (string $setting): string => $this->settings->string($setting), $settings)));

        /** @var list<string> */
        return $ids === [] ? [] : Entry::query()->whereKey($ids)->distinct()->pluck('translation_group')->all();
    }
}
