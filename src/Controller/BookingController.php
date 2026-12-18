<?php

namespace App\Controller;

use App\Booking\Booker;
use App\Booking\BookingData;
use App\Booking\Slot;
use App\Booking\SlotCalendar;
use App\Booking\SlotTaken;
use App\Form\BookingType;
use App\Repository\AppointmentRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use Symfony\Component\Routing\Attribute\Route;

final class BookingController extends AbstractController
{
    public function __construct(
        private readonly SlotCalendar $calendar,
        private readonly AppointmentRepository $appointments,
    ) {
    }

    #[Route('/', name: 'app_booking_index', methods: ['GET'])]
    public function index(): Response
    {
        $slots = $this->calendar->upcoming();
        $taken = $this->takenKeys($slots[0], $slots[\count($slots) - 1]);

        // Un jour complet reste dans la liste, sans créneau : la page dit qu'il est complet.
        $days = [];
        foreach ($slots as $slot) {
            $day = $slot->local()->format('Y-m-d');
            $days[$day] ??= ['date' => $slot->local(), 'slots' => []];
            if (!\in_array($slot->key(), $taken, true)) {
                $days[$day]['slots'][] = $slot;
            }
        }

        return $this->render('booking/index.html.twig', ['days' => $days]);
    }

    /**
     * Dans l'ordre : créneau inconnu 404, créneau déjà pris 409 (en GET aussi : inutile de remplir
     * un formulaire qui serait refusé), saisie invalide 422.
     *
     * Les envois sont limités : sinon, n'importe qui ferait envoyer des emails à un inconnu.
     */
    #[Route('/reserver/{slot}', name: 'app_booking_new', methods: ['GET', 'POST'])]
    #[RateLimit('booking', key: static function (array $args, Request $request): string {
        // La clé par défaut ajoute le chemin de la page : chaque créneau aurait sa propre limite.
        // Comme elle, on compte un visiteur en IPv6 par réseau /64 : il peut y changer d'adresse à volonté.
        $ip = $request->getClientIp() ?? 'unknown';

        return str_contains($ip, ':') ? IpUtils::anonymize($ip, 0, 8) : $ip;
    }, methods: 'POST')]
    public function new(Request $request, string $slot, Booker $booker): Response
    {
        $slot = $this->calendar->find($slot) ?? throw $this->createNotFoundException('Créneau inconnu.');

        // Cette lecture évite un formulaire inutile, mais ne garantit rien : une autre réservation peut arriver
        // juste après. Seul l'index unique de la base décide, dans Booker.
        if ([] !== $this->takenKeys($slot, $slot)) {
            return $this->slotTaken($slot);
        }

        $data = new BookingData();
        $form = $this->createForm(BookingType::class, $data);
        $form->handleRequest($request);
        // Un POST sans formulaire n'est pas « soumis » pour Symfony : on le traite comme un envoi vide (422).
        if ($request->isMethod('POST') && !$form->isSubmitted()) {
            $form->submit(null);
        }

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $booker->book($slot, $data);
            } catch (SlotTaken) {
                return $this->slotTaken($slot);
            }

            return $this->redirectToRoute('app_booking_booked', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('booking/new.html.twig', ['slot' => $slot, 'form' => $form]);
    }

    /**
     * La même page pour tout le monde, sans donnée personnelle : on peut la recharger ou la garder ouverte.
     */
    #[Route('/reservation-enregistree', name: 'app_booking_booked', methods: ['GET'])]
    public function booked(): Response
    {
        return $this->render('booking/booked.html.twig');
    }

    /**
     * Ne lit rien en base : après SlotTaken, l'EntityManager est fermé.
     */
    private function slotTaken(Slot $slot): Response
    {
        return $this->render('booking/new.html.twig', ['slot' => $slot, 'form' => null], new Response(status: Response::HTTP_CONFLICT));
    }

    /**
     * @return list<string> Clés des créneaux pris, du premier au dernier inclus
     */
    private function takenKeys(Slot $first, Slot $last): array
    {
        $starts = $this->appointments->takenStarts($first->startsAt, $last->startsAt->modify('+1 second'));

        return array_map(static fn ($start): string => (new Slot($start))->key(), $starts);
    }
}
