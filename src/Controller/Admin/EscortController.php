<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Escort;
use App\Export\ListExport;
use App\Form\EscortFormType;
use App\Pagination\ListPaginator;
use App\Repository\EscortRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/escorts', name: 'escort_')]
final class EscortController extends AbstractController
{
    /**
     * Column key => DQL field(s) for the index's sortable headers; the map is
     * the whitelist. See ADR 0011.
     *
     * @var array<string, non-empty-list<string>>
     */
    private const array SORT_MAP = [
        'name' => ['e.name'],
        'status' => ['e.isActive'],
    ];

    /** @var list<array{key: string, label: string}> */
    private const array COLUMNS = [
        ['key' => 'name', 'label' => 'Name'],
        ['key' => 'status', 'label' => 'Status'],
    ];

    public function __construct(
        private readonly EscortRepository $escorts,
        private readonly EntityManagerInterface $entityManager,
        private readonly ListPaginator $paginator,
    ) {}

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $pagination = $this->paginator->paginateQuery($this->listQueryBuilder($request), Escort::class, $request);

        $rows = [];
        foreach ($pagination as $escort) {
            $rows[] = [
                'cells' => $this->cells($escort),
                'actions' => [
                    ['label' => 'Edit', 'url' => $this->generateUrl('escort_edit', ['id' => $escort->getId()])],
                    [
                        'label' => 'Delete',
                        'url' => $this->generateUrl('escort_delete', ['id' => $escort->getId()]),
                        'method' => 'post',
                        'confirm' => sprintf('Delete %s?', $escort->getName()),
                        'csrfTokenId' => $this->csrfTokenId($escort),
                    ],
                ],
            ];
        }

        return $this->render('escort/index.html.twig', [
            'columns' => self::COLUMNS,
            'rows' => $rows,
            'pagination' => $pagination,
            'sortState' => $this->paginator->sortState($request, self::SORT_MAP),
        ]);
    }

    #[Route('/export.{format}', name: 'export', requirements: ['format' => 'csv|xlsx'], defaults: ['format' => 'csv'], methods: ['GET'])]
    public function export(Request $request, string $format): StreamedResponse
    {
        return ListExport::response('escorts', $format, self::COLUMNS, (function () use ($request): \Generator {
            /** @var Escort $escort */
            foreach ($this->listQueryBuilder($request)->getQuery()->toIterable() as $escort) {
                yield $this->cells($escort);
            }
        })());
    }

    /**
     * The one query behind both the index and its export.
     */
    private function listQueryBuilder(Request $request): QueryBuilder
    {
        $queryBuilder = $this->escorts->createOrderedByNameQueryBuilder();
        $this->paginator->applySort($queryBuilder, $request, self::SORT_MAP);

        return $queryBuilder;
    }

    /**
     * @return array<string, string>
     */
    private function cells(Escort $escort): array
    {
        return [
            'name' => $escort->getName(),
            'status' => $escort->isActive() ? 'Active' : 'Inactive',
        ];
    }

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $escort = new Escort();
        $form = $this->createForm(EscortFormType::class, $escort);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($escort);
            $this->entityManager->flush();

            $this->addFlash('success', sprintf('%s was added.', $escort->getName()));

            return $this->redirectToRoute('escort_index');
        }

        return $this->render('escort/new.html.twig', ['form' => $form]);
    }

    #[Route('/{id}/edit', name: 'edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Escort $escort): Response
    {
        $form = $this->createForm(EscortFormType::class, $escort);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();

            $this->addFlash('success', sprintf('%s was updated.', $escort->getName()));

            return $this->redirectToRoute('escort_index');
        }

        return $this->render('escort/edit.html.twig', ['form' => $form, 'escort' => $escort]);
    }

    #[Route('/{id}/delete', name: 'delete', methods: ['POST'])]
    public function delete(Request $request, Escort $escort): Response
    {
        if (!$this->isCsrfTokenValid($this->csrfTokenId($escort), $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid security token — please try again.');

            return $this->redirectToRoute('escort_index');
        }

        $referencingCount = $this->escorts->countReferencingActivities($escort);
        if ($referencingCount > 0) {
            $this->addFlash('error', sprintf(
                'Cannot delete %s — %d activit%s use%s it.',
                $escort->getName(),
                $referencingCount,
                1 === $referencingCount ? 'y' : 'ies',
                1 === $referencingCount ? 's' : '',
            ));

            return $this->redirectToRoute('escort_index');
        }

        $this->entityManager->remove($escort);
        $this->entityManager->flush();

        $this->addFlash('success', sprintf('%s was deleted.', $escort->getName()));

        return $this->redirectToRoute('escort_index');
    }

    private function csrfTokenId(Escort $escort): string
    {
        return 'delete-escort-' . $escort->getId();
    }
}
