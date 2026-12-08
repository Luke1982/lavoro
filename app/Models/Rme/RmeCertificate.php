<?php

namespace App\Models\Rme;

use App\Domain\Rme\Certificates\ClientCertificate;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The customer's RDW certificate, as uploaded, with its password. Both encrypted;
 * neither ever leaves the server again. What is shown is read from it at upload:
 * whose it is, who issued it and until when it is valid.
 *
 * @property string $contents base64 of the uploaded file
 * @property string|null $password
 */
class RmeCertificate extends Model
{
    protected $fillable = [
        'filename', 'contents', 'password', 'subject', 'issuer', 'valid_from', 'valid_until', 'fingerprint', 'uploaded_by',
    ];

    protected $hidden = ['contents', 'password'];

    /** The names the assistant reads these columns by; the file and its password are never read. */
    protected array $activity_labels = [
        'filename' => 'Bestandsnaam',
        'subject' => 'Op naam van',
        'issuer' => 'Uitgegeven door',
        'valid_from' => 'Geldig vanaf',
        'valid_until' => 'Geldig tot',
        'uploaded_by' => 'Geüpload door',
    ];

    protected array $activity_relations = ['uploaded_by' => ['uploader', 'name']];

    /** The RME page only says whether there is one; who holds it and until when is on the settings page. */
    protected array $activity_permissions = [
        'filename' => 'rme.manage',
        'subject' => 'rme.manage',
        'issuer' => 'rme.manage',
        'valid_from' => 'rme.manage',
        'valid_until' => 'rme.manage',
        'fingerprint' => 'rme.manage',
        'uploaded_by' => 'rme.manage',
    ];

    protected $casts = [
        'contents' => 'encrypted',
        'password' => 'encrypted',
        'valid_from' => 'datetime',
        'valid_until' => 'datetime',
    ];

    public static function current(): ?self
    {
        return self::query()->latest('id')->first();
    }

    public function read(): ClientCertificate
    {
        return ClientCertificate::read(base64_decode($this->contents), $this->password);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
