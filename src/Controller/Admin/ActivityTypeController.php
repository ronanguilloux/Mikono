<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\ActivityType;
use App\Export\ListExport;
use App\Form\ActivityTypeFormType;
use App\Pagination\ListPaginator;
use App\Repository\ActivityTypeRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/activity-types', name: 'activity_type_')]
final class ActivityTypeController extends AbstractController
{
    /**
     * Column key => DQL field(s) for the index's sortable headers; the map is
     * the whitelist. Description is absent on purpose — it's free text, and
     * ordering it surfaces nothing anyone is looking for. Being out of the map
     * is the whole opt-out: DataTable renders it as a plain header. See ADR 0011.
     *
     * @var array<string, non-empty-list<string>>
     */
    private const array SORT_MAP = [
        'name' => ['t.name'],
    ];

    /** @var list<array{key: string, label: string}> */
    private const array COLUMNS = [
        ['key' => 'name', 'label' => 'Name'],
        ['key' => 'description', 'label' => 'Description'],
    ];

    public function __construct(
        private readonly ActivityTypeRepository $activityTypes,
        private readonly EntityManagerInterface $entityManager,
        private readonly ListPaginator $paginator,
    ) {}

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $pagination = $this->paginator->paginateQuery($this->listQueryBuilder($request), ActivityType::class, $request);

        $rows = [];
        foreach ($pagination as $activityType) {
            $rows[] = [
                'cells' => $this->cells($activityType),
                'actions' => [
                    ['label' => 'Edit', 'url' => $this->generateUrl('activity_type_edit', ['id' => $activityType->getId()])],
                    [
                        'label' => 'Delete',
                        'url' => $this->generateUrl('activity_type_delete', ['id' => $activityType->getId()]),
                        'method' => 'post',
                        'confirm' => sprintf('Delete %s?', $activityType->getName()),
                        'csrfTokenId' => $this->csrfTokenId($activityType),
                    ],
                ],
            ];
        }

        return $this->render('activity_type/index.html.twig', [
            'columns' => self::COLUMNS,
            'rows' => $rows,
            'pagination' => $pagination,
            'sortState' => $this->paginator->sortState($request, self::SORT_MAP),
        ]);
    }

    #[Route('/export.{format}', name: 'export', requirements: ['format' => 'csv|xlsx'], defaults: ['format' => 'csv'], methods: ['GET'])]
    public function export(Request $request, string $format): StreamedResponse
    {
        return ListExport::response('activity-types', $format, self::COLUMNS, (function () use ($request): \Generator {
            /** @var ActivityType $activityType */
            foreach ($this->listQueryBuilder($request)->getQuery()->toIterable() as $activityType) {
                yield $this->cells($activityType);
            }
        })());
    }

    /**
     * The one query behind both the index and its export.
     */
    private function listQueryBuilder(Request $request): QueryBuilder
    {
        $queryBuilder = $this->activityTypes->createOrderedByNameQueryBuilder();
        $this->paginator->applySort($queryBuilder, $request, self::SORT_MAP);

        return $queryBuilder;
    }

    /**
     * @return array<string, string>
     */
    private function cells(ActivityType $activityType): array
    {
        return [
            'name' => $activityType->getName(),
            'description' => $activityType->getDescription() ?? '—',
        ];
    }

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $activityType = new ActivityType();
        $form = $this->createForm(ActivityTypeFormType::class, $activityType);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($activityType);
            $this->entityManager->flush();

            $this->addFlash('success', sprintf('%s was added.', $activityType->getName()));

            return $this->redirectToRoute('activity_type_index');
        }

        return $this->render('activity_type/new.html.twig', ['form' => $form]);
    }

    #[Route('/{id}/edit', name: 'edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, ActivityType $activityType): Response
    {
        $form = $this->createForm(ActivityTypeFormType::class, $activityType);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();

            $this->addFlash('success', sprintf('%s was updated.', $activityType->getName()));

            return $this->redirectToRoute('activity_type_index');
        }

        return $this->render('activity_type/edit.html.twig', ['form' => $form, 'activity_type' => $activityType]);
    }

    #[Route('/{id}/delete', name: 'delete', methods: ['POST'])]
    public function delete(Request $request, ActivityType $activityType): Response
    {
        if (!$this->isCsrfTokenValid($this->csrfTokenId($activityType), $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid security token — please try again.');

            return $this->redirectToRoute('activity_type_index');
        }

        $referencingCount = $this->activityTypes->countReferencingActivities($activityType);
        if ($referencingCount > 0) {
            $this->addFlash('error', sprintf(
                'Cannot delete %s — %d activit%s use%s it.',
                $activityType->getName(),
                $referencingCount,
                1 === $referencingCount ? 'y' : 'ies',
                1 === $referencingCount ? 's' : '',
            ));

            return $this->redirectToRoute('activity_type_index');
        }

        $programCount = $this->activityTypes->countReferencingPrograms($activityType);
        if ($programCount > 0) {
            $this->addFlash('error', sprintf(
                'Cannot delete %s — %d program%s offer%s it.',
                $activityType->getName(),
                $programCount,
                1 === $programCount ? '' : 's',
                1 === $programCount ? 's' : '',
            ));

            return $this->redirectToRoute('activity_type_index');
        }

        $this->entityManager->remove($activityType);
        $this->entityManager->flush();

        $this->addFlash('success', sprintf('%s was deleted.', $activityType->getName()));

        return $this->redirectToRoute('activity_type_index');
    }

    private function csrfTokenId(ActivityType $activityType): string
    {
        return 'delete-activity-type-' . $activityType->getId();
    }
}
