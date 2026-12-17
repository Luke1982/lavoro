<?php

namespace App\Http\Requests\Concerns;

use App\Domain\Products\QuoteMaterials;
use App\Enums\QuoteMaterialSources;
use Illuminate\Validation\Validator;

/**
 * A product whose quote materials are equal to its installation materials has no
 * quote list of its own to change: that is changed under Montage.
 */
trait FollowsQuoteMaterialSource
{
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if (QuoteMaterials::sourceOf($this->route('product')) !== QuoteMaterialSources::installation) {
                    return;
                }

                $validator->errors()->add(
                    'material_id',
                    'De materialen op offertes zijn gelijk aan de montagematerialen. Pas die aan onder Montage, of kies een andere bron.'
                );
            },
        ];
    }
}
