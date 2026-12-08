<?php

namespace App\Models\Rme;

use App\Models\Product;
use App\Models\Traits\RecordsHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A product whose machines are meetmiddelen for RME: which kind, and the NMi
 * certificate number of the model, which a single machine can override. Only
 * machines of such a product are ever reported.
 *
 * @property int $product_id
 * @property string $instrument_kind
 * @property string|null $nmi_certificate_number
 */
class RmeProduct extends Model
{
    use RecordsHistory;

    protected $fillable = ['product_id', 'instrument_kind', 'nmi_certificate_number'];

    protected array $activity_labels = [
        'product_id' => 'Product',
        'instrument_kind' => 'Soort meetmiddel (RME)',
        'nmi_certificate_number' => 'NMi-certificaatnummer',
    ];

    protected array $activity_relations = ['product_id' => ['product', 'display_name']];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function historyTimelines(string $action): array
    {
        return [$this->product];
    }

    public function historyLabel(): ?string
    {
        return 'RME-meetmiddel';
    }
}
