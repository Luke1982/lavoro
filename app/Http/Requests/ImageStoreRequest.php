<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesEventFeedbackImages;
use App\Http\Requests\Concerns\PlacesOnARecord;
use App\Models\Image;
use App\Models\ServiceOrder;
use App\Rules\AttachableType;
use App\Rules\FitsShortPhotoDays;
use App\Rules\WithinStorageQuota;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;

/**
 * Class ImageStoreRequest
 *
 * @method \Illuminate\Routing\Route|null route(string $key = null) Magic to grab route params
 * @method mixed input(string $key = null, mixed $default = null) Magic to grab any input
 *
 * @property UploadedFile[] $images Array of uploaded image files
 * @property int $imageable_id ID of the model to attach images to
 * @property string $imageable_type FQN of the model (e.g. App\Models\Post)
 * @property string[]|null $titles Optional titles, keyed by the index of their image
 * @property array<int, string|null>|null $days On a werkbon, the earlier day each photo is for, keyed by the index of its image
 *
 * @method \App\Models\User|null user(string $guard = null)
 */
class ImageStoreRequest extends FormRequest
{
    use AuthorizesEventFeedbackImages;
    use PlacesOnARecord;

    /** Photos go only on records this person may see. */
    public function authorize(): bool
    {
        if ($this->isEventFeedback()) {
            return $this->authorizeEventFeedback();
        }

        return $this->user()->can('create', Image::class)
            && $this->maySeeTheRecord(Image::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'images' => ['required', 'array', new WithinStorageQuota],
            'images.*' => 'required|image|mimes:jpeg,png,jpg,gif|max:2048',
            'imageable_id' => 'required|integer',
            'imageable_type' => ['required', 'string', new AttachableType(Image::ATTACHABLE_TO, 'afbeelding')],
            'titles' => 'array',
            'titles.*' => 'nullable|string|max:255',
            'internal' => 'nullable|boolean',
            'days' => ['array:' . $this->photoKeys(), new FitsShortPhotoDays($this->serviceOrder())],
            'days.*' => 'nullable|date_format:Y-m-d',
        ];
    }

    /** A day goes with a photo of the upload, by its key. */
    private function photoKeys(): string
    {
        return implode(',', array_keys(Arr::wrap($this->file('images'))));
    }

    /** The werkbon the photos go on, when they go on one. */
    private function serviceOrder(): ?ServiceOrder
    {
        return Image::attachableType($this->input('imageable_type')) === ServiceOrder::class
            ? ServiceOrder::find($this->integer('imageable_id'))
            : null;
    }
}
