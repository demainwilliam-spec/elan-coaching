<?php

namespace Tests\Feature;

use App\Actions\BookCourse;
use App\Actions\CancelBooking;
use App\Actions\UpdateCourse;
use App\Enums\BookingStatus;
use App\Mail\BookingPromoted;
use App\Mail\BookingReceived;
use App\Mail\BookingRemoved;
use App\Models\Booking;
use App\Models\Client;
use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

// Le coach inscrit une personne sans compte ni adresse email (seulement sur une place libre)
class CoachBookingWithoutEmailTest extends TestCase
{
    use RefreshDatabase;

    private User $coach;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->coach = User::factory()->create();
    }

    private function makeCourse(int $capacity = 5): Course
    {
        return Course::create([
            'title' => 'Cardio training',
            'location' => 'Salle A',
            'starts_at' => now()->addDays(3)->setTime(18, 30),
            'duration_minutes' => 60,
            'capacity' => $capacity,
        ]);
    }

    // Formulaire du coach, email laissé vide (comme dans le navigateur)
    private function addWithoutEmail(Course $course, string $first = 'Marcel', string $last = 'Dubois')
    {
        return $this->actingAs($this->coach, 'web')
            ->post(route('coach.bookings.store', $course), ['first_name' => $first, 'last_name' => $last, 'email' => '']);
    }

    public function test_le_coach_inscrit_quelqu_un_sans_email(): void
    {
        $course = $this->makeCourse();

        $this->addWithoutEmail($course)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn (string $s) => str_contains($s, 'place confirmée') && str_contains($s, 'Aucun mail'));

        $booking = Booking::sole(); // sole() : l'unique ligne (erreur s'il y en a 0 ou plusieurs)
        $this->assertNull($booking->email);
        $this->assertNull($booking->client_id);
        $this->assertFalse($booking->isGuest()); // inscrit par le coach, pas ajouté par un client
        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        Mail::assertNothingQueued();
    }

    public function test_sans_email_pas_de_liste_d_attente(): void
    {
        $course = $this->makeCourse(capacity: 1);
        (new BookCourse)->handle($course, 'Alice', 'Dupont', 'alice@test.be');

        $this->addWithoutEmail($course)
            ->assertSessionHasErrors(['email' => 'Ce cours est complet : pour inscrire quelqu\'un sur la liste d\'attente, indiquez son email (la personne doit être prévenue si une place se libère).']);

        $this->assertSame(1, Booking::count());
    }

    public function test_un_doublon_sans_email_est_refuse(): void
    {
        $course = $this->makeCourse();
        $this->addWithoutEmail($course);

        // Même personne, majuscules et espaces différents (double clic, ou faute de frappe)
        $this->addWithoutEmail($course, ' marcel ', 'DUBOIS')
            ->assertSessionHasErrors('email');

        // Homonyme sur un autre cours : aucun problème
        $this->addWithoutEmail($this->makeCourse())->assertSessionHasNoErrors();
        $this->assertSame(2, Booking::count());
    }

    public function test_un_email_invalide_reste_refuse(): void
    {
        $this->actingAs($this->coach, 'web')
            ->post(route('coach.bookings.store', $this->makeCourse()), ['first_name' => 'Marcel', 'last_name' => 'Dubois', 'email' => 'pas-une-adresse'])
            ->assertSessionHasErrors('email');
    }

    public function test_la_liste_des_inscrits_et_le_retrait_sans_email(): void
    {
        $course = $this->makeCourse();
        $this->addWithoutEmail($course);
        $booking = Booking::sole();

        $this->actingAs($this->coach, 'web')
            ->get(route('coach.bookings.index', $course))
            ->assertSee('Sans adresse email')
            ->assertSee('Email (facultatif)')
            ->assertSee('Retirer Marcel Dubois du cours ? Aucun mail (pas d&#039;adresse).', false);

        $this->actingAs($this->coach, 'web')
            ->delete(route('coach.bookings.destroy', $booking))
            ->assertSessionHas('status', 'Marcel Dubois est retiré(e) du cours, sans mail (pas d\'adresse).');

        Mail::assertNotQueued(BookingRemoved::class);
    }

    public function test_sa_place_liberee_profite_a_la_liste_d_attente(): void
    {
        $course = $this->makeCourse(capacity: 1);
        $this->addWithoutEmail($course);
        (new BookCourse)->handle($course, 'Zoé', 'Martin', 'zoe@test.be'); // en attente

        (new CancelBooking)->handle(Booking::whereNull('email')->sole(), byCoach: true);

        $this->assertSame(BookingStatus::Confirmed, Booking::sole()->status);
        Mail::assertQueued(BookingPromoted::class, fn ($mail) => $mail->hasTo('zoe@test.be'));
    }

    public function test_le_champ_prenom_propose_les_comptes_confirmes_pas_encore_inscrits(): void
    {
        $course = $this->makeCourse();
        Client::factory()->create(['first_name' => 'Alice', 'last_name' => 'Dupont', 'email' => 'alice@test.be']);
        $bob = Client::factory()->create(['first_name' => 'Bob', 'last_name' => 'Martin', 'email' => 'bob@test.be']);
        Client::factory()->unverified()->create(['first_name' => 'Chloé', 'email' => 'chloe@test.be']);
        (new BookCourse)->handle($course, 'Bob', 'Martin', 'bob@test.be', $bob); // déjà inscrit

        $this->actingAs($this->coach, 'web')
            ->get(route('coach.bookings.index', $course))
            ->assertSee('list="client-suggestions"', false)
            ->assertSee('value="Alice Dupont — alice@test.be"', false)
            ->assertSee('data-last-name="Dupont"', false)
            ->assertDontSee('value="Bob Martin — bob@test.be"', false) // déjà inscrit à ce cours
            ->assertDontSee('chloe@test.be');                          // adresse jamais confirmée
    }

    public function test_les_textes_legaux_parlent_de_l_inscription_sans_email(): void
    {
        $this->get(route('legal.notice'))->assertSee('même sans adresse email (seulement sur une place libre)');
        $this->get(route('legal.privacy'))->assertSee("l'adresse email est facultative", false); // texte brut dans la vue, apostrophe non échappée
    }

    public function test_cours_modifie_seuls_les_inscrits_avec_email_sont_prevenus(): void
    {
        $course = $this->makeCourse();
        $this->addWithoutEmail($course);
        (new BookCourse)->handle($course, 'Alice', 'Dupont', 'alice@test.be');

        (new UpdateCourse)->handle($course, ['location' => 'Salle B'] + $course->only(['title', 'starts_at', 'duration_minutes', 'capacity', 'description']));

        Mail::assertQueuedCount(2); // confirmation d'Alice + changement de lieu pour Alice, rien pour Marcel
        Mail::assertQueued(BookingReceived::class, 1);
    }
}
