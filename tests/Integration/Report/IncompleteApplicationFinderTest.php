<?php

declare(strict_types=1);

namespace App\Tests\Integration\Report;

use App\Entity\Volunteer;
use App\Entity\VolunteerAccount;
use App\Factory\SkillFactory;
use App\Factory\StayFactory;
use App\Factory\VolunteerAccountFactory;
use App\Factory\VolunteerFactory;
use App\Report\IncompleteApplication;
use App\Report\IncompleteApplicationFinder;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

#[ResetDatabase]
final class IncompleteApplicationFinderTest extends KernelTestCase
{
    #[Test]
    public function listsRecentPortalSignUpsNotArrivedAndStillMissingSomething(): void
    {
        self::bootKernel();
        $today = new \DateTimeImmutable('today');

        $this->applicant('NoDates', complete: true);
        $planned = $this->applicant('Planned', complete: false);
        $this->stay($planned, $today->modify('+2 weeks'));
        $ready = $this->applicant('Ready', complete: true);
        $this->stay($ready, $today->modify('+2 weeks'));
        $here = $this->applicant('Here', complete: false);
        $this->stay($here, $today->modify('-1 week'));
        $old = $this->applicant('Old', complete: false);
        // Staff-entered and incomplete, but not an application.
        VolunteerFactory::createOne(['firstName' => 'Staff', 'lastName' => null]);

        $this->backdate($old, IncompleteApplicationFinder::RECENT_DAYS + 1);
        $this->backdate($planned, 1);

        $applications = self::getContainer()->get(IncompleteApplicationFinder::class)->find($today);

        self::assertSame(['NoDates', 'Planned'], array_map(static fn(IncompleteApplication $a) => $a->fullName, $applications));
        self::assertSame(['stay dates'], $applications[0]->missing);
        self::assertNull($applications[0]->arrivesOn);
        self::assertContains('nationality', $applications[1]->missing);
        self::assertNotContains('stay dates', $applications[1]->missing);
        self::assertSame($today->modify('+2 weeks')->format('Y-m-d'), $applications[1]->arrivesOn?->format('Y-m-d'));
    }

    private function applicant(string $name, bool $complete): Volunteer
    {
        $details = $complete ? [
            'nationality' => 'DE',
            'countryOfResidence' => 'DE',
            'dateOfBirth' => new \DateTimeImmutable('1998-04-02'),
            'emergencyContacts' => 'Anna (sister)',
            'profession' => 'Nurse',
            'interests' => 'Teaching',
            'skills' => [SkillFactory::find(['name' => 'First aid'])],
        ] : [];

        return VolunteerAccountFactory::createOne([
            'volunteer' => VolunteerFactory::new()->withoutStay()->with(['firstName' => $name, 'lastName' => null] + $details),
        ])->getVolunteer();
    }

    private function stay(Volunteer $volunteer, \DateTimeImmutable $start): void
    {
        StayFactory::createOne(['volunteer' => $volunteer, 'startDate' => $start, 'endDate' => $start->modify('+1 month')]);
    }

    /** createdAt has no setter: an account is born now. */
    private function backdate(Volunteer $volunteer, int $days): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->createQuery('UPDATE ' . VolunteerAccount::class . ' a SET a.createdAt = :at WHERE a.volunteer = :volunteer')
            ->setParameter('at', new \DateTimeImmutable("-{$days} days"))
            ->setParameter('volunteer', $volunteer)
            ->execute();
        $entityManager->clear();
    }
}
