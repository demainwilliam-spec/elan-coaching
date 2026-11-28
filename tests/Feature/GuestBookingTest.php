<?php

namespace Tests\Feature;

use App\Actions\BookCourse;
use App\Enums\BookingStatus;
use App\Mail\BookingReceived;
use App\Models\Booking;
use App\Models\Client;
use App\Models\Course;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

// Invités : personnes sans compte inscrites par un client en même temps que lui
class GuestBookingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake(); // aucun vrai mail pendant les tests
    }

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

    // ---------- Réservation avec invités ----------

    // Réserve depuis l'agenda avec un compte confirmé et les invités donnés [['Bob', 'Martin'], ...]
    private function bookWithGuests(Course $course, array $guests, string $email = 'alice@test.be')
    {
        $client = Client::firstWhere('email', $email)
            ?? Client::factory()->create(['first_name' => 'Alice', 'last_name' => 'Dupont', 'email' => $email]);

        return $this->actingAs($client, 'client')->post(route('bookings.store', $course), ['booking' => [
            'course_id' => $course->id,
            'guests' => array_map(fn ($g) => ['first_name' => $g[0], 'last_name' => $g[1]], $guests),
        ]]);
    }

    public function test_le_client_reserve_pour_lui_et_ses_invites(): void
    {
        $course = $this->makeCourse(capacity: 5);

        $this->bookWithGuests($course, [['Bob', 'Martin'], ['Claire', 'Dupont']])
            ->assertRedirect('/#cours')
            ->assertSessionHas('booking_success', fn (string $m) => str_contains($m, 'vous et Bob Martin et Claire Dupont'));

        $holder = Booking::firstWhere('email', 'alice@test.be');
        $this->assertSame(BookingStatus::Confirmed, $holder->status);
        $this->assertCount(2, $holder->guests);
        // Invités : confirmés, sans email ni compte (le compteur de cours faits ne concerne que le titulaire)
        foreach ($holder->guests as $guest) {
            $this->assertSame(BookingStatus::Confirmed, $guest->status);
            $this->assertNull($guest->email);
            $this->assertNull($guest->client_id);
        }

        // Un seul mail, pour tout le groupe
        Mail::assertQueuedCount(1);
        Mail::assertQueued(BookingReceived::class, fn (BookingReceived $mail) => $mail->hasTo('alice@test.be'));
    }

    public function test_le_mail_de_confirmation_liste_le_groupe(): void
    {
        $course = $this->makeCourse();
        $client = Client::factory()->create(['first_name' => 'Alice', 'last_name' => 'Dupont']);
        $holder = (new BookCourse)->handle($course, 'Alice', 'Dupont', $client->email, $client, [
            ['first_name' => 'Bob', 'last_name' => 'Martin'],
        ]);

        $mail = new BookingReceived($holder);
        $mail->assertHasSubject("Réservations confirmées : Cross-training du {$course->starts_at->translatedFormat('j F')}");
        $mail->assertSeeInHtml('Alice Dupont (vous), Bob Martin');
    }

    public function test_le_groupe_doit_tenir_dans_les_places_libres(): void
    {
        $course = $this->makeCourse(capacity: 3);
        (new BookCourse)->handle($course, 'Zoé', 'Autre', 'zoe@test.be'); // 2 places libres

        // 3 personnes pour 2 places : tout est refusé, personne n'est inscrit
        $this->bookWithGuests($course, [['Bob', 'Martin'], ['Claire', 'Dupont']])
            ->assertSessionHas('booking_error', 'Il ne reste que 2 places : vous pouvez ajouter au maximum 1 personne.');
        $this->assertSame(1, Booking::count());

        // 2 personnes pour 2 places : accepté
        $this->bookWithGuests($course, [['Bob', 'Martin']])->assertSessionHas('booking_success');
        $this->assertSame(3, Booking::where('status', BookingStatus::Confirmed)->count());
    }

    public function test_pas_d_invite_en_liste_d_attente(): void
    {
        $course = $this->makeCourse(capacity: 1);
        (new BookCourse)->handle($course, 'Zoé', 'Autre', 'zoe@test.be'); // cours complet

        $this->bookWithGuests($course, [['Bob', 'Martin']])
            ->assertSessionHas('booking_error', fn (string $m) => str_contains($m, 'Ce cours est complet'))
            ->assertSessionHasInput('booking.course_id', $course->id); // la modale se rouvre sur ce cours
        $this->assertSame(1, Booking::count());

        // Seul(e) : la liste d'attente reste possible
        $this->bookWithGuests($course, [])->assertSessionHas('booking_success', fn (string $m) => str_contains($m, "liste d'attente"));
    }

    public function test_il_reste_une_seule_place(): void
    {
        $course = $this->makeCourse(capacity: 1);

        $this->bookWithGuests($course, [['Bob', 'Martin']])
            ->assertSessionHas('booking_error', "Il ne reste qu'une place : vous pouvez réserver pour vous, mais pas ajouter de personne.");
    }

    public function test_un_invite_sans_nom_est_refuse(): void
    {
        $course = $this->makeCourse();

        $this->bookWithGuests($course, [['Bob', '']])
            ->assertRedirect('/#cours')
            ->assertSessionHas('booking_error', 'Indiquez le prénom et le nom de chaque personne ajoutée.');
        $this->assertSame(0, Booking::count());
    }

    // ---------- Modale ----------

    public function test_la_modale_propose_d_ajouter_des_personnes_au_client_confirme(): void
    {
        $course = $this->makeCourse(capacity: 4);

        $this->actingAs(Client::factory()->create(), 'client')
            ->get('/')
            ->assertSee('data-places-left="4"', false) // lu par le JS pour limiter le nombre d'invités
            ->assertSee('data-booking-add-guest', false)
            ->assertSee('data-booking-guest-template', false);

        // Visiteur : pas de formulaire, donc pas d'invités
        auth('client')->logout();
        $this->get('/')->assertDontSee('data-booking-add-guest', false);
    }

    public function test_apres_un_refus_les_noms_tapes_sont_renvoyes_a_la_modale(): void
    {
        $course = $this->makeCourse(capacity: 2);

        $this->bookWithGuests($course, [['Bob', 'Martin'], ['Claire', 'Dupont']]); // 3 personnes pour 2 places

        // json_encode puis échappement HTML : les guillemets deviennent &quot;
        $this->get('/')->assertSee('data-old-guests="[{&quot;first_name&quot;:&quot;Bob&quot;', false);
    }

    public function test_un_doublon_du_titulaire_n_inscrit_pas_les_invites(): void
    {
        $course = $this->makeCourse();
        $this->bookWithGuests($course, []);

        // Déjà inscrite : la transaction est annulée, les invités ne sont pas créés
        $this->bookWithGuests($course, [['Bob', 'Martin']])->assertSessionHas('booking_error');
        $this->assertSame(1, Booking::count());
    }
}
