<?php

namespace App\Http\Controllers;

use App\Actions\BookCourse;
use App\Exceptions\BookingException;
use App\Http\Requests\BookingRequest;
use App\Models\Course;
use Illuminate\Http\RedirectResponse;

class BookingController extends Controller
{
    // Course $course : "route model binding", Laravel charge le cours dont l'id est dans l'URL (404 s'il n'existe pas)
    // BookCourse $bookCourse : injection de dépendance, Laravel crée l'objet tout seul
    public function store(BookingRequest $request, Course $course, BookCourse $bookCourse): RedirectResponse
    {
        // Forcément un compte confirmé : BookingRequest::authorize() a refusé tous les autres
        $client = $request->bookingClient();

        try {
            $booking = $bookCourse->handle($course, $client->first_name, $client->last_name, $client->email, $client, $request->guests());
        } catch (BookingException $e) {
            // Refus métier (déjà inscrit, cours commencé) : on rouvre la modale de ce cours avec le message
            return redirect('/#cours')
                ->withInput()
                ->with('booking_error', $e->getMessage());
        }

        $when = $course->starts_at->translatedFormat('l j F \à H\hi'); // ex. "mercredi 28 octobre à 18h30"

        // Noms des invités : "Bob Martin et Claire Dupont" (join : le dernier séparateur est « et »)
        $guestNames = $booking->guests->map->name->join(', ', ' et ');

        $message = match (true) {
            $booking->waitingPosition() !== null => "Le cours {$course->title} du {$when} est complet : vous êtes n°{$booking->waitingPosition()} sur la liste d'attente. Vous serez prévenu(e) par mail si une place se libère.",
            $guestNames !== '' => "C'est réservé ! Vos places pour le cours {$course->title} du {$when} sont confirmées : vous et {$guestNames}.",
            default => "C'est réservé ! Votre place pour le cours {$course->title} du {$when} est confirmée.",
        };

        // Clé "booking_success" (et pas "success") : celle-ci est déjà lue par le formulaire de contact
        return redirect('/#cours')->with('booking_success', $message);
    }
}
