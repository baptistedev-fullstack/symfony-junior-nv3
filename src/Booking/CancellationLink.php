<?php

namespace App\Booking;

use App\Entity\Appointment;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * L'adresse qui permet d'annuler un rendez-vous sans compte : sa signature prouve qu'elle vient de nos emails.
 */
final readonly class CancellationLink
{
    public function __construct(
        private UrlGeneratorInterface $urlGenerator,
        private UriSigner $signer,
    ) {
    }

    /**
     * La signature couvre aussi le protocole, l'hôte et le port. Dans le worker, ils viennent de DEFAULT_URI,
     * qui doit donc être l'adresse réelle du site.
     */
    public function for(Appointment $appointment): string
    {
        $url = $this->urlGenerator->generate('app_cancellation', ['id' => $appointment->getId()], UrlGeneratorInterface::ABSOLUTE_URL);

        // Un rendez-vous commencé ne s'annule plus.
        return $this->signer->sign($url, $appointment->getStartsAt());
    }
}
