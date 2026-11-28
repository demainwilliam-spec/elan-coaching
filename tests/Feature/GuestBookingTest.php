<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Course;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Invités : personnes sans compte inscrites par un client en même temps que lui
class GuestBookingTest extends TestCase
{
    use RefreshDatabase;

    private function makeCourse(int $capacity = 5): Course
    {
        return Course::create([
            'title' => 'Cross-training',
            'location' => 'Salle de test',
            'starts_at' => now()->addDays(3)->setTime(18, 0),
            'duration_minutes' => 60,
            'capacity' => $capacity,
        ]);
    }

    public function test_un_invite_est_rattache_a_son_titulaire(): void
    {
        $course = $this->makeCourse();
        $holder = $course->bookings()->create([
            'first_name' => 'Alice', 'last_name' => 'Dupont', 'email' => 'alice@test.be', 'status' => BookingStatus::Confirmed,
        ]);
        // Deux invités sans email : l'index unique (course_id, email) ne les bloque pas (NULL ≠ NULL)
        foreach (['Bob', 'Claire'] as $firstName) {
            $course->bookings()->create([
                'guest_of_id' => $holder->id, 'first_name' => $firstName, 'last_name' => 'Martin', 'status' => BookingStatus::Confirmed,
            ]);
        }

        $this->assertSame(['Bob', 'Claire'], $holder->guests->pluck('first_name')->all());
        $guest = $holder->guests->first();
        $this->assertTrue($guest->isGuest());
        $this->assertFalse($holder->isGuest());
        $this->assertTrue($guest->holder->is($holder));
    }

    public function test_les_invites_gardent_leur_place_si_le_titulaire_est_supprime(): void
    {
        $course = $this->makeCourse();
        $holder = $course->bookings()->create([
            'first_name' => 'Alice', 'last_name' => 'Dupont', 'email' => 'alice@test.be', 'status' => BookingStatus::Confirmed,
        ]);
        $guest = $course->bookings()->create([
            'guest_of_id' => $holder->id, 'first_name' => 'Bob', 'last_name' => 'Martin', 'status' => BookingStatus::Confirmed,
        ]);

        $holder->delete(); // comme un retrait par le coach

        // nullOnDelete : la réservation de l'invité reste, seul le lien est effacé
        $this->assertNull($guest->fresh()->guest_of_id);
        $this->assertTrue($guest->fresh()->isGuest());
        $this->assertSame(1, Booking::count());
    }
}
