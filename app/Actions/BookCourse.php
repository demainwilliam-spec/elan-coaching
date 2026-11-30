<?php

namespace App\Actions;

use App\Enums\BookingStatus;
use App\Exceptions\BookingException;
use App\Mail\BookingReceived;
use App\Models\Booking;
use App\Models\Client;
use App\Models\Course;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

// Action : une classe = une opération métier. Utilisable depuis un contrôleur, un test, une commande...
class BookCourse
{
    /**
     * Réserve une place (confirmée s'il en reste, sinon en liste d'attente).
     *
     * $client : le compte qui réserve (null pour un visiteur). Sans compte, la réservation est quand même
     * rattachée au compte confirmé qui a la même adresse, s'il existe (même règle que VerifyClientEmail).
     *
     * $guests : personnes sans compte inscrites en même temps (chacune a sa propre réservation, rattachée
     * à celle du titulaire par guest_of_id). Places libres dans l'ordre, les suivants en liste d'attente
     * (Booking::MAX_GUESTS au plus, contrôlé par BookingRequest).
     *
     * $email : null quand le coach inscrit une personne sans adresse (seulement sur une place libre).
     *
     * @param  list<array{first_name: string, last_name: string}>  $guests
     *
     * @throws BookingException si le cours a commencé, si l'email (ou le compte, ou le nom sans email) est déjà inscrit,
     *                          ou si le cours est complet sans email
     */
    public function handle(Course $course, string $firstName, string $lastName, ?string $email, ?Client $client = null, array $guests = []): Booking
    {
        // Email normalisé : "  Alice@Mail.com " et "alice@mail.com" sont la même personne,
        // quelle que soit la base (la collation _ci de MariaDB n'existe pas en SQLite).
        // ?: null : une chaîne vide ("" après trim) devient null, c'est-à-dire « pas d'adresse »
        $email = $email === null ? null : (Str::lower(trim($email)) ?: null);

        // ?-> : vaut null si $client est null ; ?? : sinon, on cherche un compte confirmé avec cette adresse
        // value('id') : récupère seulement la colonne id de la première ligne (ou null). Sans adresse : aucun compte
        $clientId = $client?->id
            ?? ($email === null ? null : Client::where('email', $email)->whereNotNull('email_verified_at')->value('id'));

        try {
            // Transaction : tout ce qui est dans la fonction est enregistré ensemble, ou pas du tout
            $booking = DB::transaction(function () use ($course, $firstName, $lastName, $email, $clientId, $guests) {
                // On relit le cours AVEC un verrou (SELECT ... FOR UPDATE) : toute autre réservation
                // sur ce même cours attend ici que notre transaction soit terminée
                $course = Course::whereKey($course->id)->lockForUpdate()->firstOrFail();

                if ($course->starts_at->isPast()) {
                    throw BookingException::courseStarted();
                }

                // Un compte = une place par cours, même si l'une de ses réservations porte une autre adresse
                // (ancienne adresse du compte) : l'index unique (course_id, email) ne le verrait pas
                if ($clientId !== null && $course->bookings()->where('client_id', $clientId)->exists()) {
                    throw BookingException::alreadyBookedWithAccount();
                }

                // Comptage fait sous verrou : personne ne peut ajouter de réservation entre-temps
                $confirmed = $course->bookings()->where('status', BookingStatus::Confirmed)->count();

                $free = max(0, $course->capacity - $confirmed);

                if ($email === null) {
                    // Sans adresse, la personne ne serait pas prévenue si une place se libère : place libre obligatoire
                    if ($free === 0) {
                        throw BookingException::waitingListNeedsEmail();
                    }

                    // Doublon (double clic, ou personne déjà ajoutée comme invitée) : l'index unique ne voit pas
                    // les emails vides, on compare donc les noms, sans tenir compte des majuscules ni des espaces
                    $same = fn (string $a, string $b) => Str::lower(trim($a)) === Str::lower(trim($b));
                    $duplicate = $course->bookings()->whereNull('email')->get()
                        ->contains(fn (Booking $b) => $same($b->first_name, $firstName) && $same($b->last_name, $lastName));

                    if ($duplicate) {
                        throw BookingException::alreadyBookedByName("{$firstName} {$lastName}");
                    }
                }

                $status = $free > 0
                    ? BookingStatus::Confirmed
                    : BookingStatus::Waiting;

                $booking = $course->bookings()->create([
                    'client_id' => $clientId,
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'email' => $email,
                    'status' => $status,
                ]);

                // Invités : sans compte ni email. Places dans l'ordre (demande du coach, 30/11/2026) : le titulaire
                // d'abord, puis chaque invité dans l'ordre du formulaire ; quand il n'y a plus de place libre,
                // les suivants vont en liste d'attente, derrière le titulaire (leur id plus grand fixe leur rang).
                // Créés depuis le cours (qui remplit course_id), rattachés au titulaire par guest_of_id
                $free--; // une place de moins si le titulaire en a eu une (sinon $free devient négatif : tout le monde attend)
                foreach ($guests as $guest) {
                    $course->bookings()->create([
                        'guest_of_id' => $booking->id,
                        'first_name' => $guest['first_name'],
                        'last_name' => $guest['last_name'],
                        'status' => $free > 0 ? BookingStatus::Confirmed : BookingStatus::Waiting,
                    ]);
                    $free--;
                }

                return $booking;
            });
            // Fin de la transaction : COMMIT, le verrou est libéré
        } catch (UniqueConstraintViolationException) {
            // L'index unique (course_id, email) a refusé l'INSERT : la transaction a été annulée (ROLLBACK)
            throw BookingException::alreadyBooked();
        }

        // Réserver avec son compte = activité (repousse la suppression pour inactivité)
        $client?->markActive();

        // Pas de mail si le compte rattaché a décoché « Recevoir un mail de confirmation » (Mon profil) ;
        // sans compte (inscription par le coach), le mail part toujours. ?? true : pas de compte → on envoie.
        // Sans adresse (inscription par le coach), aucun mail possible
        if ($booking->hasEmail() && ($booking->client?->booking_emails ?? true)) {
            // Mailable "ShouldQueue" : send() le place en queue, le worker (php artisan queue:work) l'enverra
            Mail::to($booking->email)->send(new BookingReceived($booking));
        }

        return $booking;
    }
}
