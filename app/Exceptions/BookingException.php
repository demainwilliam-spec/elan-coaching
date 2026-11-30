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
        return new self('Ce cours a commencé : il n\'est plus possible d\'annuler en ligne.');
    }

    public static function alreadyCancelled(): self
    {
        return new self('Cette réservation a déjà été annulée.');
    }
}
