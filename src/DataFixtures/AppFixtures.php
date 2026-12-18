<?php

namespace App\DataFixtures;

use App\Booking\SlotCalendar;
use App\Entity\Appointment;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\DatePoint;

class AppFixtures extends Fixture
{
    /**
     * Nom, adresse, position du créneau dans le calendrier, et rendez-vous annulé ou non.
     * Aucun hasard : les positions sont fixes, seul le jour dépend de l'horloge. Adresses en example.com.
     */
    private const APPOINTMENTS = [
        ['Camille Martin', 'camille.martin@example.com', 0, false],
        ['Louis Bernard', 'louis.bernard@example.com', 3, false],
        ['Inès Dubois', 'ines.dubois@example.com', 7, true],
        ['Hugo Lefèvre', 'hugo.lefevre@example.com', 12, false],
        ['Zoé Moreau', 'zoe.moreau@example.com', 20, false],
        ['Nathan Roux', 'nathan.roux@example.com', 31, false],
    ];

    public function __construct(
        private readonly ClockInterface $clock,
        private readonly SlotCalendar $calendar,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $now = DatePoint::createFromInterface($this->clock->now());
        $slots = $this->calendar->upcoming();

        foreach (self::APPOINTMENTS as [$name, $email, $position, $cancelled]) {
            $appointment = new Appointment($name, $email, $slots[$position]->startsAt, $now);
            if ($cancelled) {
                $appointment->cancel($now);
            }
            $manager->persist($appointment);
        }

        $manager->flush();
    }
}
