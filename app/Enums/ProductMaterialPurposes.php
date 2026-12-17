<?php

namespace App\Enums;

/**
 * Which of a product's two material lists a material is on.
 */
enum ProductMaterialPurposes: string
{
    /** Offered along with the product on a quote. */
    case quote = 'quote';

    /** Needed to install it; booked on the werkbon taak that delivers it. */
    case installation = 'installation';
}
