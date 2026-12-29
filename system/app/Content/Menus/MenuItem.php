<?php

declare(strict_types=1);

namespace App\Content\Menus;

use App\Content\Models\Entry;
use App\Content\Models\Term;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One item of a menu: an entry, a type's archive, a term, an address or
 * just a label (the head of a submenu).
 *
 * @property string $id
 * @property string $menu_id
 * @property string|null $parent_id
 * @property int $sort_order
 * @property string $kind
 * @property string|null $entry_id
 * @property string|null $term_id
 * @property string|null $type_key
 * @property string|null $url
 * @property string|null $label
 * @property bool $new_tab
 * @property string|null $css_class
 * @property string $shown_on one of SHOWN
 * @property string|null $panel_id the section that drops down under it (MenuPanels)
 * @property-read Entry|null $entry
 * @property-read Term|null $term
 * @property-read Entry|null $panel
 */
class MenuItem extends Model
{
    use HasUlids;

    public const array KINDS = ['entry', 'archive', 'term', 'url', 'label'];

    /** Where a visitor sees it; none: nowhere, with everything below it. */
    public const array SHOWN = ['all', 'phone', 'desktop', 'none'];

    public $timestamps = false;

    protected $guarded = [];

    /** @return BelongsTo<Entry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }

    /** @return BelongsTo<Term, $this> */
    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    /** @return BelongsTo<Entry, $this> */
    public function panel(): BelongsTo
    {
        return $this->belongsTo(Entry::class, 'panel_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['new_tab' => 'boolean', 'sort_order' => 'integer'];
    }
}
