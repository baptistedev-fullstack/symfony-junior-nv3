<?php

namespace App\Entity;

use App\Repository\AppointmentRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Clock\DatePoint;

// Un seul rendez-vous actif par créneau : la base le garantit, même pour deux réservations simultanées.
// Un rendez-vous annulé libère son créneau.
#[ORM\Entity(repositoryClass: AppointmentRepository::class)]
#[ORM\UniqueConstraint(name: 'appointment_active_slot', columns: ['starts_at'], options: ['where' => '(cancelled_at IS NULL)'])]
class Appointment
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private DatePoint $startsAt;

    #[ORM\Column]
    private DatePoint $createdAt;

    #[ORM\Column(nullable: true)]
    private ?DatePoint $cancelledAt = null;

    public function __construct(
        #[ORM\Column(length: 100)]
        private string $name,
        #[ORM\Column(length: 180)]
        private string $email,
        DatePoint $startsAt,
        DatePoint $createdAt,
    ) {
        // Doctrine enregistre l'heure sans fuseau : on convertit une fois pour toutes en UTC.
        $this->startsAt = $startsAt->setTimezone(new \DateTimeZone('UTC'));
        $this->createdAt = $createdAt->setTimezone(new \DateTimeZone('UTC'));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getStartsAt(): DatePoint
    {
        return $this->startsAt;
    }

    public function getCreatedAt(): DatePoint
    {
        return $this->createdAt;
    }

    public function getCancelledAt(): ?DatePoint
    {
        return $this->cancelledAt;
    }

    public function isCancelled(): bool
    {
        return null !== $this->cancelledAt;
    }

    /**
     * Rend false si le rendez-vous était déjà annulé : la première date est conservée, et l'appelant sait que rien n'a changé.
     */
    public function cancel(DatePoint $now): bool
    {
        if ($this->isCancelled()) {
            return false;
        }

        $this->cancelledAt = $now->setTimezone(new \DateTimeZone('UTC'));

        return true;
    }
}
