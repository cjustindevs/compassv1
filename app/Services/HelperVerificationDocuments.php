<?php

namespace App\Services;

use App\Models\Helper;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The certificate an Adviser checked when verifying a Helper (image or PDF). The file is encrypted with the
 * application key before it is stored on the private document disk, never in a public folder, and is shown
 * only to the Helper's supervising Adviser through an audited route.
 */
class HelperVerificationDocuments
{
    public const MIMES = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

    public const MAX_KB = 5120;

    /** Validation rules for the optional upload field. */
    public static function rules(): array
    {
        return ['nullable', 'file', 'mimetypes:'.implode(',', self::MIMES), 'mimes:jpg,jpeg,png,webp,pdf', 'max:'.self::MAX_KB];
    }

    public static function messages(string $field = 'verification_document'): array
    {
        return [
            $field.'.mimetypes' => 'Upload a JPG, PNG or WebP image, or a PDF.',
            $field.'.mimes' => 'Upload a JPG, PNG or WebP image, or a PDF.',
            $field.'.max' => 'The certificate must be 5 MB or smaller.',
            $field.'.uploaded' => 'The certificate could not be uploaded. Try a file of 5 MB or smaller.',
        ];
    }

    /** HELPER_DOCUMENT_DISK if set; otherwise the R2 bucket when it is configured; otherwise the recordings disk. */
    public static function diskName(): string
    {
        if ($explicit = config('filesystems.helper_documents_disk')) {
            return $explicit;
        }
        if (config('filesystems.disks.s3.bucket') && config('filesystems.disks.s3.key')) {
            return 's3';
        }

        return config('voice.recording.disk') ?: 'local';
    }

    private function disk()
    {
        return Storage::disk(self::diskName());
    }

    /** Store (or replace) the Helper's certificate. The previous file is removed after the new one is saved. */
    public function store(Helper $helper, UploadedFile $file, User $by): void
    {
        $path = 'compass-helper-documents/'.$helper->id.'/'.Str::random(40).'.enc';
        $this->disk()->put($path, Crypt::encryptString(base64_encode($file->get())));
        $previous = $helper->verification_document_path;
        $name = Str::limit(preg_replace('/[^\pL\pN ._()-]+/u', '_', $file->getClientOriginalName()) ?: 'certificate', 140, '');
        $helper->update(['verification_document_path' => $path, 'verification_document_name' => $name,
            'verification_document_mime' => $file->getMimeType(), 'verification_document_uploaded_at' => now()]);
        if ($previous && $previous !== $path) {
            $this->disk()->delete($previous);
        }
        SupportAudit::record('helper_verification_document_uploaded', $helper, ['uploaded_by' => $by->id, 'mime' => $file->getMimeType()]);
    }

    /** The decrypted bytes, or null when the file is missing. */
    public function contents(Helper $helper): ?string
    {
        if (! $helper->verification_document_path || ! $this->disk()->exists($helper->verification_document_path)) {
            return null;
        }

        return base64_decode(Crypt::decryptString($this->disk()->get($helper->verification_document_path)), true) ?: null;
    }
}
