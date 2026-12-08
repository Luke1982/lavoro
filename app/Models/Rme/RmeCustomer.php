<?php

namespace App\Models\Rme;

use App\Models\Customer;
use App\Models\Traits\RecordsHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The numbers the RDW knows a customer by: the KI-nummer, which a WEBREB file
 * names a meetmiddel's owner with, and the bedrijfsnummer, which the RME-API asks
 * for. Which one is needed depends on the route (see the gateway's rules).
 *
 * @property int $customer_id
 * @property string|null $ki_number
 * @property string|null $company_number
 */
class RmeCustomer extends Model
{
    use RecordsHistory;

    protected $fillable = ['customer_id', 'ki_number', 'company_number'];

    protected array $activity_labels = [
        'customer_id' => 'Klant',
        'ki_number' => 'KI-nummer',
        'company_number' => 'Bedrijfsnummer (RDW)',
    ];

    protected array $activity_relations = ['customer_id' => ['customer', 'name']];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function historyTimelines(string $action): array
    {
        return [$this->customer];
    }

    public function historyLabel(): ?string
    {
        return 'RME-gegevens';
    }
}
