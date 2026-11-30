@extends('emails.layout')

@section('content')
    <p style="margin: 0 0 16px;">Bonjour {{ $booking->first_name }},</p>

    @if ($booking->status === \App\Enums\BookingStatus::Confirmed)
        <p style="margin: 0;"><strong>Votre place est confirmée.</strong> À bientôt !</p>
    @else
        <p style="margin: 0;">
            Ce cours est complet : vous êtes <strong>n°{{ $booking->waitingPosition() }} sur la liste d'attente</strong>.
            Si une place se libère, vous serez inscrit(e) automatiquement et prévenu(e) par mail.
        </p>
    @endif

    {{-- Un seul mail pour tout le groupe (les invités n'ont pas d'adresse), chacun avec sa situation --}}
    @if ($booking->guests->isNotEmpty())
        <p style="margin: 8px 0 0;">Personnes ajoutées : {{ $booking->guestsWithStatus() }}.</p>
        {{-- contains() : au moins un invité en attente (le titulaire en attente l'a déjà lu au-dessus) --}}
        @if ($booking->status === \App\Enums\BookingStatus::Confirmed && $booking->guests->contains('status', \App\Enums\BookingStatus::Waiting))
            <p style="margin: 8px 0 0;">Si une place se libère pour une personne en attente, elle est inscrite automatiquement et vous êtes prévenu(e) par mail.</p>
        @endif
    @endif

    @include('emails.partials.course-summary')
@endsection
