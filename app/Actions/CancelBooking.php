<?php

namespace App\Actions;

use App\Exceptions\BookingException;
use App\Mail\BookingRemoved;
use App\Models\Booking;
use App\Models\Client;
use App\Models\Course;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class CancelBooking
{
    // Injection de dépendance par le constructeur. "= new PromoteWaiting" (PHP 8.1) : valeur par défaut,
    // pour pouvoir écrire simplement "new CancelBooking" (dans les tests par exemple)
    public function __construct(private PromoteWaiting $promoteWaiting = new PromoteWaiting)
    {
    }

    /**
     * Annule une réservation. Si elle était confirmée, la première personne en attente prend la place.
     * Annulée par le titulaire lui-même, elle emporte celles de ses invités (sinon ils resteraient inscrits
     * sans personne pour les gérer) ; chaque place libérée fait monter quelqu'un de la liste d'attente.
     *
     * @param  bool  $byCoach  retrait par le coach : sans limite d'heure (même après le cours), la personne est prévenue par mail,
     *                         et seule la personne visée est retirée (ses invités gardent leur place)
     * @return Booking|null la réservation promue, ou null si personne ne l'a été
     *
     * @throws BookingException si l'heure limite (le début du cours) est passée ou si la réservation est déjà annulée
     */
    public function handle(Booking $booking, bool $byCoach = false): ?Booking
    {
        return DB::transaction(function () use ($booking, $byCoach) {
            // Même verrou que BookCourse : réservations et annulations d'un même cours passent l'une après l'autre
            $course = Course::whereKey($booking->course_id)->lockForUpdate()->firstOrFail();

            if (! $byCoach && ! $course->cancellationIsOpen()) {
                throw BookingException::cancellationClosed();
            }

            // On relit la réservation sous verrou : une autre requête (double clic) a pu la supprimer pendant qu'on attendait
            $booking = $course->bookings()->whereKey($booking->id)->first();

            if ($booking === null) {
                throw BookingException::alreadyCancelled();
            }

            // Lus avant la suppression, pour le mail de retrait : après, le lien guest_of_id est effacé
            $holder = $booking->holder;             // le titulaire, si c'est un invité
            $guestNames = $booking->guests->map->name->all(); // ses invités, si c'est un titulaire (tableau de noms)

            // Le titulaire annule : ses invités partent avec lui, dans la même transaction (tout ou rien).
            // guests()->delete() : une seule requête DELETE ... WHERE guest_of_id = ...
            if (! $byCoach) {
                $booking->guests()->delete();
            }

            $booking->delete();

            // Cours déjà compté (absent retiré par le coach après le cours) : le compteur redescend
            if ($booking->counted_at !== null) {
                Client::whereKey($booking->client_id)->where('courses_done', '>', 0)->decrement('courses_done');
            }

            // Cours terminé : pas de mail de retrait, et la place libérée ne sert plus à personne
            if ($course->hasEnded()) {
                return null;
            }

            // Qui prévenir : la personne elle-même, ou le titulaire pour un invité (qui n'a pas d'adresse).
            // Personne sans adresse (inscrite par le coach, ou invité dont le titulaire a été retiré) : aucun mail
            $recipient = $booking->isGuest() ? $holder : $booking;

            // ?-> : si $recipient est null, l'expression vaut null (donc fausse) sans erreur
            if ($byCoach && $recipient?->hasEmail()) {
                // Valeurs simples, comme CourseCancelled : la réservation n'existera plus quand le worker enverra le mail
                Mail::to($recipient->email)->send(new BookingRemoved(
                    $recipient->first_name,
                    $course->title,
                    ucfirst($course->starts_at->translatedFormat('l j F \à H\hi')),
                    $course->location,
                    removedGuest: $booking->isGuest() ? $booking->name : null,
                    keptGuests: $guestNames,
                ));
            }

            // Place(s) confirmée(s) libérée(s) → autant de personnes en attente promues (et prévenues par mail).
            // Place en attente supprimée → aucune place libre, rien ne se passe : les suivants avancent seuls
            return $this->promoteWaiting->handle($course)->first();
        });
    }
}
