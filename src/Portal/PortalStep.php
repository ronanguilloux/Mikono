<?php

declare(strict_types=1);

namespace App\Portal;

/**
 * The section pages of a volunteer's own profile, in the order the portal
 * walks them, and the allowlist for `/profile/{step}`: an unknown slug is
 * a 404, never a fallback (ADR 0023). Short pages saved one at a time, so a
 * dropped connection or an upload error loses one page at most (ADR 0052).
 *
 * Only these fields are ever editable by a volunteer. UCESCO's own fields
 * (notes, supervisor, GDrive folder, legacy record, passport number and
 * expiry, favourite food) belong to no step, so
 * PortalSectionFormType never adds them and a forged POST fails.
 */
enum PortalStep: string
{
    case About = 'about';
    case Contact = 'contact';
    case Stay = 'stay';
    case Background = 'background';
    case Social = 'social';
    case Photo = 'photo';

    public function label(): string
    {
        return match ($this) {
            self::About => 'About you',
            self::Contact => 'In an emergency',
            self::Stay => 'Your stay',
            self::Background => 'Background and motivation',
            self::Social => 'Social media',
            self::Photo => 'Your photo',
        };
    }

    public function intro(): string
    {
        return match ($this) {
            self::About => 'The basics, so the Volunteer Manager knows who is coming.',
            self::Contact => 'Who UCESCO should call if something happens to you.',
            self::Stay => 'When you plan to come, and how you travel and stay.',
            self::Background => 'What you do and why UCESCO: it helps match you with a program.',
            self::Social => 'Optional. Handles are enough.',
            self::Photo => 'Optional. So the team recognises you on arrival.',
        };
    }

    /**
     * The Volunteer properties this page edits, in form order. The stay page
     * also carries the unmapped `stay` sub-form while the volunteer has none.
     *
     * @return list<string>
     */
    public function fields(): array
    {
        return match ($this) {
            self::About => ['lastName', 'dateOfBirth', 'nationality', 'countryOfResidence', 'phone', 'sensitiveDataConsent', 'gender'],
            self::Contact => ['sensitiveDataConsent', 'emergencyContacts'],
            self::Stay => ['pickupAirport', 'accommodationPreference', 'accommodationAddress'],
            self::Background => ['profession', 'employer', 'education', 'skills', 'skillsDescription', 'experienceWithChildren', 'motivation', 'interests', 'hobbies', 'freeTimeActivities', 'sources'],
            self::Social => ['instagram', 'facebook', 'twitter', 'tiktok', 'linkedin'],
            self::Photo => ['photo'],
        };
    }

    public function position(): int
    {
        return (int) array_search($this, self::cases(), true) + 1;
    }

    public function next(): ?self
    {
        return self::cases()[$this->position()] ?? null;
    }

    public function previous(): ?self
    {
        return self::cases()[$this->position() - 2] ?? null;
    }
}
