<?php

namespace App\Http\Requests;

use App\Models\Booking;
use App\Models\Client;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class BookingRequest extends FormRequest
{
    /**
     * Réservation réservée aux comptes à l'adresse confirmée : le prénom, le nom et l'email viennent du compte.
     * (Le coach peut toujours inscrire quelqu'un sans compte depuis son espace, avec une autre route.)
     */
    public function authorize(): bool
    {
        return $this->bookingClient() !== null;
    }

    /**
     * authorize() a répondu false : au lieu de la page 403 par défaut, retour à l'agenda avec une explication.
     * HttpResponseException : une exception qui transporte une réponse toute faite, renvoyée telle quelle au navigateur.
     */
    protected function failedAuthorization(): void
    {
        $message = $this->user('client')
            ? 'Confirmez d\'abord votre adresse email avec le lien reçu par mail, puis réservez.'
            : 'Connectez-vous ou créez un compte pour réserver un cours.';

        // withInput() : renvoie l'id du cours (booking[course_id]) pour que la modale se rouvre sur ce cours
        throw new HttpResponseException(redirect('/#cours')->withInput()->with('booking_error', $message));
    }

    /**
     * La personne qui réserve vient du compte ; seuls les invités éventuels sont saisis.
     * booking[guests][0][first_name], booking[guests][0][last_name], booking[guests][1][...]...
     * arrivent comme un tableau PHP ; l'étoile (*) applique la règle à chaque invité.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // list : indices 0, 1, 2... sans trou (un tableau "à clés" bricolé est refusé) ;
            // max : au plus Booking::MAX_GUESTS éléments (pour un tableau, max compte les éléments)
            'booking.guests' => 'nullable|array|list|max:'.Booking::MAX_GUESTS,
            'booking.guests.*' => 'array:first_name,last_name', // seulement ces deux champs
            'booking.guests.*.first_name' => 'required|string|max:100',
            'booking.guests.*.last_name' => 'required|string|max:100',
        ];
    }

    /**
     * Invités trop nombreux ou incomplets (le formulaire l'empêche, donc rare) : même retour à l'agenda
     * que les autres refus, pour que la modale se rouvre avec le message.
     */
    protected function failedValidation(Validator $validator): void
    {
        // errors()->has('booking.guests') : l'erreur porte sur la liste elle-même (trop d'éléments),
        // pas sur un des champs (booking.guests.0.first_name...)
        $message = $validator->errors()->has('booking.guests')
            ? 'Vous pouvez ajouter au maximum '.Booking::MAX_GUESTS.' personnes.'
            : 'Indiquez le prénom et le nom de chaque personne ajoutée.';

        throw new HttpResponseException(redirect('/#cours')->withInput()->with('booking_error', $message));
    }

    /**
     * Les invités validés, prêts pour BookCourse (liste vide s'il n'y en a pas).
     *
     * @return list<array{first_name: string, last_name: string}>
     */
    public function guests(): array
    {
        return $this->validated('booking.guests') ?? [];
    }

    /**
     * Le compte qui réserve : le client connecté, seulement si son adresse est confirmée (sinon null).
     */
    public function bookingClient(): ?Client
    {
        // user('client') : le client connecté (guard "client"), ou null
        $client = $this->user('client');

        return $client?->hasVerifiedEmail() ? $client : null;
    }
}
