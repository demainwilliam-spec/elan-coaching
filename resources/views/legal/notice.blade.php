@extends('layouts.app')

@section('title', 'Mentions légales')
@section('description', 'Mentions légales du site JF Coaching : éditeur, hébergeur et conditions de réservation des cours collectifs.')

@section('content')

    {{-- <mark class="todo"> : information à compléter avant la mise en ligne --}}
    <article class="legal-page">
        <h1>Mentions légales</h1>

        <h2>Éditeur du site</h2>
        <p>
            {{ config('coach.business_name') }}<br>
            {{ config('coach.owner') }}<br>
            {{ config('coach.address.street') }}, {{ config('coach.address.postal_code') }} {{ config('coach.address.locality') }}, Belgique
        </p>
        <p>
            Numéro d'entreprise (BCE) : {{ config('coach.company_number') }}<br>
            TVA : {{ config('coach.vat') }}<br>
            Email : <a href="mailto:{{ config('coach.email') }}">{{ config('coach.email') }}</a><br>
            Téléphone : <a href="tel:{{ config('coach.phone.link') }}">{{ config('coach.phone.display') }}</a>
        </p>

        <h2>Lieux des séances</h2>
        <ul>
            <li>Coachings individuels : {{ config('coach.places.individual') }}</li>
            <li>Cours collectifs : {{ config('coach.places.group') }}, sauf autre lieu indiqué dans l'agenda</li>
        </ul>

        <h2>Hébergement</h2>
        <p>
            Le site est hébergé par Hostinger International Ltd, 61 Lordou Vironos Street, 6023 Larnaca, Chypre
            (<a href="https://www.hostinger.com">www.hostinger.com</a>). Les serveurs du site sont situés en France.
        </p>

        <h2>Conditions de réservation des cours collectifs</h2>
        <ul>
            <li>La réservation est gratuite et possible en ligne jusqu'au début du cours, avec un compte client dont l'adresse email est confirmée. Le compte permet de réserver en un clic et de retrouver ses réservations. Le coach peut aussi inscrire lui-même une personne qui n'a pas de compte, même sans adresse email (seulement sur une place libre) : elle ne reçoit alors aucun email et le coach la prévient lui-même.</li>
            <li>S'il reste de la place, votre réservation est confirmée immédiatement. Sinon, vous êtes inscrit sur la liste d'attente.</li>
            <li>En réservant, vous pouvez ajouter d'autres personnes (prénom et nom, sans compte), seulement s'il reste assez de places libres pour tout le groupe : une personne ajoutée a toujours une place confirmée, jamais une place en liste d'attente. Les emails qui la concernent vous sont envoyés. Pour ajouter quelqu'un après coup, annulez votre réservation et réservez de nouveau.</li>
            <li>Vous pouvez annuler jusqu'à midi le jour du cours, grâce au lien reçu par email ou depuis « Mes réservations » si vous avez un compte. Vous pouvez annuler la place d'une personne ajoutée seule ; annuler votre propre place annule aussi celles des personnes que vous avez ajoutées. En cas d'urgence passé ce délai, contactez le coach au <a href="tel:{{ config('coach.phone.link') }}">{{ config('coach.phone.display') }}</a>.</li>
            <li>Pour les clients qui ont une carte, une place confirmée non annulée avant midi le jour du cours est due, y compris celle d'une personne ajoutée : en cas d'absence, le cours manqué est coché sur la carte en plus du cours suivant. Une personne sans carte n'est pas concernée.</li>
            <li>Quand une place se libère, la première personne de la liste d'attente obtient la place et en est prévenue par email.</li>
            <li>Le coach peut modifier ou annuler un cours. Toutes les personnes inscrites sont alors prévenues par email.</li>
        </ul>

        <h2>Propriété intellectuelle</h2>
        <p>
            Le contenu du site (textes, logo, éléments graphiques) est protégé. Toute reproduction sans autorisation préalable est interdite.
        </p>

        <h2>Données personnelles</h2>
        <p>
            Pour savoir quelles données sont collectées et comment elles sont utilisées, consultez la
            <a href="{{ route('legal.privacy') }}">politique de confidentialité</a>.
        </p>
    </article>

@endsection
