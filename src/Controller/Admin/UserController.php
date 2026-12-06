<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\ApiAccess;
use App\Entity\User;
use App\Export\ListExport;
use App\Form\UserFormType;
use App\Mcp\MikonoTools;
use App\Pagination\ListPaginator;
use App\Repository\ApiAccessRepository;
use App\Repository\UserRepository;
use App\Security\ApiAccessRecorder;
use App\Usage\UserTimeline;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/users', name: 'user_')]
#[IsGranted('ROLE_ADMIN')]
final class UserController extends AbstractController
{
    private const int MCP_READS_SHOWN = 20;

    /**
     * Column key => DQL field(s) for the index's sortable headers; the map is
     * the whitelist. Role is absent on purpose — it's derived from the `roles`
     * JSON array via isAdmin(), not a column, so there is nothing to ORDER BY.
     * See ADR 0011.
     *
     * @var array<string, non-empty-list<string>>
     */
    private const array SORT_MAP = [
        'name' => ['u.fullName'],
        'email' => ['u.email'],
        'status' => ['u.isActive'],
    ];

    /** @var list<array{key: string, label: string}> */
    private const array COLUMNS = [
        ['key' => 'name', 'label' => 'Name'],
        ['key' => 'email', 'label' => 'Email'],
        ['key' => 'role', 'label' => 'Role'],
        ['key' => 'status', 'label' => 'Status'],
    ];

    public function __construct(
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly ListPaginator $paginator,
        private readonly UserTimeline $timeline,
        private readonly ApiAccessRepository $apiAccesses,
    ) {}

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $pagination = $this->paginator->paginateQuery($this->listQueryBuilder($request), User::class, $request);

        $rows = [];
        foreach ($pagination as $user) {
            $rows[] = [
                'cells' => $this->cells($user),
                'links' => ['name' => $this->generateUrl('user_show', ['id' => $user->getId()])],
                'actions' => [
                    ['label' => 'View', 'url' => $this->generateUrl('user_show', ['id' => $user->getId()])],
                    ['label' => 'Edit', 'url' => $this->generateUrl('user_edit', ['id' => $user->getId()])],
                    [
                        'label' => 'Delete',
                        'url' => $this->generateUrl('user_delete', ['id' => $user->getId()]),
                        'method' => 'post',
                        'confirm' => sprintf('Delete %s?', $user->getFullName()),
                        'csrfTokenId' => $this->csrfTokenId($user),
                    ],
                ],
            ];
        }

        return $this->render('user/index.html.twig', [
            'columns' => self::COLUMNS,
            'rows' => $rows,
            'pagination' => $pagination,
            'sortState' => $this->paginator->sortState($request, self::SORT_MAP),
        ]);
    }

    #[Route('/export.{format}', name: 'export', requirements: ['format' => 'csv|xlsx'], defaults: ['format' => 'csv'], methods: ['GET'])]
    public function export(Request $request, string $format): StreamedResponse
    {
        return ListExport::response('users', $format, self::COLUMNS, (function () use ($request): \Generator {
            /** @var User $user */
            foreach ($this->listQueryBuilder($request)->getQuery()->toIterable() as $user) {
                yield $this->cells($user);
            }
        })());
    }

    /**
     * The one query behind both the index and its export.
     */
    private function listQueryBuilder(Request $request): QueryBuilder
    {
        $queryBuilder = $this->users->createOrderedByNameQueryBuilder();
        $this->paginator->applySort($queryBuilder, $request, self::SORT_MAP);

        return $queryBuilder;
    }

    /**
     * @return array<string, string>
     */
    private function cells(User $user): array
    {
        return [
            'name' => $user->getFullName(),
            'email' => $user->getEmail(),
            'role' => $user->isAdmin() ? 'Admin' : 'Volunteer Manager',
            'status' => $user->isActive() ? 'Active' : 'Deactivated',
        ];
    }

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $user = new User();
        $form = $this->createForm(UserFormType::class, $user, ['password_required' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $user->setPassword($this->passwordHasher->hashPassword($user, $form->get('plainPassword')->getData()));
            $this->entityManager->persist($user);
            $this->entityManager->flush();

            $this->addFlash('success', sprintf('%s was added.', $user->getFullName()));

            return $this->redirectToRoute('user_index');
        }

        return $this->render('user/new.html.twig', ['form' => $form]);
    }

    /** @return array{cells: array{at: string, assistant: string, read: string}, links: array<string, string>} */
    private function mcpReadRow(ApiAccess $access): array
    {
        $isRecord = 1 === preg_match('#^/api/([a-z_]+)/(\d+)#', $access->getPath(), $match) && isset(MikonoTools::SCREENS[$match[1]]);

        return [
            'cells' => ['at' => $access->getOccurredAt()->format('j M Y, H:i'), 'assistant' => $access->getAssistant(), 'read' => substr($access->getPath(), 5)],
            'links' => $isRecord ? ['read' => $this->generateUrl(MikonoTools::SCREENS[$match[1]], ['id' => (int) $match[2]])] : [],
        ];
    }

    #[Route('/{id}', name: 'show', methods: ['GET'])]
    public function show(User $user): Response
    {
        $rows = array_map(
            static fn(array $entry): array => [
                'cells' => [
                    'at' => $entry['at']->format('j M Y, H:i'),
                    'event' => $entry['event'],
                    'details' => $entry['details'],
                ],
                'links' => null === $entry['url'] ? [] : ['details' => $entry['url']],
            ] + ($entry['failed'] ? ['tone' => 'warning'] : []),
            $this->timeline->build($user),
        );

        return $this->render('user/show.html.twig', [
            'mcpReadCount' => $this->apiAccesses->countMcpReadsBy($user->getEmail()),
            'mcpReadLimit' => self::MCP_READS_SHOWN,
            'mcpReadColumns' => [
                ['key' => 'at', 'label' => 'When'],
                ['key' => 'assistant', 'label' => 'Assistant'],
                ['key' => 'read', 'label' => 'Read'],
            ],
            'mcpReadRows' => array_map($this->mcpReadRow(...), $this->apiAccesses->findMcpReadsBy($user->getEmail(), self::MCP_READS_SHOWN)),
            'mcpRetentionDays' => ApiAccessRecorder::RETENTION_DAYS,
            'user_account' => $user,
            'activityCount' => $this->users->countReferencingActivities($user),
            'columns' => [
                ['key' => 'at', 'label' => 'When'],
                ['key' => 'event', 'label' => 'What'],
                ['key' => 'details', 'label' => 'Details'],
            ],
            'rows' => $rows,
            'limit' => UserTimeline::LIMIT,
        ]);
    }

    #[Route('/{id}/edit', name: 'edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, User $user): Response
    {
        $form = $this->createForm(UserFormType::class, $user, ['password_required' => false]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($plainPassword = $form->get('plainPassword')->getData()) {
                $user->setPassword($this->passwordHasher->hashPassword($user, $plainPassword));
            }
            $user->touch();
            $this->entityManager->flush();

            $this->addFlash('success', sprintf('%s was updated.', $user->getFullName()));

            return $this->redirectToRoute('user_index');
        }

        return $this->render('user/edit.html.twig', ['form' => $form, 'user_account' => $user]);
    }

    #[Route('/{id}/delete', name: 'delete', methods: ['POST'])]
    public function delete(Request $request, User $user): Response
    {
        if (!$this->isCsrfTokenValid($this->csrfTokenId($user), $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid security token — please try again.');

            return $this->redirectToRoute('user_index');
        }

        if ($user === $this->getUser()) {
            $this->addFlash('error', 'You cannot delete your own account while signed in as it.');

            return $this->redirectToRoute('user_index');
        }

        $referencingCount = $this->users->countReferencingActivities($user);
        if ($referencingCount > 0) {
            $this->addFlash('error', sprintf(
                'Cannot delete %s — %d activit%s logged by them reference this account. Deactivate instead.',
                $user->getFullName(),
                $referencingCount,
                1 === $referencingCount ? 'y' : 'ies',
            ));

            return $this->redirectToRoute('user_index');
        }

        // Their added/edited records survive, unattributed (ADR 0043).
        $this->entityManager->wrapInTransaction(function () use ($user): void {
            $this->users->detachAuthorship($user);
            $this->entityManager->remove($user);
        });

        $this->addFlash('success', sprintf('%s was deleted.', $user->getFullName()));

        return $this->redirectToRoute('user_index');
    }

    private function csrfTokenId(User $user): string
    {
        return 'delete-user-' . $user->getId();
    }
}
