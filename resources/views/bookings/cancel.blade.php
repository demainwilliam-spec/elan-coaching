@extends('layouts.app')

@section('title', 'Annuler une réservation')

@section('content')

    <section class="message-page">
        {{-- $booking vaut null quand le jeton est inconnu (cf. missing() dans routes/web.php) --}}
        @if ($booking === null)
            <h2>Lien plus valide</h2>
            <p class="message-text">
                Cette réservation n'existe plus : elle a peut-être déjà été annulée.
                En cas de doute, contactez directement le coach.
            </p>
            <a href="/#cours" class="btn">Voir les cours</a>
        @else
            @php($course = $booking->course)
            {{-- Personnes ajoutées par ce titulaire (vide pour une réservation seule) --}}
            @php($guests = $booking->guests)
            {{-- $justCancelled : on revient ici juste après avoir annulé une personne ajoutée (cancel_success).
                 La page change alors d'allure pour ne pas pousser à annuler aussi la place du titulaire --}}
            @php($justCancelled = session()->has('cancel_success'))
            {{-- Propriétaire connecté (venu de « Mon compte ») : retour à son compte, sinon à l'accueil --}}
            @php($ownerLoggedIn = $booking->client_id !== null && auth('client')->id() === $booking->client_id)
            @php($backUrl = $ownerLoggedIn ? route('account.show') : '/')

            <h2>{{ $justCancelled ? 'Place annulée' : 'Annuler ma réservation' }}</h2>

            {{-- cancel_success : une personne ajoutée vient d'être retirée (CancellationController@destroy) --}}
            @if ($justCancelled)
                <div class="form-alert">{{ session('cancel_success') }} Votre place reste confirmée.</div>
            @endif

            <div class="booking-summary">
                <p class="booking-summary-title">{{ $course->title }}</p>
                <p class="course-meta">
                    {{ ucfirst($course->starts_at->translatedFormat('l j F \à H\hi')) }} · {{ $course->duration_minutes }} min
                </p>
                <p class="course-meta">{{ $course->location }}</p>
                <p class="course-description">
                    @if ($guests->isNotEmpty())
                        {{ $guests->count() + 1 }} places confirmées : {{ $booking->name }} (vous), {{ $guests->map->name->join(', ') }}.
                    @elseif ($booking->status === \App\Enums\BookingStatus::Confirmed)
                        Place confirmée au nom de {{ $booking->name }}.
                    @else
                        {{ $booking->first_name }}, vous êtes n°{{ $booking->waitingPosition() }} sur la liste d'attente.
                    @endif
                </p>
            </div>

            {{-- cancel_error : refus renvoyé par CancellationController@destroy --}}
            @if (session('cancel_error'))
                <div class="form-alert form-alert-error">{{ session('cancel_error') }}</div>
            @elseif (! $course->cancellationIsOpen())
                <div class="form-alert form-alert-error">
                    L'annulation en ligne n'est possible que jusqu'à midi le jour du cours.
                    En cas d'urgence, contactez le coach au
                    <a href="tel:{{ config('coach.phone.link') }}">{{ config('coach.phone.display') }}</a>.
                </div>
            @endif

            {{-- Annuler une seule personne ajoutée : chaque invité a son propre jeton (jamais envoyé par mail) --}}
            @if ($guests->isNotEmpty() && $course->cancellationIsOpen())
                <ul class="cancel-guest-list">
                    @foreach ($guests as $guest)
                        <li>
                            <span>{{ $guest->name }}</span>
                            <form method="POST" action="{{ route('bookings.destroy', $guest->cancel_token) }}">
                                @csrf
                                <button type="submit" class="link-button is-danger">Annuler sa place</button>
                            </form>
                        </li>
                    @endforeach
                </ul>

                <p class="message-text">
                    Annuler votre place annule aussi celles des personnes que vous avez ajoutées.
                </p>
            @endif

            <div class="button-row">
                @if ($course->cancellationIsOpen() && $justCancelled)
                    {{-- Après le retrait d'un invité : « Terminé » en premier, l'annulation passe en bouton secondaire --}}
                    <a href="{{ $backUrl }}" class="btn">Terminé</a>
                    <form method="POST" action="{{ route('bookings.destroy', $booking->cancel_token) }}">
                        @csrf
                        <button type="submit" class="btn btn-secondary">
                            @if ($guests->isNotEmpty())
                                Tout annuler ({{ $guests->count() + 1 }} places)
                            @else
                                Annuler aussi ma place
                            @endif
                        </button>
                    </form>
                @elseif ($course->cancellationIsOpen())
                    {{-- Un vrai formulaire POST (avec @csrf) : seul un clic volontaire annule --}}
                    <form method="POST" action="{{ route('bookings.destroy', $booking->cancel_token) }}">
                        @csrf
                        <button type="submit" class="btn">
                            @if ($guests->isNotEmpty())
                                Tout annuler ({{ $guests->count() + 1 }} places)
                            @else
                                Confirmer l'annulation
                            @endif
                        </button>
                    </form>
                    <a href="{{ $backUrl }}" class="btn btn-secondary">Garder ma réservation</a>
                @else
                    <a href="/#contact" class="btn">Contacter le coach</a>
                @endif
            </div>
        @endif
    </section>

@endsection
