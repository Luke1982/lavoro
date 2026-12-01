<?php

namespace App\Actions\Remarks;

use App\Domain\ServiceOrders\CustomerSide;
use App\Domain\Signals\Attachments\RemarkAdded;
use App\Domain\Signals\Signals;
use App\Models\Remark;
use Illuminate\Database\Eloquent\Model;

/**
 * Places a remark on a record, internal or for the customer to see. The remark
 * field on the screen and a macro place it the same way, and neither reaches
 * the customer side of a closed werkbon (CustomerSide).
 */
class AddRemarkAction
{
    /**
     * @param  Model  $remarkable  Anything with a remarks() morph relation.
     */
    public function execute(Model $remarkable, string $content, bool $internal, int $user_id): Remark
    {
        CustomerSide::refuseUnlessOpen($remarkable, $internal, 'opmerkingen', 'opmerking');

        $remark = Remark::create(['content' => $content, 'user_id' => $user_id]);
        $remarkable->remarks()->attach($remark->id, ['internal' => $internal]);

        Signals::dispatch(new RemarkAdded($remarkable, $remark, $internal));

        return $remark;
    }
}
