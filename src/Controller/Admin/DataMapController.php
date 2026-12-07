<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Two static admin pages: the data model explained for non-developer admins
 * (/datamap), and the infrastructure and software architecture for the next
 * maintainer (/datamap/architecture). Both are hand-written.
 */
#[IsGranted('ROLE_ADMIN')]
final class DataMapController extends AbstractController
{
    #[Route('/datamap', name: 'datamap_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('datamap/index.html.twig');
    }

    #[Route('/datamap/architecture', name: 'datamap_architecture', methods: ['GET'])]
    public function architecture(): Response
    {
        return $this->render('datamap/architecture.html.twig');
    }
}
