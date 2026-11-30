<?php

namespace Tests\Feature;

use App\Actions\BookCourse;
use App\Actions\CancelBooking;
use App\Actions\DeleteCourse;
use App\Actions\UpdateCourse;
use App\Enums\BookingStatus;
use App\Mail\BookingPromoted;
use App\Mail\BookingReceived;
use App\Mail\BookingRemoved;
use App\Mail\CourseCancelled;
use App\Mail\CourseUpdated;
use App\Models\Booking;
use App\Models\Client;
use App\Models\Course;
use App\Models\User;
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
        // Plus rattaché à personne : simple inscription sans adresse
        $this->assertFalse($guest->fresh()->isGuest());
        $this->assertFalse($guest->fresh()->hasEmail());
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
            ->assertSessionHas('booking_success', fn (string $m) => str_contains($m, 'Votre place pour le cours')
                && str_contains($m, 'Personnes ajoutées : Bob Martin et Claire Dupont.'));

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
        $mail->assertSeeInHtml('Votre place est confirmée');
        $mail->assertSeeInHtml('Personnes ajoutées : Bob Martin.');
    }

    public function test_les_places_libres_vont_dans_l_ordre_puis_la_liste_d_attente(): void
    {
        $course = $this->makeCourse(capacity: 3);
        (new BookCourse)->handle($course, 'Zoé', 'Autre', 'zoe@test.be'); // 2 places libres

        // 4 personnes pour 2 places : Alice et Bob ont une place, Claire puis David attendent (dans cet ordre)
        $this->bookWithGuests($course, [['Bob', 'Martin'], ['Claire', 'Dupont'], ['David', 'Petit']])
            ->assertSessionHas('booking_success', fn (string $m) => str_contains($m, 'Votre place pour le cours')
                && str_contains($m, "Personnes ajoutées : Bob Martin, Claire Dupont (liste d'attente, n°1) et David Petit (liste d'attente, n°2)."));

        $status = fn (string $first) => Booking::firstWhere('first_name', $first)->status;
        $this->assertSame(BookingStatus::Confirmed, $status('Alice'));
        $this->assertSame(BookingStatus::Confirmed, $status('Bob'));
        $this->assertSame(1, Booking::firstWhere('first_name', 'Claire')->waitingPosition());
        $this->assertSame(2, Booking::firstWhere('first_name', 'David')->waitingPosition());
    }

    public function test_sur_un_cours_complet_tout_le_groupe_attend_a_la_suite(): void
    {
        $course = $this->makeCourse(capacity: 1);
        (new BookCourse)->handle($course, 'Zoé', 'Autre', 'zoe@test.be'); // cours complet
        (new BookCourse)->handle($course, 'Yann', 'Autre', 'yann@test.be'); // n°1 en attente

        $this->bookWithGuests($course, [['Bob', 'Martin']])
            ->assertSessionHas('booking_success', fn (string $m) => str_contains($m, "vous êtes n°2 sur la liste d'attente")
                && str_contains($m, "Bob Martin (liste d'attente, n°3)"));

        $holder = Booking::firstWhere('email', 'alice@test.be');
        $mail = new BookingReceived($holder);
        $mail->assertHasSubject("Liste d'attente : Cross-training du {$course->starts_at->translatedFormat('j F')}");
        $mail->assertSeeInHtml("Bob Martin (liste d'attente, n°3)"); // échappé par {{ }} dans le mail : comparaison échappée
    }

    public function test_le_mail_previent_qu_un_invite_attend(): void
    {
        $course = $this->makeCourse(capacity: 1);
        $client = Client::factory()->create(['first_name' => 'Alice', 'last_name' => 'Dupont']);
        $holder = (new BookCourse)->handle($course, 'Alice', 'Dupont', $client->email, $client, [
            ['first_name' => 'Bob', 'last_name' => 'Martin'],
        ]);

        $mail = new BookingReceived($holder);
        $mail->assertHasSubject("Réservation confirmée : Cross-training du {$course->starts_at->translatedFormat('j F')}");
        $mail->assertSeeInHtml("Bob Martin (liste d'attente, n°1)");
        $mail->assertSeeInHtml('vous êtes prévenu(e) par mail');
    }

    public function test_au_plus_cinq_personnes_ajoutees(): void
    {
        $course = $this->makeCourse(capacity: 20);
        $six = array_map(fn (int $i) => ["Invité{$i}", 'Test'], range(1, 6));

        $this->bookWithGuests($course, $six)
            ->assertSessionHas('booking_error', 'Vous pouvez ajouter au maximum 5 personnes.');
        $this->assertSame(0, Booking::count());

        $this->bookWithGuests($course, array_slice($six, 0, 5))->assertSessionHas('booking_success');
        $this->assertSame(6, Booking::count());
    }

    public function test_un_invite_promu_est_annonce_a_son_titulaire(): void
    {
        $course = $this->makeCourse(capacity: 2);
        $zoe = (new BookCourse)->handle($course, 'Zoé', 'Autre', 'zoe@test.be');
        $this->bookWithGuests($course, [['Bob', 'Martin']]); // Alice confirmée, Bob en attente
        $bob = Booking::firstWhere('first_name', 'Bob');
        $alice = Booking::firstWhere('email', 'alice@test.be');

        (new CancelBooking)->handle($zoe);

        $this->assertSame(BookingStatus::Confirmed, $bob->fresh()->status);
        Mail::assertQueued(BookingPromoted::class, fn (BookingPromoted $mail) => $mail->hasTo('alice@test.be') && $mail->booking->is($bob));

        // Contenu : adressé à Alice, avec SON lien d'annulation (jamais le jeton de l'invité)
        $mail = new BookingPromoted($bob->fresh());
        $mail->assertHasSubject("Une place s'est libérée pour Bob Martin au cours Cross-training du {$course->starts_at->translatedFormat('j F')}", false);
        $mail->assertSeeInHtml('Bonjour Alice,');
        $mail->assertSeeInHtml('Bob Martin, que vous aviez ajouté(e)');
        $mail->assertSeeInHtml(route('bookings.cancel', $alice->cancel_token));
        $mail->assertDontSeeInHtml($bob->cancel_token);
    }

    public function test_la_modale_garde_les_invites_sur_un_cours_complet(): void
    {
        $course = $this->makeCourse(capacity: 1);
        (new BookCourse)->handle($course, 'Zoé', 'Autre', 'zoe@test.be');
        $client = Client::factory()->create();

        $this->actingAs($client, 'client')->get('/')
            ->assertSee('data-max-guests="5"', false)
            ->assertSee('data-places-left="0"', false);
    }

    public function test_un_invite_sans_nom_est_refuse(): void
    {
        $course = $this->makeCourse();

        $this->bookWithGuests($course, [['Bob', '']])
            ->assertRedirect('/#cours')
            ->assertSessionHas('booking_error', 'Indiquez le prénom et le nom de chaque personne ajoutée.');
        $this->assertSame(0, Booking::count());
    }

    // ---------- Annulation ----------

    // Alice + Bob et Claire (invités) sur un cours de 3 places, Zoé et Yann en liste d'attente
    private function makeGroupWithWaitingList(): Booking
    {
        $course = $this->makeCourse(capacity: 3);
        $client = Client::factory()->create(['first_name' => 'Alice', 'last_name' => 'Dupont', 'email' => 'alice@test.be']);
        $holder = (new BookCourse)->handle($course, 'Alice', 'Dupont', 'alice@test.be', $client, [
            ['first_name' => 'Bob', 'last_name' => 'Martin'],
            ['first_name' => 'Claire', 'last_name' => 'Dupont'],
        ]);
        (new BookCourse)->handle($course, 'Zoé', 'Autre', 'zoe@test.be');
        (new BookCourse)->handle($course, 'Yann', 'Autre', 'yann@test.be');

        return $holder;
    }

    public function test_le_titulaire_qui_annule_emporte_ses_invites(): void
    {
        $holder = $this->makeGroupWithWaitingList();

        $this->post(route('bookings.destroy', $holder->cancel_token))
            ->assertSessionHas('booking_success', fn (string $m) => str_contains($m, 'Vos réservations (vous et Bob Martin et Claire Dupont)'));

        // Les 3 places libérées : les 2 personnes en attente sont promues et prévenues
        $this->assertSame(['yann@test.be', 'zoe@test.be'], Booking::orderBy('email')->pluck('email')->all());
        $this->assertSame(0, Booking::where('status', BookingStatus::Waiting)->count());
        Mail::assertQueued(BookingPromoted::class, 2);
    }

    public function test_annuler_un_seul_invite(): void
    {
        $holder = $this->makeGroupWithWaitingList();
        $bob = $holder->guests->firstWhere('first_name', 'Bob');

        // Retour sur la page du titulaire, qui montre le groupe à jour
        $this->post(route('bookings.destroy', $bob->cancel_token))
            ->assertRedirect(route('bookings.cancel', $holder->cancel_token))
            ->assertSessionHas('cancel_success', fn (string $m) => str_contains($m, 'La place de Bob Martin'));

        $this->assertNotNull($holder->fresh());
        $this->assertSame(['Claire'], $holder->guests()->pluck('first_name')->all());
        // Une place libérée : Zoé (1re en attente) est promue, Yann attend toujours
        $this->assertSame(BookingStatus::Confirmed, Booking::firstWhere('email', 'zoe@test.be')->status);
        $this->assertSame(BookingStatus::Waiting, Booking::firstWhere('email', 'yann@test.be')->status);
    }

    public function test_la_page_d_annulation_montre_le_groupe(): void
    {
        $holder = $this->makeGroupWithWaitingList();
        $bob = $holder->guests->firstWhere('first_name', 'Bob');

        $this->get(route('bookings.cancel', $holder->cancel_token))
            ->assertOk()
            ->assertSee('Place confirmée au nom de Alice Dupont.')
            ->assertSee('Personnes ajoutées : Bob Martin et Claire Dupont.')
            ->assertSee(route('bookings.destroy', $bob->cancel_token)) // bouton « Annuler sa place »
            ->assertSee('Tout annuler (3 personnes)');

        // Le jeton d'un invité mène à la page du titulaire
        $this->get(route('bookings.cancel', $bob->cancel_token))
            ->assertRedirect(route('bookings.cancel', $holder->cancel_token));
    }

    public function test_apres_le_retrait_d_un_invite_la_page_ne_pousse_pas_a_tout_annuler(): void
    {
        $holder = $this->makeGroupWithWaitingList();
        $bob = $holder->guests->firstWhere('first_name', 'Bob');
        $claire = $holder->guests->firstWhere('first_name', 'Claire');

        // followRedirects : suit la redirection vers la page du titulaire, avec le flash cancel_success
        $this->followingRedirects()->post(route('bookings.destroy', $bob->cancel_token))
            ->assertSee('Place annulée')
            ->assertSee('Votre place reste confirmée.')
            ->assertSeeInOrder(['Terminé', 'Tout annuler (2 personnes)'])
            ->assertDontSee('Garder ma réservation');

        // Dernier invité retiré : le bouton d'annulation parle de la place du titulaire seule
        $this->followingRedirects()->post(route('bookings.destroy', $claire->cancel_token))
            ->assertSeeInOrder(['Terminé', 'Annuler aussi ma place'])
            ->assertDontSee("Confirmer l'annulation", false); // texte brut dans la vue (pas de {{ }}), donc non échappé

        // En revenant plus tard (sans flash), la page normale revient
        $this->get(route('bookings.cancel', $holder->cancel_token))
            ->assertSee('Annuler ma réservation')
            ->assertSee('Garder ma réservation');
    }

    public function test_un_invite_ne_peut_plus_etre_annule_une_fois_le_cours_commence(): void
    {
        $holder = $this->makeGroupWithWaitingList();
        $bob = $holder->guests->firstWhere('first_name', 'Bob');
        $this->travelTo($holder->course->starts_at->copy()->addMinute()); // 1 minute après le début

        $this->post(route('bookings.destroy', $bob->cancel_token))
            ->assertRedirect(route('bookings.cancel', $holder->cancel_token))
            ->assertSessionHas('cancel_error');
        $this->assertSame(5, Booking::count());
    }

    public function test_le_coach_qui_retire_le_titulaire_laisse_les_invites(): void
    {
        $holder = $this->makeGroupWithWaitingList();

        (new CancelBooking)->handle($holder, byCoach: true);

        // Bob et Claire gardent leur place ; une place libérée → Zoé est promue
        $this->assertSame(2, Booking::whereNull('email')->where('status', BookingStatus::Confirmed)->count());
        $this->assertSame(BookingStatus::Confirmed, Booking::firstWhere('email', 'zoe@test.be')->status);
    }

    public function test_mes_reservations_affiche_les_personnes_ajoutees(): void
    {
        $holder = $this->makeGroupWithWaitingList();

        $this->actingAs($holder->client, 'client')
            ->get(route('account.show'))
            ->assertSee('+ Bob Martin et Claire Dupont');
    }

    // ---------- Mails (un par titulaire, jamais à un invité) ----------

    public function test_cours_modifie_un_seul_mail_pour_le_groupe(): void
    {
        $holder = $this->makeGroupWithWaitingList();
        $course = $holder->course;

        (new UpdateCourse)->handle($course, [...$course->only(['title', 'location', 'starts_at', 'duration_minutes', 'capacity', 'description']), 'location' => 'Autre salle']);

        // Alice (pour son groupe), Zoé et Yann : 3 mails, aucun pour Bob et Claire
        Mail::assertQueued(CourseUpdated::class, 3);
        Mail::assertQueued(CourseUpdated::class, function (CourseUpdated $mail) {
            return $mail->hasTo('alice@test.be')
                && str_contains($mail->render(), 'Personnes ajoutées : Bob Martin et Claire Dupont.');
        });
    }

    public function test_cours_supprime_le_titulaire_est_prevenu_pour_ses_invites(): void
    {
        $holder = $this->makeGroupWithWaitingList();

        $notified = (new DeleteCourse)->handle($holder->course, null);

        $this->assertSame(3, $notified); // Alice, Zoé, Yann
        Mail::assertQueued(CourseCancelled::class, function (CourseCancelled $mail) {
            return $mail->hasTo('alice@test.be')
                && str_contains($mail->render(), 'votre inscription et celles de Bob Martin et Claire Dupont');
        });
    }

    public function test_le_coach_retire_un_invite_le_titulaire_est_prevenu(): void
    {
        $holder = $this->makeGroupWithWaitingList();
        $bob = $holder->guests->firstWhere('first_name', 'Bob');

        $this->actingAs(User::factory()->create(), 'web')
            ->delete(route('coach.bookings.destroy', $bob))
            ->assertSessionHas('status', fn (string $m) => str_contains($m, "Alice Dupont, qui l'avait ajouté(e), est prévenu(e)"));

        Mail::assertQueued(BookingRemoved::class, function (BookingRemoved $mail) {
            return $mail->hasTo('alice@test.be')
                && str_contains($mail->render(), "l'inscription de Bob Martin, que vous aviez ajouté(e)");
        });
        $this->assertNotNull($holder->fresh()); // Alice garde sa place
    }

    public function test_le_coach_retire_le_titulaire_le_mail_dit_que_les_invites_restent(): void
    {
        $holder = $this->makeGroupWithWaitingList();

        (new CancelBooking)->handle($holder, byCoach: true);

        Mail::assertQueued(BookingRemoved::class, fn (BookingRemoved $mail) => $mail->hasTo('alice@test.be')
            && str_contains($mail->render(), 'Bob Martin et Claire Dupont gardent leur place.'));
    }

    public function test_invite_sans_titulaire_retire_sans_mail(): void
    {
        $holder = $this->makeGroupWithWaitingList();
        $bob = $holder->guests->firstWhere('first_name', 'Bob');
        (new CancelBooking)->handle($holder, byCoach: true); // Bob n'a plus de titulaire

        $this->actingAs(User::factory()->create(), 'web')
            ->delete(route('coach.bookings.destroy', $bob))
            ->assertSessionHas('status', fn (string $m) => str_contains($m, 'sans mail'));

        Mail::assertQueued(BookingRemoved::class, 1); // seulement celui d'Alice
    }

    // ---------- Espace coach ----------

    public function test_le_coach_voit_qui_a_ajoute_qui(): void
    {
        $holder = $this->makeGroupWithWaitingList();

        $this->actingAs(User::factory()->create(), 'web')
            ->get(route('coach.bookings.index', $holder->course))
            ->assertOk()
            ->assertSee('Ajouté(e) par Alice Dupont')
            ->assertDontSee('A ajouté :') // le lien se lit sous chaque invité, pas de liste en double
            // Questions avant « Retirer » ({{ }} échappe l'apostrophe : on compare le texte, pas le HTML brut)
            ->assertSee('Retirer Bob Martin du cours ? Un mail le signalera à Alice Dupont.')
            ->assertSee("Les personnes qu'il/elle a ajoutées garderont leur place.");
    }

    public function test_le_coach_voit_un_invite_sans_titulaire(): void
    {
        $holder = $this->makeGroupWithWaitingList();
        (new CancelBooking)->handle($holder, byCoach: true);

        $this->actingAs(User::factory()->create(), 'web')
            ->get(route('coach.bookings.index', $holder->course))
            ->assertSee('Sans adresse email'); // l'invité orphelin devient une inscription sans adresse
    }

    // ---------- Textes légaux ----------

    public function test_les_conditions_et_la_confidentialite_parlent_des_personnes_ajoutees(): void
    {
        $this->get(route('legal.notice'))
            ->assertSee("vous pouvez ajouter jusqu'à 5 autres personnes", false)
            ->assertSee('les suivantes sont inscrites sur la liste d', false)
            ->assertSee('y compris celle d', false); // carte papier

        $this->get(route('legal.privacy'))->assertSee('Personnes ajoutées à une réservation');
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
        $this->bookWithGuests($course, []); // Alice déjà inscrite

        $this->bookWithGuests($course, [['Bob', 'Martin'], ['Claire', 'Dupont']]) // refusé : doublon
            ->assertSessionHas('booking_error');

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
