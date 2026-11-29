@extends('layouts.coach')

@section('title', 'Inscrits')

@section('content')
    <h2>Inscrits</h2>

    <div class="booking-summary coach-course-summary">
        <p class="booking-summary-title">{{ $course->title }}</p>
        <p class="course-meta">
            {{ ucfirst($course->starts_at->translatedFormat('l j F \à H\hi')) }} · {{ $course->duration_minutes }} min · {{ $course->location }}
        </p>
    </div>

    <h3 class="coach-list-title">Confirmés · {{ $confirmed->count() }} / {{ $course->capacity }}</h3>
    <ul class="coach-booking-list">
        @forelse ($confirmed as $booking)
            @include('coach.bookings.row', ['booking' => $booking, 'position' => null])
        @empty
            <li class="course-empty">Personne pour l'instant.</li>
        @endforelse
    </ul>

    @if ($waiting->isNotEmpty())
        <h3 class="coach-list-title">Liste d'attente · {{ $waiting->count() }}</h3>
        <ul class="coach-booking-list">
            {{-- $loop->iteration : numéro du tour de boucle (1, 2, 3...) = position dans la file --}}
            @foreach ($waiting as $booking)
                @include('coach.bookings.row', ['booking' => $booking, 'position' => $loop->iteration])
            @endforeach
        </ul>
    @endif

    {{-- Cours commencé : on ne peut plus inscrire personne (BookCourse le refuse) --}}
    @if ($course->starts_at->isPast())
        <div class="button-row">
            <a href="{{ route('coach.courses.finished') }}" class="btn">Retour aux cours terminés</a>
        </div>
    @else
    <h3 class="coach-list-title">Inscrire quelqu'un</h3>
    <form class="coach-form" method="POST" action="{{ route('coach.bookings.store', $course) }}">
        @csrf

        <div class="form-row">
            <div class="form-field @error('first_name') has-error @enderror">
                <label for="first_name">Prénom</label>
                {{-- list="client-suggestions" : relie le champ à la <datalist> ci-dessous ; le navigateur propose
                     les comptes qui contiennent le texte tapé. autocomplete="off" : pas de mélange avec
                     les prénoms déjà tapés que le navigateur retient --}}
                <input type="text" id="first_name" name="first_name" value="{{ old('first_name') }}" required maxlength="100"
                    list="client-suggestions" autocomplete="off" data-client-suggest>
                @error('first_name') <p class="form-error">{{ $message }}</p> @enderror

                {{-- <datalist> : suggestions natives du navigateur (aucune bibliothèque). Chaque option garde
                     prénom / nom / email en data-*, que resources/js/client-suggestions.js recopie dans les champs --}}
                <datalist id="client-suggestions">
                    @foreach ($clients as $client)
                        <option value="{{ $client->name }} — {{ $client->email }}"
                            data-first-name="{{ $client->first_name }}"
                            data-last-name="{{ $client->last_name }}"
                            data-email="{{ $client->email }}"></option>
                    @endforeach
                </datalist>
            </div>

            <div class="form-field @error('last_name') has-error @enderror">
                <label for="last_name">Nom</label>
                <input type="text" id="last_name" name="last_name" value="{{ old('last_name') }}" required maxlength="100">
                @error('last_name') <p class="form-error">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="form-field @error('email') has-error @enderror">
            <label for="email">Email (facultatif)</label>
            <input type="email" id="email" name="email" value="{{ old('email') }}" maxlength="254">
            @error('email') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        {{-- Pas de texte d'explication : le message affiché après l'inscription (ou le refus) dit ce qui s'est passé --}}

        <div class="button-row">
            <button type="submit" class="btn">Inscrire</button>
            <a href="{{ route('coach.dashboard') }}" class="btn">Retour aux cours</a>
        </div>
    </form>
    @endif
@endsection
