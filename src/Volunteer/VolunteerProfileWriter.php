<?php

declare(strict_types=1);

namespace App\Volunteer;

use App\Entity\Volunteer;
use App\Entity\VolunteerPhoto;
use App\Security\PassportNumberCipher;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * The one place a volunteer's passport number and photo are written, whether
 * staff edit the record or the volunteer does on the portal (ADR 0052): the
 * number only ever through PassportNumberCipher (ADR 0033), every photo
 * decoded and re-encoded without its metadata (ADR 0032).
 */
final readonly class VolunteerProfileWriter
{
    public const int PHOTO_MAX_EDGE = 800;

    public function __construct(private PassportNumberCipher $passportCipher) {}

    /** The decrypted passport number, if one is on file. */
    public function passportNumber(Volunteer $volunteer): ?string
    {
        $stored = $volunteer->getPassportNumberCiphertext();

        return null === $stored ? null : $this->passportCipher->decrypt($stored);
    }

    /** The number as the portal shows it back: its last four characters only. */
    public function maskedPassportNumber(Volunteer $volunteer): ?string
    {
        $number = $this->passportNumber($volunteer);

        return null === $number ? null : '••••' . mb_substr($number, -4);
    }

    /**
     * Encrypts the form's unmapped passport number onto the volunteer; a blank
     * field removes it, unless $blankKeeps (the portal, which never shows the
     * number back in full). Stored uppercase and without spaces, as printed on
     * the passport's data page.
     *
     * @param FormInterface<covariant mixed> $form
     */
    public function applyPassportNumber(FormInterface $form, Volunteer $volunteer, bool $blankKeeps = false): void
    {
        $submitted = $form->get('passportNumber')->getData();
        $number = is_string($submitted) ? strtoupper(str_replace(' ', '', $submitted)) : '';

        if ('' === $number && $blankKeeps) {
            return;
        }

        $volunteer->setPassportNumberCiphertext('' === $number ? null : $this->passportCipher->encrypt($number));
    }

    /**
     * Removes or replaces the photo from the form's unmapped fields. Every
     * upload is decoded and re-encoded as a JPEG of at most PHOTO_MAX_EDGE px,
     * which drops all metadata, GPS included. Returns false, with a form
     * error, when the file cannot be decoded.
     *
     * @param FormInterface<covariant mixed> $form
     */
    public function applyPhoto(FormInterface $form, Volunteer $volunteer): bool
    {
        if ($form->has('removePhoto') && true === $form->get('removePhoto')->getData()) {
            $volunteer->setPhoto(null);
        }

        $upload = $form->get('photo')->getData();
        if (!$upload instanceof UploadedFile) {
            return true;
        }

        $path = $upload->getPathname();
        $image = @imagecreatefromstring((string) file_get_contents($path));
        if (false === $image) {
            $form->get('photo')->addError(new FormError('This picture could not be read. Try another file.'));

            return false;
        }

        // The re-encode below drops the EXIF Orientation tag, so apply it now
        // or portrait phone photos come out sideways.
        $exif = 'image/jpeg' === $upload->getMimeType() ? @exif_read_data($path) : false;
        $angle = match (is_array($exif) ? ($exif['Orientation'] ?? 1) : 1) {
            3 => 180,
            6 => 270,
            8 => 90,
            default => 0,
        };
        if (0 !== $angle) {
            $rotated = imagerotate($image, $angle, 0);
            $image = false === $rotated ? $image : $rotated;
        }

        $volunteer->setPhoto(new VolunteerPhoto(self::encodeJpeg($image, self::PHOTO_MAX_EDGE)));

        return true;
    }

    /** Scales $image down to fit $maxEdge px and encodes it as a metadata-free JPEG. */
    public static function encodeJpeg(\GdImage $image, int $maxEdge): string
    {
        $width = imagesx($image);
        $height = imagesy($image);
        if (max($width, $height) > $maxEdge) {
            $image = $width >= $height
                ? imagescale($image, $maxEdge)
                : imagescale($image, (int) round($width * $maxEdge / $height), $maxEdge);
            \assert(false !== $image);
        }

        ob_start();
        imagejpeg($image, null, 82);

        return (string) ob_get_clean();
    }
}
