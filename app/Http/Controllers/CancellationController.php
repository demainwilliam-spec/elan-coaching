<?php

namespace App\Http\Controllers;

use App\Actions\CancelBooking;
use App\Enums\BookingStatus;
use App\Exceptions\BookingException;
use App\Models\Booking;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class CancellationController extends Controller
{
    // GET : affiche seulement la page de confirmation, ne modifie rien
    // (les messageries et antivirus ouvrent les liens des mails tout seuls)
    public function show(Booking $booking): View|RedirectResponse
    {
        // Invité : son jeton n'est jamais envoyé par mail, sa place se gère depuis la page du titulaire
        if ($booking->holder !== null) {
            return to_route('bookings.cancel', $booking->holder->cancel_token);
        }

        return view('bookings.cancel', ['booking' => $booking]);
    }

    // POST : l'annulation réelle, déclenchée par un bouton de la page
    // (« Tout annuler » avec le jeton du titulaire, ou « Annuler sa place » avec le jeton d'un invité)
    public function destroy(Booking $booking, CancelBooking $cancelBooking): RedirectResponse
    {
        // Lus avant l'annulation : ensuite, les réservations n'existent plus en base
        $holder = $booking->holder; // null sauf pour un invité
        $guestNames = $booking->guests->map->name->join(', ', ' et ');

        try {
            $cancelBooking->handle($booking);
        } catch (BookingException $e) {
            // Retour sur la page de confirmation (celle du titulaire pour un invité)
            return to_route('bookings.cancel', ($holder ?? $booking)->cancel_token)->with('cancel_error', $e->getMessage());
        }

        $course = $booking->course;
        $when = $course->starts_at->translatedFormat('l j F \à H\hi');

        // Un invité : retour sur la page du titulaire, qui montre le groupe à jour
        if ($holder !== null) {
            return to_route('bookings.cancel', $holder->cancel_token)
                ->with('cancel_success', "La place de {$booking->name} au cours {$course->title} du {$when} est annulée.");
        }

        $message = match (true) {
            $guestNames !== '' => "Vos réservations (vous et {$guestNames}) au cours {$course->title} du {$when} sont annulées.",
            $booking->status === BookingStatus::Confirmed => "Votre réservation au cours {$course->title} du {$when} est annulée.",
            default => "Votre inscription sur la liste d'attente au cours {$course->title} du {$when} est annulée.",
        };

        // Annulation depuis « Mon compte » (client connecté, propriétaire de la réservation) : retour à son compte
        if ($booking->client_id !== null && Auth::guard('client')->id() === $booking->client_id) {
            return to_route('account.show')->with('account_success', $message);
        }

        return redirect('/#cours')->with('booking_success', $message);
    }
}
