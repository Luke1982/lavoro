<?php

namespace App\Http\Requests\Rme;

use App\Domain\Rme\Certificates\ClientCertificate;
use App\Exceptions\Refusal;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;

/**
 * The RDW certificate, with the password it came with. Read here already, so a
 * wrong password or a file that is no certificate is said at the field, not at
 * the first exchange a day later.
 *
 * @property UploadedFile $certificate
 * @property string|null $password
 */
class RmeCertificateStoreRequest extends RmeManageRequest
{
    public ?ClientCertificate $read = null;

    public function rules(): array
    {
        return [
            'certificate' => ['required', 'file', 'max:256'],
            'password' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            try {
                $this->read = ClientCertificate::read($this->file('certificate')->get(), $this->input('password'));
            } catch (Refusal $e) {
                $validator->errors()->add('certificate', $e->getMessage());

                return;
            }

            if ($this->read->validUntil()->isPast()) {
                $validator->errors()->add('certificate', 'Dit certificaat is verlopen op ' . $this->read->validUntil()->format('d-m-Y') . '.');
            }
        }];
    }
}
