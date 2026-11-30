<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Models\Concerns\HasFullName;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Booking extends Model
{
    // MassPrunable : la commande "php artisan model:prune" supprime les lignes décrites par prunable()
    // (en une seule requête DELETE, sans charger chaque réservation)
    use HasFullName, MassPrunable;

    // Durée de conservation annoncée dans la politique de confidentialité
    public const RETENTION_MONTHS = 6;

    // Personnes qu'un client peut ajouter à sa réservation (demande du coach, 30/11/2026)
    public const MAX_GUESTS = 5;
    // course_id absent volontairement : on crée via $course->bookings()->create([...]), qui le remplit
    protected $fillable = [
        'client_id', // null pour une réservation sans compte
        'guest_of_id', // rempli pour un invité : la réservation de la personne qui l'a inscrit
        'first_name',
        'last_name',
        'email', // null pour un invité
        'status',
    ];

    protected function casts(): array
    {
        return [
            'status' => BookingStatus::class, // la colonne texte devient un BookingStatus
            'counted_at' => 'datetime',
        ];
    }

    // Événement de modèle : s'exécute juste avant chaque INSERT
    protected static function booted(): void
    {
        static::creating(function (Booking $booking) {
            $booking->cancel_token ??= Str::random(48); // ??= : n'assigne que si pas déjà défini
        });
    }

    // Position dans la file d'attente (1 = la prochaine promue), null si la réservation est confirmée.
    // On trie par id plutôt que created_at : l'id est strictement croissant, created_at peut avoir des ex æquo.
    public function waitingPosition(): ?int // ?int : un entier ou null
    {
        if ($this->status !== BookingStatus::Waiting) {
            return null;
        }

        return self::where('course_id', $this->course_id)
            ->where('status', BookingStatus::Waiting)
            ->where('id', '<=', $this->id)
            ->count();
    }

    // Réservations à supprimer : celles des cours commencés il y a plus de RETENTION_MONTHS mois
    public function prunable(): Builder
    {
        // whereHas : filtre les réservations selon une condition sur leur cours
        return static::whereHas('course', fn (Builder $query) => $query
            ->where('starts_at', '<', now()->subMonths(self::RETENTION_MONTHS)));
    }

    // Relation inverse : une réservation appartient à un cours ($booking->course)
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    // Compte du client qui a réservé ($booking->client), null pour une réservation sans compte
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    // Relation vers la même table : les invités inscrits par ce titulaire ($booking->guests)
    // 'guest_of_id' : il faut nommer la colonne, Laravel chercherait "booking_id" par défaut
    public function guests(): HasMany
    {
        return $this->hasMany(self::class, 'guest_of_id');
    }

    // Inverse : le titulaire d'un invité ($guest->holder), null pour un titulaire
    // (ou pour un invité dont le titulaire a été retiré par le coach)
    public function holder(): BelongsTo
    {
        return $this->belongsTo(self::class, 'guest_of_id');
    }

    // Invité = personne ajoutée par un titulaire. Si le coach retire le titulaire, le lien est effacé
    // (nullOnDelete) : l'invité devient une simple inscription sans adresse
    public function isGuest(): bool
    {
        return $this->guest_of_id !== null;
    }

    // Les invités de ce titulaire avec leur situation, pour les mails et les pages :
    // « Bob Martin et Claire Dupont (liste d'attente, n°2) ». Chaîne vide sans invité.
    // join(', ', ' et ') : virgules, sauf « et » avant le dernier
    public function guestsWithStatus(): string
    {
        return $this->guests
            ->map(fn (Booking $guest) => $guest->status === BookingStatus::Confirmed
                ? $guest->name
                : "{$guest->name} (liste d'attente, n°{$guest->waitingPosition()})")
            ->join(', ', ' et ');
    }

    // Peut-on lui écrire ? Faux pour un invité, ou une personne inscrite par le coach sans email
    public function hasEmail(): bool
    {
        return $this->email !== null;
    }
}
