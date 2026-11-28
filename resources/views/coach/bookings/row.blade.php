{{-- Une personne inscrite. Reçoit $booking, et $position (rang dans la liste d'attente, null si confirmée) --}}
<li class="coach-booking">
    <div>
        <p class="coach-booking-name">
            @if ($position)
                <span class="coach-booking-position">n°{{ $position }}</span>
            @endif
            {{ $booking->last_name }} {{ $booking->first_name }}
        </p>

        @if ($booking->isGuest())
            {{-- Invité : pas d'adresse, on montre la personne qui l'a inscrit (et qui reçoit les mails pour lui) --}}
            @if ($booking->holder)
                <p class="course-meta">
                    Ajouté(e) par {{ $booking->holder->name }} ·
                    <a href="mailto:{{ $booking->holder->email }}">{{ $booking->holder->email }}</a>
                </p>
            @else
                <p class="course-meta">Personne ajoutée, sans adresse : la personne qui l'avait inscrite n'est plus inscrite.</p>
            @endif
        @else
            {{-- mailto: : un clic ouvre la messagerie du téléphone avec l'adresse déjà remplie --}}
            <p class="course-meta"><a href="mailto:{{ $booking->email }}">{{ $booking->email }}</a></p>
        @endif

        {{-- Pas de liste des invités sous le titulaire : chaque invité affiche déjà « Ajouté(e) par … » --}}

        <p class="course-meta">Inscrit(e) le {{ $booking->created_at->translatedFormat('j F à H\hi') }}</p>
    </div>

    {{-- Question posée avant le retrait (selon qui reçoit le mail, et ce que deviennent les invités) --}}
    @php
        if ($course->hasEnded()) {
            $consequence = 'Son compteur de cours baissera, sans mail.';
        } elseif ($booking->isGuest()) {
            $consequence = $booking->holder ? 'Un mail le signalera à '.$booking->holder->name.'.' : 'Aucun mail (pas d\'adresse).';
        } else {
            $consequence = 'Un mail le lui signalera.';
            if ($booking->guests->isNotEmpty()) {
                // Sans les noms : le message reste court, même pour un grand groupe
                $consequence .= $booking->guests->count() > 1
                    ? ' Les personnes qu\'il/elle a ajoutées garderont leur place.'
                    : ' La personne qu\'il/elle a ajoutée gardera sa place.';
            }
        }
    @endphp

    {{-- data-confirm : question posée avant l'envoi par resources/js/confirm-forms.js ; {{ }} échappe le texte (nom avec apostrophe compris) --}}
    <form method="POST" action="{{ route('coach.bookings.destroy', $booking) }}"
        data-confirm="{{ 'Retirer '.$booking->name.' du cours ? '.$consequence }}">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn btn-danger btn-small">Retirer</button>
    </form>
</li>
