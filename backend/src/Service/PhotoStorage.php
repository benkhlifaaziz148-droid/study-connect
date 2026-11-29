<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Stores profile photos safely:
 *  - the image is decoded and re-encoded with GD (anything hidden in the original file is dropped),
 *  - it is center-cropped and resized to exactly SIZE x SIZE pixels,
 *  - it gets a random file name (the user's file name is never used).
 */
final class PhotoStorage
{
    public const SIZE = 400;
    private const PUBLIC_PREFIX = '/uploads/photos/';

    public function __construct(
        #[Autowire('%kernel.project_dir%/public/uploads/photos')]
        private readonly string $directory,
        private readonly ValidatorInterface $validator,
    ) {
    }

    /**
     * Same rules everywhere a photo is received (registration, change photo).
     * Checks the real file content (MIME type), not just the extension.
     *
     * @return string|null the error message, or null if the file is acceptable
     */
    public function validate(mixed $file): ?string
    {
        if (!$file instanceof UploadedFile) {
            return 'La photo de profil est obligatoire.';
        }

        $errors = $this->validator->validate($file, new Assert\Image(
            maxSize: '5M',
            mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
            // Too small to be a usable 400x400 photo.
            minWidth: 100,
            minHeight: 100,
            // "Image bomb" protection: a tiny file can declare huge dimensions and exhaust memory when decoded.
            maxPixels: 25_000_000,
            mimeTypesMessage: 'Formats acceptés : JPG, PNG ou WEBP.',
            maxSizeMessage: 'La photo ne doit pas dépasser 5 Mo.',
            minWidthMessage: 'La photo doit faire au moins {{ min_width }} px de large.',
            minHeightMessage: 'La photo doit faire au moins {{ min_height }} px de haut.',
            maxPixelsMessage: 'La photo est trop grande (25 mégapixels maximum).',
        ));

        return count($errors) > 0 ? (string) $errors[0]->getMessage() : null;
    }

    /** @return string the public path to save on the entity, e.g. /uploads/photos/<uuid>.jpg */
    public function store(UploadedFile $file): string
    {
        $source = @imagecreatefromstring((string) file_get_contents($file->getPathname()));
        if ($source === false) {
            throw new \InvalidArgumentException("Le fichier n'est pas une image valide.");
        }

        // Center square crop (the frontend already sends a square, this is a safety net).
        $width = imagesx($source);
        $height = imagesy($source);
        $side = min($width, $height);
        $srcX = intdiv($width - $side, 2);
        $srcY = intdiv($height - $side, 2);

        $target = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255)); // white behind transparent PNGs
        imagecopyresampled($target, $source, 0, 0, $srcX, $srcY, self::SIZE, self::SIZE, $side, $side);

        if (!is_dir($this->directory)) {
            mkdir($this->directory, 0775, true);
        }

        $filename = Uuid::v4()->toRfc4122() . '.jpg';
        imagejpeg($target, $this->directory . '/' . $filename, 85);

        imagedestroy($source);
        imagedestroy($target);

        return self::PUBLIC_PREFIX . $filename;
    }

    /** Remove a previously stored photo (when the student replaces it). */
    public function delete(?string $publicPath): void
    {
        if ($publicPath === null || !str_starts_with($publicPath, self::PUBLIC_PREFIX)) {
            return;
        }

        $file = $this->directory . '/' . basename($publicPath);
        if (is_file($file)) {
            unlink($file);
        }
    }
}
