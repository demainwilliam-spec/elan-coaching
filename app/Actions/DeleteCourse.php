<?php

namespace App\Actions;

use App\Mail\CourseCancelled;
use App\Models\Course;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class DeleteCourse
{
    /**
     * Supprime un cours (et ses réservations, par cascade) et prévient chaque inscrit par mail.
     *
     * @return int le nombre de mails envoyés (un par groupe : le titulaire est prévenu pour ses invités)
     */
    public function handle(Course $course, ?string $coachMessage): int
    {
        return DB::transaction(function () use ($course, $coachMessage) {
            // Verrou : aucune réservation ne peut arriver pendant la suppression (elle ne serait pas prévenue)
            $course = Course::whereKey($course->id)->lockForUpdate()->firstOrFail();
            // Lus AVANT la suppression ; seulement ceux qui ont une adresse (les invités sont cités
            // dans le mail de leur titulaire). with('guests') : les invités de tous en une requête
            $bookings = $course->bookings()->whereNotNull('email')->with('guests')->get();

            $when = ucfirst($course->starts_at->translatedFormat('l j F \à H\hi'));

            foreach ($bookings as $booking) {
                // Valeurs simples, pas de modèle : elles survivront à la suppression
                Mail::to($booking->email)->send(new CourseCancelled(
                    $booking->first_name, $course->title, $when, $course->location, $coachMessage,
                    $booking->guests->map->name->join(', ', ' et ') ?: null, // ?: null : chaîne vide → null
                ));
            }

            // cascadeOnDelete (migration bookings) : la base supprime aussi les réservations du cours
            $course->delete();

            return $bookings->count();
        });
    }
}
