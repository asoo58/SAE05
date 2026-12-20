<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Gère l'affichage et la soumission du formulaire de contact public.
 */
final class ContactController extends AbstractController
{
    #[Route('/contact', name: 'app_contact', methods: ['GET', 'POST'])]
    public function index(Request $request): Response
    {
        if (!$request->isMethod('POST')) {
            return $this->render('contact/index.html.twig');
        }

        $nom = trim((string) $request->request->get('nom', ''));
        $email = trim((string) $request->request->get('email', ''));
        $message = trim((string) $request->request->get('message', ''));

        if ($nom === '' || $email === '' || $message === '') {
            $this->addFlash('error', 'Veuillez remplir tous les champs.');

            return $this->render('contact/index.html.twig');
        }

        // L'échappement XSS est automatiquement assuré par Twig lors de l'affichage du flash.
        $this->addFlash('success', sprintf('Merci %s, votre message a bien été envoyé !', $nom));

        return $this->redirectToRoute('app_contact');
    }
}
