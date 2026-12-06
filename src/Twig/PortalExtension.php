<?php

declare(strict_types=1);

namespace App\Twig;

use App\Repository\VolunteerAccountRepository;
use Twig\Attribute\AsTwigFunction;

/**
 * The staff nav's "n new sign-ups" pill: portal accounts no staff member has
 * opened yet (ADR 0052). Only called from the staff header.
 */
final readonly class PortalExtension
{
    public function __construct(private VolunteerAccountRepository $accounts) {}

    #[AsTwigFunction('new_signups_count')]
    public function newSignupsCount(): int
    {
        return $this->accounts->countUnreviewed();
    }
}
