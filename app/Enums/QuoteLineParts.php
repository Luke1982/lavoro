<?php

namespace App\Enums;

/** What a line under a product on a quote is of that product's parts list. */
enum QuoteLineParts: string
{
    /** Comes with every unit; on the quote either in the product's price or priced apart. */
    case required = 'required';

    /** Offered along with the product because the seller chose it. */
    case optional = 'optional';
}
