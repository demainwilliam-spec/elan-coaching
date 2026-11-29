@extends('emails.layout')

@section('content')
    <p style="margin: 0 0 16px;">Bonjour {{ $booking->first_name }},</p>

    @if ($booking->status === \App\Enums\BookingStatus::Confirmed)
        @if ($booking->guests->isNotEmpty())
            {{-- Un seul mail pour tout le groupe : les invités n'ont pas d'adresse --}}
            <p style="margin: 0 0 8px;"><strong>Vos places sont confirmées.</strong> À bientôt !</p>
            <p style="margin: 0;">
                Personnes inscrites : {{ $booking->name }} (vous), {{ $booking->guests->map->name->join(', ') }}.
            </p>
        @else
            <p style="margin: 0;"><strong>Votre place est confirmée.</strong> À bientôt !</p>
        @endif
    @else
        <p style="margin: 0;">
            Ce cours est complet : vous êtes <strong>n°{{ $booking->waitingPosition() }} sur la liste d'attente</strong>.
            Si une place se libère, vous serez inscrit(e) automatiquement et prévenu(e) par mail.
        </p>
    @endif

    @include('emails.partials.course-summary')
@endsection
