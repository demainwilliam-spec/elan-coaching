<?php

namespace App\Http\Controllers\Coach;

use App\Actions\BookCourse;
use App\Actions\CancelBooking;
use App\Enums\BookingStatus;
use App\Exceptions\BookingException;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Client;
use App\Models\Course;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

// Les inscrits d'un cours, côté coach (à ne pas confondre avec App\Http\Controllers\BookingController, côté public)
class BookingController extends Controller
{
    public function index(Course $course): View
    {
        return view('coach.bookings.index', [
            'course' => $course,
            // Par nom de famille : la collation de MariaDB ignore les majuscules et les accents (É rangé avec E)
            // with() : titulaires et invités chargés en 2 requêtes au total, au lieu d'une par ligne (problème « N+1 »)
            'confirmed' => $course->bookings()
                ->where('status', BookingStatus::Confirmed)
                ->with(['holder', 'guests'])
                ->orderBy('last_name')
                ->orderBy('first_name')
                ->get(),
            // Par ordre d'arrivée : c'est lui qui décide qui reçoit la prochaine place libre
            'waiting' => $course->bookings()
                ->where('status', BookingStatus::Waiting)
                ->with(['holder', 'guests']) // même ligne que les confirmés (coach.bookings.row)
                ->orderBy('id')
                ->get(),
            // Suggestions du champ Prénom : comptes confirmés (les seuls auxquels une réservation est rattachée),
            // sauf ceux déjà inscrits à ce cours. whereNotIn + sous-requête : un seul SELECT ... WHERE id NOT IN (SELECT ...)
            // get([...]) : seulement les colonnes utiles, rien d'autre n'est écrit dans la page
            'clients' => Client::whereNotNull('email_verified_at')
                ->whereNotIn('id', $course->bookings()->whereNotNull('client_id')->select('client_id'))
                ->orderBy('first_name')
                ->orderBy('last_name')
                ->get(['first_name', 'last_name', 'email']),
        ]);
    }

    public function store(Request $request, Course $course, BookCourse $bookCourse): RedirectResponse
    {
        $validated = $request->validate([
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100',
            // nullable : email facultatif (personne sans compte ni adresse). Un champ vide arrive à null
            // (middleware ConvertEmptyStringsToNull de Laravel), les autres règles sont alors ignorées
            'email' => 'nullable|email:rfc,filter|max:254',
        ], [
            'first_name.required' => 'Indiquez le prénom.',
            'last_name.required' => 'Indiquez le nom de famille.',
            'email.email' => 'Cette adresse email n\'est pas valide.',
        ]);

        try {
            // Mêmes règles qu'une réservation en ligne (places, doublon, mail avec lien d'annulation) ;
            // sans email : place libre obligatoire et aucun mail
            $booking = $bookCourse->handle($course, $validated['first_name'], $validated['last_name'], $validated['email'] ?? null);
        } catch (BookingException $e) {
            return back()->withErrors(['email' => $e->getMessage()])->withInput();
        }

        $status = $booking->status === BookingStatus::Confirmed
            ? 'place confirmée'
            : "liste d'attente, n°{$booking->waitingPosition()}";

        $mail = $booking->hasEmail()
            ? 'Un mail de confirmation est envoyé.'
            : 'Aucun mail (pas d\'adresse) : prévenez-la vous-même si le cours change.';

        return back()->with('status', "{$booking->name} inscrit(e) : {$status}. {$mail}");
    }

    public function destroy(Booking $booking, CancelBooking $cancelBooking): RedirectResponse
    {
        $holder = $booking->holder; // lu avant le retrait : pour un invité, c'est son titulaire qui est prévenu

        try {
            // byCoach: true → argument nommé : pas de limite d'heure, et la personne est prévenue par mail
            $promoted = $cancelBooking->handle($booking, byCoach: true);
        } catch (BookingException $e) {
            return back()->with('status', $e->getMessage()); // déjà retiré (double clic)
        }

        // Absent retiré après le cours : aucun mail n'est parti (cf. CancelBooking)
        if ($booking->course->hasEnded()) {
            return back()->with('status', "{$booking->name} est retiré(e) de ce cours terminé, sans mail. Son compteur de cours est à jour.");
        }

        $message = match (true) {
            $booking->hasEmail() => "{$booking->name} est retiré(e) du cours et prévenu(e) par mail.",
            $holder !== null => "{$booking->name} est retiré(e) du cours. {$holder->name}, qui l'avait ajouté(e), est prévenu(e) par mail.",
            default => "{$booking->name} est retiré(e) du cours, sans mail (pas d'adresse).",
        };
        if ($promoted !== null) {
            $message .= " {$promoted->name} passe de la liste d'attente à une place confirmée.";
        }

        return back()->with('status', $message);
    }
}
