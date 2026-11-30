<?php

namespace Tests\Feature;

use App\Actions\BookCourse;
use App\Models\Booking;
use App\Models\Course;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CancellationControllerTest extends TestCase
{
    use RefreshDatabase;

    private function makeBooking(string $startsIn = '+3 days'): Booking
    {
        $course = Course::create([
            'title' => 'Cross-training',
            'location' => 'Salle de test',
            'starts_at' => now()->modify($startsIn),
            'duration_minutes' => 60,
            'capacity' => 5,
        ]);

        return (new BookCourse)->handle($course, 'Alice', 'Test', 'alice@test.be');
    }

    public function test_le_lien_affiche_la_confirmation_sans_rien_annuler(): void
    {
        $booking = $this->makeBooking();

        $this->get(route('bookings.cancel', $booking->cancel_token))
            ->assertOk()
            ->assertSee('Cross-training')
            ->assertSee('Confirmer l\'annulation', false); // false : compare le HTML brut (l'apostrophe n'est pas échappée ici)

        $this->assertModelExists($booking); // un simple GET ne doit jamais annuler
    }

    public function test_un_jeton_inconnu_affiche_une_page_explicative(): void
    {
        $this->get('/annulation/jeton-bidon')
            ->assertNotFound()
            ->assertSee('Lien plus valide');
    }

    public function test_le_bouton_annule_et_redirige_vers_l_accueil(): void
    {
        $booking = $this->makeBooking();

        $this->post(route('bookings.destroy', $booking->cancel_token))
            ->assertRedirect('/#cours')
            ->assertSessionHas('booking_success', fn (string $message) => str_contains($message, 'est annulée'));

        $this->assertModelMissing($booking);
    }

    public function test_juste_avant_le_cours_la_page_propose_encore_d_annuler(): void
    {
        $booking = $this->makeBooking(startsIn: '+5 minutes');

        $this->get(route('bookings.cancel', $booking->cancel_token))
            ->assertSee('Confirmer l\'annulation', false);
    }

    public function test_une_fois_le_cours_commence_la_page_n_affiche_pas_le_bouton(): void
    {
        $booking = $this->makeBooking(startsIn: '+1 hour');
        $this->travelTo($booking->course->starts_at->copy()->addMinute());

        $this->get(route('bookings.cancel', $booking->cancel_token))
            ->assertOk()
            ->assertSee('Ce cours a commencé : il n\'est plus possible d\'annuler en ligne.', false)
            ->assertDontSee('Confirmer l\'annulation', false);
    }

    public function test_une_fois_le_cours_commence_le_post_est_refuse(): void
    {
        $booking = $this->makeBooking(startsIn: '+1 hour');
        $this->travelTo($booking->course->starts_at->copy()->addMinute());

        // Même sans bouton, quelqu'un pourrait envoyer le POST à la main : le serveur refuse aussi
        $this->post(route('bookings.destroy', $booking->cancel_token))
            ->assertRedirect(route('bookings.cancel', $booking->cancel_token))
            ->assertSessionHas('cancel_error');

        $this->assertModelExists($booking);
    }

    public function test_un_lien_deja_utilise_affiche_la_page_explicative(): void
    {
        $booking = $this->makeBooking();
        $this->post(route('bookings.destroy', $booking->cancel_token));

        $this->get(route('bookings.cancel', $booking->cancel_token))
            ->assertNotFound()
            ->assertSee('Lien plus valide');
    }
}
