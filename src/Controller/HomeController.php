<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home')]
    public function index(): Response
    {
        return $this->render('home/index.html.twig', [
            'controller_name' => 'HomeController',
        ]);
    }

    #[Route('/mentions-legales', name: 'app_mentions_legales', methods: ['GET'])]
    public function mentionsLegales(): Response
    {
        return $this->render('home/mentions_legales.html.twig');
    #[Route('/documentation-api', name: 'app_api_page')]
    public function apiPage(): Response
    {
        return $this->render('home/api.html.twig');
    }

    #[Route('/documentation-api', name: 'app_api_page')]
    public function apiPage(): Response
    {
        return $this->render('home/api.html.twig');
    }
}