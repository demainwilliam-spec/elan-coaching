@extends('emails.layout')

@section('content')
    @if ($booking->isGuest())
        {{-- Invité promu : le mail part à son titulaire, avec SON lien d'annulation
             (le jeton d'un invité n'est jamais envoyé par mail) --}}
        @php($holder = $booking->holder)

        <p style="margin: 0 0 16px;">Bonjour {{ $holder->first_name }},</p>

        <p style="margin: 0;">
            Bonne nouvelle : une place s'est libérée. {{ $booking->name }}, que vous aviez ajouté(e),
            quitte la liste d'attente : <strong>sa place est confirmée.</strong>
        </p>

        @include('emails.partials.course-summary', ['booking' => $holder])
    @else
        <p style="margin: 0 0 16px;">Bonjour {{ $booking->first_name }},</p>

        <p style="margin: 0;">
            Bonne nouvelle : une place s'est libérée. Vous quittez la liste d'attente,
            <strong>votre place est confirmée.</strong>
        </p>

        @include('emails.partials.course-summary')
    @endif
@endsection
