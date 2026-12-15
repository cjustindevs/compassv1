<?php

namespace App\Services;

use App\Models\Helper;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Documents an Adviser keeps for a Helper (image or PDF): the training certificate checked when verifying
 * them (required) and, optionally, their class schedule for planning duty days. Each file is encrypted with
 * the application key before it is stored on the private document disk, never in a public folder, and is
 * shown only to the Helper's supervising Adviser through an audited route.
 */
class HelperVerificationDocuments
{
    public const MIMES = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

    public const MAX_KB = 5120;

    /** Document kind => the column prefix on helpers, and how the file is named to people. */
    public const KINDS = [
        'certificate' => ['prefix' => 'verification_document', 'label' => 'certificate', 'audit' => 'helper_verification_document'],
        'schedule' => ['prefix' => 'schedule_document', 'label' => 'class schedule', 'audit' => 'helper_schedule_document'],
    ];

    /** Validation rules for an upload field. */
    public static function rules(bool $required = false): array
    {
        return [$required ? 'required' : 'nullable', 'file', 'mimetypes:'.implode(',', self::MIMES), 'mimes:jpg,jpeg,png,webp,pdf', 'max:'.self::MAX_KB];
    }

    public static function messages(string $field = 'verification_document', string $label = 'certificate'): array
    {
        return [
            $field.'.required' => 'Upload the Helper\'s '.$label.'.',
            $field.'.mimetypes' => 'Upload a JPG, PNG or WebP image, or a PDF.',
            $field.'.mimes' => 'Upload a JPG, PNG or WebP image, or a PDF.',
            $field.'.max' => 'The '.$label.' must be 5 MB or smaller.',
            $field.'.uploaded' => 'The '.$label.' could not be uploaded. Try a file of 5 MB or smaller.',
        ];
    }

    /** Messages for both upload fields. */
    public static function allMessages(): array
    {
        return self::messages('verification_document', 'certificate') + self::messages('schedule_document', 'class schedule');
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

    private static function prefix(string $kind): string
    {
        return (self::KINDS[$kind] ?? throw new \InvalidArgumentException('Unknown Helper document.'))['prefix'];
    }

    /** Store (or replace) one of the Helper's documents. The previous file is removed after the new one is saved. */
    public function store(Helper $helper, UploadedFile $file, User $by, string $kind = 'certificate'): void
    {
        $prefix = self::prefix($kind);
        $path = 'compass-helper-documents/'.$helper->id.'/'.Str::random(40).'.enc';
        $this->disk()->put($path, Crypt::encryptString(base64_encode($file->get())));
        $previous = $helper->{$prefix.'_path'};
        $name = Str::limit(preg_replace('/[^\pL\pN ._()-]+/u', '_', $file->getClientOriginalName()) ?: $kind, 140, '');
        $helper->update([$prefix.'_path' => $path, $prefix.'_name' => $name,
            $prefix.'_mime' => $file->getMimeType(), $prefix.'_uploaded_at' => now()]);
        if ($previous && $previous !== $path) {
            $this->disk()->delete($previous);
        }
        SupportAudit::record(self::KINDS[$kind]['audit'].'_uploaded', $helper, ['uploaded_by' => $by->id, 'mime' => $file->getMimeType()]);
    }

    /** The decrypted bytes, or null when the file is missing. */
    public function contents(Helper $helper, string $kind = 'certificate'): ?string
    {
        $path = $helper->{self::prefix($kind).'_path'};
        if (! $path || ! $this->disk()->exists($path)) {
            return null;
        }

        return base64_decode(Crypt::decryptString($this->disk()->get($path)), true) ?: null;
    }
}
