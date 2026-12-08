<?php

namespace App\Http\Requests\Rme;

/**
 * The RME page: a search through the processed keuringen, a page of them and of the
 * files, and the keuring or file whose history is open.
 */
class RmeIndexRequest extends RmeReadRequest
{
    public function rules(): array
    {
        return [
            'zoek' => ['nullable', 'string', 'max:100'],
            'verwerkt' => ['nullable', 'integer', 'min:1'],
            'bestanden' => ['nullable', 'integer', 'min:1'],
            'keuring' => ['nullable', 'integer'],
            'bestand' => ['nullable', 'integer'],
            'report' => ['nullable', 'integer'],
        ];
    }
}
