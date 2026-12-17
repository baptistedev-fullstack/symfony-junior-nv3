<?php

namespace App\Controller;

use App\Booking\Booker;
use App\Booking\Slot;
use App\Repository\AppointmentRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\IsSignatureValid;
use Symfony\Component\Routing\Attribute\Route;

final class CancellationController extends AbstractController
{
    /**
     * Un GET ne change rien : les messageries et les antivirus ouvrent les liens tout seuls. Seul le bouton annule.
     *
     * L'attribut vérifie la signature en GET et en POST, avant toute lecture en base : lien faux ou incomplet 404,
     * lien expiré 403. Il remplace le jeton CSRF : un autre site ne peut pas deviner l'adresse signée.
     */
    #[Route('/annuler/{id}', name: 'app_cancellation', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsSignatureValid]
    public function cancel(Request $request, int $id, AppointmentRepository $appointments, Booker $booker): Response
    {
        $appointment = $appointments->find($id) ?? throw $this->createNotFoundException('Rendez-vous supprimé.');

        if ($request->isMethod('POST') && $booker->cancel($appointment)) {
            return $this->redirectToRoute('app_cancellation_done', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('cancellation/confirm.html.twig', [
            'slot' => new Slot($appointment->getStartsAt()),
            'cancelled' => $appointment->isCancelled(),
        ]);
    }

    /**
     * La même page pour tout le monde, comme après une réservation.
     */
    #[Route('/rendez-vous-annule', name: 'app_cancellation_done', methods: ['GET'])]
    public function done(): Response
    {
        return $this->render('cancellation/done.html.twig');
    }
}
