<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Dto\BatchActivityInput;
use App\Entity\Activity;
use App\Entity\Branch;
use App\Entity\Escort;
use App\Entity\Program;
use App\Entity\Project;
use App\Entity\User;
use App\Entity\Volunteer;
use App\Export\ListExport;
use App\Enum\ActivityDuration;
use App\Form\ActivityFormType;
use App\Form\BatchActivityFormType;
use App\Pagination\ListPaginator;
use App\Repository\ActivityRepository;
use App\Repository\BranchRepository;
use App\Repository\ProgramRepository;
use App\Repository\VolunteerRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/activities', name: 'activity_')]
final class ActivityController extends AbstractController
{
    /**
     * Column key => DQL field(s) for the index's sortable headers; the map is
     * the whitelist. The four joins in createOrderedByDateDescQueryBuilder()
     * are all to-one, so sorting on a joined name can't multiply rows and the
     * page size keeps meaning what it says.
     *
     * Duration is absent on purpose: it's stored as the enum values
     * half_day/full_day/other alongside a free-text durationOther, so any
     * ORDER BY on it is arbitrary. See ADR 0011.
     *
     * @var array<string, non-empty-list<string>>
     */
    public const array SORT_MAP = [
        'date' => ['a.date'],
        'volunteer' => ['v.lastName', 'v.firstName'],
        'project' => ['p.name'],
        'program' => ['prg.name'],
        'activityType' => ['t.name'],
    ];

    /** @var list<array{key: string, label: string}> */
    public const array COLUMNS = [
        ['key' => 'date', 'label' => 'Date'],
        ['key' => 'volunteer', 'label' => 'Volunteer'],
        ['key' => 'project', 'label' => 'Project'],
        ['key' => 'program', 'label' => 'Program'],
        // Not in SORT_MAP: escorts are a collection (ADR 0013), so there is no
        // single value to order by.
        ['key' => 'escorts', 'label' => 'Accompanied by'],
        ['key' => 'activityType', 'label' => 'Activity type'],
        ['key' => 'duration', 'label' => 'Duration'],
    ];

    public function __construct(
        private readonly ActivityRepository $activities,
        private readonly VolunteerRepository $volunteers,
        private readonly ProgramRepository $programs,
        private readonly BranchRepository $branches,
        private readonly EntityManagerInterface $entityManager,
        private readonly ListPaginator $paginator,
    ) {}

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $today = new \DateTimeImmutable('today');

        $volunteer = $this->requestedVolunteer($request);
        $program = $this->requestedProgram($request);
        $branch = $this->requestedBranch($request);

        $pagination = $this->paginator->paginateQuery($this->listQueryBuilder($request, $volunteer, $program, $branch), Activity::class, $request);

        $rows = [];
        foreach ($pagination as $activity) {
            $date = $activity->getDate();
            $volunteerId = $activity->getVolunteer()?->getId();
            $rows[] = [
                // Extra to DataTable's own row shape, which ignores it: the
                // mobile card list tags future-dated rows as planned, the way
                // the home screen's tomorrow roster does. The desktop table
                // stays exactly as it was.
                'planned' => null !== $date && $date > $today,
                'cells' => self::cells($activity),
                // Only the volunteer is linked here; the project's page
                // (project_show) could join it through this same map.
                'links' => null === $volunteerId ? [] : ['volunteer' => $this->generateUrl('volunteer_show', ['id' => $volunteerId])],
                'actions' => [
                    ['label' => 'Edit', 'url' => $this->generateUrl('activity_edit', ['id' => $activity->getId()])],
                    [
                        'label' => 'Delete',
                        'url' => $this->generateUrl('activity_delete', ['id' => $activity->getId()]),
                        'method' => 'post',
                        'confirm' => sprintf(
                            'Delete the %s activity for %s?',
                            $date?->format('j M Y') ?? 'undated',
                            $activity->getVolunteer()?->getFullName() ?? 'unknown volunteer',
                        ),
                        'csrfTokenId' => $this->csrfTokenId($activity),
                    ],
                ],
            ];
        }

        return $this->render('activity/index.html.twig', [
            'columns' => self::COLUMNS,
            'rows' => $rows,
            'pagination' => $pagination,
            'sortState' => $this->paginator->sortState($request, self::SORT_MAP),
            'volunteer' => $volunteer,
            // Every volunteer, not just the active ones the activity forms
            // offer: this reads history, and someone who finished their stint
            // has to stay findable.
            'volunteers' => $this->volunteers->findAllOrderedByName(),
            'program' => $program,
            // Every program, ended ones included, for the same reason.
            'programs' => $this->programs->createOrderedQueryBuilder()->getQuery()->getResult(),
            'branch' => $branch,
            // Inactive branches too, for the same reason.
            'branches' => $this->branches->createOrderedByNameQueryBuilder()->getQuery()->getResult(),
        ]);
    }

    #[Route('/export.{format}', name: 'export', requirements: ['format' => 'csv|xlsx'], defaults: ['format' => 'csv'], methods: ['GET'])]
    public function export(Request $request, string $format): StreamedResponse
    {
        $queryBuilder = $this->listQueryBuilder($request, $this->requestedVolunteer($request), $this->requestedProgram($request), $this->requestedBranch($request));

        return ListExport::response('activities', $format, self::COLUMNS, (function () use ($queryBuilder): \Generator {
            /** @var Activity $activity */
            foreach ($queryBuilder->getQuery()->toIterable() as $activity) {
                yield self::cells($activity);
            }
        })());
    }

    /**
     * The one query behind both the index and its export.
     */
    private function listQueryBuilder(Request $request, ?Volunteer $volunteer, ?Program $program, ?Branch $branch): QueryBuilder
    {
        $queryBuilder = $this->activities->createOrderedByDateDescQueryBuilder($volunteer, $program, $branch);
        $this->paginator->applySort($queryBuilder, $request, self::SORT_MAP);

        return $queryBuilder;
    }

    /**
     * @return array<string, string>
     */
    public static function cells(Activity $activity): array
    {
        return [
            'date' => $activity->getDate()?->format('D j M Y') ?? '—',
            'volunteer' => $activity->getVolunteer()?->getFullName() ?? '—',
            'project' => $activity->getProject()?->getName() ?? '—',
            'program' => $activity->getProgram()?->getName() ?? '—',
            // ponytail: lazy-loads escorts, one query per row (SQLite, in-process);
            // preload them by page ids if a long page or export ever feels slow.
            // A fetch join in listQueryBuilder() would break the paginator's LIMIT.
            'escorts' => $activity->getEscorts()->isEmpty()
                ? '—'
                : implode(', ', $activity->getEscorts()->map(static fn(Escort $e): string => $e->getName())->toArray()),
            'activityType' => $activity->getActivityType()?->getName() ?? '—',
            'duration' => ActivityDuration::Other === $activity->getDuration()
                ? ($activity->getDurationOther() ?? ActivityDuration::Other->label())
                : ($activity->getDuration()?->label() ?? '—'),
        ];
    }

    /**
     * An activity as a read-only row on another screen's list (the branch,
     * project and program pages): the date opens it, volunteer, project and
     * program their pages,
     * and a future date is tagged Planned, as on /reports/volunteers.
     *
     * @param \Closure(string, array<string, mixed>): string $url generateUrl(...)
     *
     * @return array{cells: array<string, string>, links: array<string, string>, badges: array<string, string>}
     */
    public static function linkedRow(Activity $activity, \DateTimeImmutable $today, \Closure $url): array
    {
        $date = $activity->getDate();

        return [
            'cells' => self::cells($activity),
            'links' => [
                'date' => $url('activity_edit', ['id' => $activity->getId()]),
                'volunteer' => $url('volunteer_show', ['id' => $activity->getVolunteer()?->getId()]),
                'project' => $url('project_show', ['id' => $activity->getProject()?->getId()]),
                'program' => $url('program_show', ['id' => $activity->getProgram()?->getId()]),
            ],
            'badges' => null !== $date && $date > $today ? ['date' => 'Planned'] : [],
        ];
    }

    /**
     * An id from the query string (`?volunteer=`, `?program=`, `?branch=`,
     * `?project=`),
     * read the way ListPaginator reads its own params: through query->all(),
     * because InputBag::get() throws on `?volunteer[]=1` and getInt() throws
     * on `?volunteer=abc` (ADR 0023). Anything unusable — blank,
     * non-numeric, an array — is null, so the caller applies no filter or
     * prefill rather than answering 400; so is an id that no longer exists,
     * once the caller's find() comes back empty.
     */
    private function requestedId(Request $request, string $key): ?int
    {
        $raw = $request->query->all()[$key] ?? null;

        return is_scalar($raw) && (int) $raw >= 1 ? (int) $raw : null;
    }

    /** The index's `?volunteer=<id>` filter, and the batch form's prefill. */
    private function requestedVolunteer(Request $request): ?Volunteer
    {
        $id = $this->requestedId($request, 'volunteer');

        return null === $id ? null : $this->volunteers->find($id);
    }

    /** The index's `?program=<id>` filter, linked from /reports/volunteers' program tab, and the batch form's prefill from /matches. */
    private function requestedProgram(Request $request): ?Program
    {
        $id = $this->requestedId($request, 'program');

        return null === $id ? null : $this->programs->find($id);
    }

    /** The index's `?branch=<id>` filter. */
    private function requestedBranch(Request $request): ?Branch
    {
        $id = $this->requestedId($request, 'branch');

        return null === $id ? null : $this->branches->find($id);
    }

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $today = new \DateTimeImmutable('today');
        $data = new BatchActivityInput();
        // The home screen links here pre-filled: its rosters pass the day they
        // cover, and "Assign volunteers" on a quiet project passes that
        // project, so the VM lands on a form that only needs the people. A
        // volunteer's page passes that volunteer, ticked already. /matches
        // passes a program, a volunteer and a day both their stay and the
        // program cover.
        $data->date = $this->requestedDate($request) ?? $today;
        $data->program = $this->requestedProgram($request) ?? $this->soleProgramOf($this->requestedProject($request));
        $data->volunteers = $this->offerableVolunteer($this->requestedVolunteer($request));
        $form = $this->createForm(BatchActivityFormType::class, $data);
        $form->handleRequest($request);
        $sameDay = null;

        if ($form->isSubmitted() && $form->isValid()) {
            $loggedBy = $this->loggedByUser();
            $activities = [];

            foreach ($data->volunteers as $volunteer) {
                $activity = new Activity();
                $activity->setDate($data->date);
                $activity->setVolunteer($volunteer);
                $activity->setProgram($data->program);
                $activity->setActivityType($data->activityType);
                $activity->setDuration($data->duration);
                $activity->setDurationOther($data->durationOther);
                foreach ($data->escorts as $escort) {
                    $activity->addEscort($escort);
                }
                $activity->setNotes($data->notes);
                $activity->setLoggedBy($loggedBy);
                $activities[] = $activity;
            }

            // All or nothing: one volunteer without a stay that day, or staying
            // at another branch than the program's, refuses the whole batch,
            // rather than logging the others and losing them.
            if ($this->resolveStays($form, $activities) && null === $sameDay = $this->unconfirmedSameDay($request, $activities)) {
                foreach ($activities as $activity) {
                    $this->entityManager->persist($activity);
                }
                $this->entityManager->flush();

                $count = count($activities);
                $this->addFlash('success', sprintf('Logged %d %s.', $count, 1 === $count ? 'activity' : 'activities'));

                if ('add_another' === $request->request->get('save_action')) {
                    return $this->redirectToRoute('activity_new');
                }

                return $this->redirectToRoute('activity_index');
            }
        }

        return $this->render('activity/new.html.twig', [
            'form' => $form,
            'sameDay' => $sameDay,
            'todayIso' => $today->format('Y-m-d'),
            'tomorrowIso' => $today->modify('+1 day')->format('Y-m-d'),
        ], null === $sameDay ? null : new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    #[Route('/{id}/edit', name: 'edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Activity $activity): Response
    {
        // loggedBy intentionally stays untouched here — fixing a mistake
        // shouldn't silently reassign who originally logged it.
        $form = $this->createForm(ActivityFormType::class, $activity);
        $form->handleRequest($request);
        $sameDay = null;

        if ($form->isSubmitted() && $form->isValid() && $this->resolveStays($form, [$activity])
            && null === $sameDay = $this->unconfirmedSameDay($request, [$activity], $activity)) {
            $activity->touch();
            $this->entityManager->flush();

            $this->addFlash('success', 'Activity was updated.');

            return $this->redirectToRoute('activity_index');
        }

        return $this->render(
            'activity/edit.html.twig',
            ['form' => $form, 'activity' => $activity, 'sameDay' => $sameDay],
            null === $sameDay ? null : new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY),
        );
    }

    #[Route('/{id}/delete', name: 'delete', methods: ['POST'])]
    public function delete(Request $request, Activity $activity): Response
    {
        if (!$this->isCsrfTokenValid($this->csrfTokenId($activity), $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid security token — please try again.');

            return $this->redirectToRoute('activity_index');
        }

        $this->entityManager->remove($activity);
        $this->entityManager->flush();

        $this->addFlash('success', 'Activity was deleted.');

        return $this->redirectToRoute('activity_index');
    }

    /**
     * The batch form's `?date=<Y-m-d>` prefill, read through query->all() for
     * the same reason as requestedVolunteer(): InputBag::get() throws on
     * `?date[]=x`. An unusable date means today's default, not a 400.
     */
    private function requestedDate(Request $request): ?\DateTimeImmutable
    {
        $raw = $request->query->all()['date'] ?? null;
        if (!is_string($raw)) {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $raw);

        return false === $date ? null : $date;
    }

    /**
     * The batch form's `?project=<id>` prefill, from the home screen's links.
     * Anything unusable means no prefill.
     */
    private function requestedProject(Request $request): ?Project
    {
        $id = $this->requestedId($request, 'project');

        return null === $id ? null : $this->entityManager->find(Project::class, $id);
    }

    /**
     * The `?volunteer=<id>` prefill, kept only when the form offers that
     * volunteer with a current or upcoming stay — the form's default date is
     * today, so an ended stay would arrive ticked but hidden by the picker.
     *
     * @return list<Volunteer>
     */
    private function offerableVolunteer(?Volunteer $volunteer): array
    {
        if (null === $volunteer) {
            return [];
        }

        $offered = $this->volunteers->createWithCurrentOrUpcomingStayQueryBuilder()
            ->andWhere('v = :volunteer')
            ->setParameter('volunteer', $volunteer)
            ->getQuery()
            ->getOneOrNullResult();

        return $offered instanceof Volunteer ? [$offered] : [];
    }

    /**
     * The quiet-project link names a project, not a program: prefill the
     * program only when the project has exactly one, else leave the choice.
     */
    private function soleProgramOf(?Project $project): ?Program
    {
        if (null === $project) {
            return null;
        }

        $programs = $this->programs->findBy(['project' => $project], limit: 2);

        return 1 === count($programs) ? $programs[0] : null;
    }

    /**
     * Ties each activity to its volunteer's stay on the activity's date — the
     * stay is what gives an activity its branch (ADR 0026). Re-resolved on
     * every save, so a changed date or volunteer can't keep the old stay.
     *
     * Refused, each making the form invalid so render() answers 422:
     * - a volunteer with no stay that day (error on the date);
     * - a stay at another branch than the program's project (error on the
     *   program, ADR 0027);
     * - a date the program doesn't cover (error on the date) or a type it
     *   doesn't offer (error on the type), ADR 0030.
     *
     * @param FormInterface<mixed> $form
     * @param list<Activity>       $activities all sharing one date, program and type
     */
    private function resolveStays(FormInterface $form, array $activities): bool
    {
        $missing = [];
        $elsewhere = [];
        $date = null;
        $program = null;
        $activityType = null;

        foreach ($activities as $activity) {
            $date = $activity->getDate();
            $program = $activity->getProgram();
            $activityType = $activity->getActivityType();
            $branch = $program?->getProject()?->getBranch();
            $volunteer = $activity->getVolunteer();
            $name = $volunteer?->getFullName() ?? 'The volunteer';
            $stay = null === $date ? null : $volunteer?->getStayCovering($date);

            if (null === $stay) {
                $missing[] = $name;
                continue;
            }

            if ($stay->getBranch() !== $branch) {
                $elsewhere[] = sprintf('%s is staying at %s', $name, $stay->getBranch()?->getName() ?? 'another branch');
                continue;
            }

            $activity->setStay($stay);
        }

        $valid = true;

        if ([] !== $missing) {
            $form->get('date')->addError(new FormError(sprintf(
                '%s %s no stay covering %s — add one on their volunteer page first.',
                implode(', ', $missing),
                1 === count($missing) ? 'has' : 'have',
                $date?->format('j M Y') ?? 'that day',
            )));
            $valid = false;
        }

        if ([] !== $elsewhere) {
            $form->get('program')->addError(new FormError(sprintf(
                '%s — %s is a %s program, but on %s %s.',
                $program?->getProject()?->getName() ?? '?',
                $program?->getName() ?? 'This',
                $program?->getProject()?->getBranch()?->getName() ?? 'different branch\'s',
                $date?->format('j M Y') ?? 'that day',
                implode('; ', $elsewhere),
            )));
            $valid = false;
        }

        if (null !== $program && null !== $date && !$program->covers($date)) {
            $form->get('date')->addError(new FormError(sprintf(
                '%s doesn\'t run on %s.',
                $program->getName(),
                $date->format('j M Y'),
            )));
            $valid = false;
        }

        if (null !== $program && null !== $activityType && !$program->offers($activityType)) {
            $form->get('activityType')->addError(new FormError(sprintf(
                '%s doesn\'t offer %s.',
                $program->getName(),
                $activityType->getName(),
            )));
            $valid = false;
        }

        return $valid;
    }

    /**
     * A warning, never a refusal: a volunteer may well do a morning and an
     * afternoon session. When a volunteer in the batch already has an
     * activity that day, the form comes back (422) listing them, with a "Log
     * anyway" box. Ticking it posts the ids of the activities it was shown,
     * so a changed date or volunteer list warns afresh rather than riding on
     * an old confirmation.
     *
     * @param list<Activity> $activities all sharing one date
     *
     * @return array{key: string, lines: list<string>}|null null when there is nothing left to confirm
     */
    private function unconfirmedSameDay(Request $request, array $activities, ?Activity $except = null): ?array
    {
        $date = ($activities[0] ?? null)?->getDate();
        $volunteers = array_values(array_filter(array_map(static fn(Activity $activity): ?Volunteer => $activity->getVolunteer(), $activities)));
        $booked = null === $date ? [] : $this->activities->findSameDay($volunteers, $date, $except);
        if ([] === $booked) {
            return null;
        }

        $key = implode(',', array_map(static fn(Activity $activity): int => (int) $activity->getId(), $booked));
        $confirmed = $request->request->all()['confirm_same_day'] ?? null;
        if (is_scalar($confirmed) && (string) $confirmed === $key) {
            return null;
        }

        return ['key' => $key, 'lines' => array_map(fn(Activity $activity): string => sprintf(
            '%s already has %s in %s (%s)',
            $activity->getVolunteer()?->getFullName() ?? 'The volunteer',
            $activity->getActivityType()?->getName() ?? 'an activity',
            $activity->getProgram()?->getName() ?? 'another program',
            self::cells($activity)['duration'],
        ), $booked)];
    }

    private function loggedByUser(): ?User
    {
        $user = $this->getUser();

        return $user instanceof User ? $user : null;
    }

    private function csrfTokenId(Activity $activity): string
    {
        return 'delete-activity-' . $activity->getId();
    }
}
