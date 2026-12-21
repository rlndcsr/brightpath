<?php

namespace App\Http\Requests\Coach;

use App\Coach\CoachAccess;
use App\Coach\Photos\CoachImageStructureValidator;
use App\Coach\Photos\CoachPhotoProcessor;
use App\Coach\Photos\CoachPhotoStore;
use App\Coach\Photos\PreparedPhoto;
use App\Coach\Support\CoachRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;
use LogicException;

/**
 * POST /api/v1/coach/photos (contracts §5.1, §9; FR-053 to FR-056; research R9 steps 1 and 2).
 *
 * In the contracts §0.3 order: authorize() is the unlocked capability fast path (the generic 403 for every state
 * without photo management), then validation: exactly one multipart file field, "photo", and no other field; a valid
 * upload of 1 to 2,097,152 bytes; then the in-memory R9 pipeline (CoachPhotoProcessor). Nothing is reserved or
 * written before this request has passed. The prepared, re-encoded image is handed to the controller.
 */
class UploadCoachPhotoRequest extends FormRequest
{
    private ?PreparedPhoto $prepared = null;

    public function authorize(CoachAccess $access, CoachPhotoStore $store): bool
    {
        $store->requirePhotoCapability($access->state($this->user()));

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            $errors = $validator->errors();

            foreach ([...array_keys($this->request->all()), ...array_keys($this->files->all())] as $key) {
                if ($key !== 'photo') {
                    $errors->add((string) $key, CoachRules::UNKNOWN_KEY_MESSAGE);
                }
            }

            $file = $this->file('photo');

            if ($this->request->has('photo') || ! $file instanceof UploadedFile) {
                $errors->add('photo', CoachPhotoProcessor::CHOOSE);

                return;
            }

            // With any other field present, the request is refused before the image is processed.
            if ($errors->isNotEmpty()) {
                return;
            }

            if (! $file->isValid()) {
                $errors->add('photo', in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                    ? CoachPhotoProcessor::TOO_LARGE
                    : CoachPhotoProcessor::CHOOSE);

                return;
            }

            // Size by exact byte count before the content is read (R9 step 2).
            $size = (int) $file->getSize();
            if ($size > CoachImageStructureValidator::MAX_BYTES) {
                $errors->add('photo', CoachPhotoProcessor::TOO_LARGE);

                return;
            }

            $bytes = $size === 0 ? '' : $file->get();
            $prepared = app(CoachPhotoProcessor::class)->prepare(is_string($bytes) ? $bytes : '');

            if (! $prepared->accepted) {
                $errors->add('photo', (string) $prepared->error);

                return;
            }

            $this->prepared = $prepared;
        }];
    }

    /**
     * The sanitized, re-validated image (available once validation has passed).
     */
    public function prepared(): PreparedPhoto
    {
        return $this->prepared ?? throw new LogicException('The photo has not been prepared.');
    }
}
