<?php

namespace App\Coach\Photos;

use finfo;

/**
 * The research R9 pipeline over the uploaded bytes, entirely in memory: nothing is reserved or written here, and any
 * failure rejects the upload with a contracts §9 message (plan S6). The request shape and the input size (steps 1
 * and 2) are checked by UploadCoachPhotoRequest before the bytes are read.
 *
 * 3. actual format: the magic bytes and finfo must agree on JPEG, PNG or WebP (the file name and client MIME type are
 *    ignored);
 * 4 to 6. CoachImageStructureValidator (structure, embedded content, dimensions before decoding), the whole-file
 *    code-signature check, and getimagesize() as an independent second parser of type and dimensions;
 * 7. a full decode;
 * 8. CoachPhotoInspector and CoachPhotoSanitizer (orientation, re-encode in the same format, metadata removed);
 * 9. the output must pass steps 3 to 6 again and stay within 2,097,152 bytes. The stored type and dimensions are
 *    those of the re-encoded output.
 *
 * Re-encoding is defence in depth, never a substitute for rejection (TR-029).
 */
final class CoachPhotoProcessor
{
    public const CHOOSE = 'Choose an image to upload.';

    public const WRONG_TYPE = 'Choose a JPEG, PNG or WebP image.';

    public const TOO_LARGE = 'Choose an image of 2 MB or less.';

    public const PROHIBITED = "This image contains content that isn't allowed. Choose a standard still image.";

    public const UNREADABLE = "We couldn't read this image. Choose another file.";

    private const MIME = ['jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    private const IMAGE_TYPE = ['jpeg' => IMAGETYPE_JPEG, 'png' => IMAGETYPE_PNG, 'webp' => IMAGETYPE_WEBP];

    public function __construct(
        private readonly CoachImageStructureValidator $validator,
        private readonly CoachPhotoInspector $inspector,
        private readonly CoachPhotoSanitizer $sanitizer,
    ) {}

    public function prepare(string $bytes): PreparedPhoto
    {
        if ($bytes === '') {
            return PreparedPhoto::rejected(self::CHOOSE);
        }

        if (strlen($bytes) > CoachImageStructureValidator::MAX_BYTES) {
            return PreparedPhoto::rejected(self::TOO_LARGE);
        }

        $checked = $this->check($bytes);
        if (is_string($checked)) {
            return PreparedPhoto::rejected($checked);
        }

        $format = (string) $checked->format;

        if (! self::decodes($bytes)) {
            return PreparedPhoto::rejected(self::UNREADABLE);
        }

        $sanitized = $this->sanitizer->sanitize($bytes, $format, $this->inspector->inspect($bytes, $format));
        if (! $sanitized->success) {
            return PreparedPhoto::rejected((string) $sanitized->error);
        }

        $output = (string) $sanitized->bytes;
        $recheck = $this->check($output);

        if (is_string($recheck) || $recheck->format !== $format) {
            // The re-encoded image itself is unacceptable: reject rather than store it.
            return PreparedPhoto::rejected(strlen($output) > CoachImageStructureValidator::MAX_BYTES
                ? "We couldn't prepare this image within the 2 MB limit. Choose a smaller image."
                : self::UNREADABLE);
        }

        return PreparedPhoto::accepted($output, self::MIME[$format], (int) $recheck->width, (int) $recheck->height);
    }

    /**
     * Steps 3 to 6 on a byte string: the validation result, or the rejection message.
     */
    private function check(string $bytes): ImageValidationResult|string
    {
        $format = self::formatFromMagic($bytes);
        if ($format === null || (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== self::MIME[$format]) {
            return self::WRONG_TYPE;
        }

        $result = $this->validator->validate($bytes);
        if (! $result->valid) {
            return (string) $result->error;
        }

        if ($result->format !== $format) {
            return self::WRONG_TYPE;
        }

        if (self::containsCode($bytes)) {
            return self::PROHIBITED;
        }

        $size = @getimagesizefromstring($bytes);
        if ($size === false
            || $size[2] !== self::IMAGE_TYPE[$format]
            || (int) $size[0] !== $result->width
            || (int) $size[1] !== $result->height) {
            return self::UNREADABLE;
        }

        return $result;
    }

    private static function formatFromMagic(string $bytes): ?string
    {
        return match (true) {
            str_starts_with($bytes, "\xFF\xD8\xFF") => 'jpeg',
            str_starts_with($bytes, "\x89PNG\r\n\x1A\n") => 'png',
            strlen($bytes) >= 12 && str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP' => 'webp',
            default => null,
        };
    }

    /**
     * R9 step 5: these sequences have no place anywhere in a JPEG, PNG or WebP byte stream (a documented, negligible
     * false-positive risk), so the whole file is rejected when it contains one, wherever it is hidden.
     */
    private static function containsCode(string $bytes): bool
    {
        return stripos($bytes, '<?php') !== false
            || str_contains($bytes, '<?=')
            || stripos($bytes, '<script') !== false;
    }

    /**
     * R9 step 7: a full decode; any failure (warnings included, never echoed) rejects the file.
     */
    private static function decodes(string $bytes): bool
    {
        $image = @imagecreatefromstring($bytes);

        if ($image === false) {
            return false;
        }

        imagedestroy($image);

        return true;
    }
}
