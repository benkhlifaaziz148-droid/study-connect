<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Uid\Uuid;

/**
 * Files of the "Ressources" module.
 *
 * Security:
 *  - the REAL content type (finfo / magic bytes) must match the extension: a ".pdf" that is
 *    actually an executable or an HTML page is refused;
 *  - 10 MB max;
 *  - stored under a random name in storage/ressources — OUTSIDE public/: a file can never be
 *    opened directly by URL, only downloaded through the API by a member of the group.
 */
class RessourceFileStorage
{
    public const MAX_BYTES = 10 * 1024 * 1024;

    /** extension => accepted real MIME types (Office files are ZIP archives, some systems report them as such). */
    public const ALLOWED = [
        'pdf' => ['application/pdf'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
        'zip' => ['application/zip', 'application/x-zip-compressed'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
    ];

    /** Content-Type sent on download (never the uploader's claim). */
    private const DOWNLOAD_TYPES = [
        'pdf' => 'application/pdf',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'zip' => 'application/zip',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];

    public function __construct(
        #[Autowire('%kernel.project_dir%/storage/ressources')]
        private readonly string $directory,
    ) {
    }

    /** @return string|null error message, or null if the file is acceptable */
    public function validate(mixed $file): ?string
    {
        if (!$file instanceof UploadedFile) {
            return 'Choisissez un fichier à partager.';
        }
        if (!$file->isValid()) {
            return \in_array($file->getError(), [\UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE], true)
                ? 'Le fichier ne doit pas dépasser 10 Mo.'
                : "L'envoi du fichier a échoué, réessayez.";
        }
        if ($file->getSize() > self::MAX_BYTES) {
            return 'Le fichier ne doit pas dépasser 10 Mo.';
        }

        $extension = $this->extensionOf($file);
        if (!isset(self::ALLOWED[$extension])) {
            return 'Formats acceptés : PDF, DOCX, PPTX, ZIP, JPG, PNG ou WEBP.';
        }
        if (!\in_array($file->getMimeType(), self::ALLOWED[$extension], true)) {
            return sprintf('Le contenu du fichier ne correspond pas à un vrai .%s.', $extension);
        }

        return null;
    }

    /** @return array{nom: string, chemin: string, mime: string, taille: int} */
    public function store(UploadedFile $file): array
    {
        $extension = $this->extensionOf($file);
        $stored = Uuid::v4()->toRfc4122() . '.' . $extension;
        $size = (int) $file->getSize();

        if (!is_dir($this->directory)) {
            mkdir($this->directory, 0775, true);
        }
        $file->move($this->directory, $stored);

        return [
            'nom' => $this->safeOriginalName($file->getClientOriginalName(), $extension),
            'chemin' => $stored,
            'mime' => self::DOWNLOAD_TYPES[$extension],
            'taille' => $size,
        ];
    }

    public function absolutePath(string $stored): string
    {
        return $this->directory . '/' . basename($stored);
    }

    public function delete(?string $stored): void
    {
        if ($stored !== null && is_file($path = $this->absolutePath($stored))) {
            unlink($path);
        }
    }

    private function extensionOf(UploadedFile $file): string
    {
        return mb_strtolower(pathinfo($file->getClientOriginalName(), \PATHINFO_EXTENSION));
    }

    /** Original name for display/download, without path tricks or control characters. */
    private function safeOriginalName(string $name, string $extension): string
    {
        $base = pathinfo(basename(str_replace('\\', '/', $name)), \PATHINFO_FILENAME);
        $base = trim(preg_replace('/[\x00-\x1F\x7F"\/\\\\:*?<>|]+/u', ' ', $base) ?? '');

        return mb_substr($base !== '' ? $base : 'document', 0, 200) . '.' . $extension;
    }
}
