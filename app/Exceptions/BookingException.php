<?php

namespace App\Exceptions;

use Exception;

// Exception "métier" : une réservation refusée pour une raison normale (pas un bug).
// Son message est destiné au visiteur.
class BookingException extends Exception
{
    // Constructeurs nommés : "static" = appelé sur la classe, sans instance (BookingException::courseStarted())
    public static function courseStarted(): self
    {
        return new self('Ce cours a déjà commencé, il n\'est plus possible de réserver.');
    }

    public static function alreadyBooked(): self
    {
        return new self('Cette adresse email est déjà inscrite à ce cours.');
    }

    // Le compte a déjà une réservation pour ce cours (même si elle a été faite avec une autre adresse)
    public static function alreadyBookedWithAccount(): self
    {
        return new self('Vous êtes déjà inscrit(e) à ce cours.');
    }

    // Invités seulement sur des places libres (jamais en liste d'attente) : le groupe entier doit tenir.
    // $free : places encore libres au moment de la réservation (sous verrou)
    public static function notEnoughPlacesForGuests(int $free): self
    {
        return new self(match (true) {
            $free === 0 => 'Ce cours est complet : vous pouvez rejoindre la liste d\'attente, mais sans ajouter de personne (une personne ajoutée a toujours une place confirmée).',
            $free === 1 => 'Il ne reste qu\'une place : vous pouvez réserver pour vous, mais pas ajouter de personne.',
            // $free - 1 : une des places libres est pour la personne qui réserve
            default => "Il ne reste que {$free} places : vous pouvez ajouter au maximum ".($free - 1).' personne'.($free - 1 > 1 ? 's' : '').'.',
        });
    }

    // Inscription par le coach sans email : la personne ne pourrait pas être prévenue si une place se libère
    public static function waitingListNeedsEmail(): self
    {
        return new self('Ce cours est complet : pour inscrire quelqu\'un sur la liste d\'attente, indiquez son email (la personne doit être prévenue si une place se libère).');
    }

    // Sans email, l'index unique (course_id, email) ne voit pas les doublons : on compare le prénom et le nom
    public static function alreadyBookedByName(string $name): self
    {
        return new self("{$name} est déjà inscrit(e) à ce cours.");
    }

    public static function cancellationClosed(): self
    {
        return new self('L\'annulation en ligne n\'est possible que jusqu\'à midi le jour du cours. En cas d\'urgence, contactez le coach au '.config('coach.phone.display').'.');
    }

    public static function alreadyCancelled(): self
    {
        return new self('Cette réservation a déjà été annulée.');
    }
}
