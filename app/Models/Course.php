<?php

namespace App\Models;

use App\Enums\BookingStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Course extends Model
{
    // Champs dont la modification concerne les inscrits : ils sont prévenus par mail (cf. UpdateCourse)
    public const NOTIFIABLE_FIELDS = ['starts_at', 'duration_minutes', 'location'];

    // Colonnes remplissables via Course::create([...]) : protège contre l'injection de champs non prévus
    protected $fillable = [
        'title',
        'description',
        'location',
        'starts_at',
        'duration_minutes',
        'capacity',
    ];

    // Conversions automatiques à la lecture : starts_at devient un objet Carbon (date manipulable)
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
        ];
    }

    // Relation : un cours a plusieurs réservations ($course->bookings)
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    // Scope local : s'utilise comme Course::upcoming() (le préfixe "scope" disparaît à l'appel)
    public function scopeUpcoming(Builder $query): void
    {
        $query->where('starts_at', '>', now())->orderBy('starts_at');
    }

    // Scope local : ajoute confirmed_count et waiting_count à chaque cours, en une seule requête SQL
    public function scopeWithBookingCounts(Builder $query): void
    {
        $query->withCount([
            'bookings as confirmed_count' => fn (Builder $q) => $q->where('status', BookingStatus::Confirmed),
            'bookings as waiting_count' => fn (Builder $q) => $q->where('status', BookingStatus::Waiting),
        ]);
    }

    // Nécessite withBookingCounts() (sinon confirmed_count n'existe pas)
    public function placesLeft(): int
    {
        return max(0, $this->capacity - $this->confirmed_count);
    }

    public function isFull(): bool
    {
        return $this->placesLeft() === 0;
    }

    // Dernier moment pour annuler en ligne : le début du cours (demande du coach, 30/11/2026 ; avant : midi le jour du cours).
    // Une place libérée au dernier moment va quand même à la 1re personne en attente (mail) ;
    // si elle ne peut pas venir, le coach ne coche pas sa carte (géré hors du site).
    // Méthode gardée (plutôt que starts_at partout) : la règle reste écrite à un seul endroit
    public function cancellationDeadline(): Carbon
    {
        // copy() : renvoie une copie, pour qu'une modification de la date limite ne change pas starts_at
        return $this->starts_at->copy();
    }

    public function cancellationIsOpen(): bool
    {
        return now()->lessThanOrEqualTo($this->cancellationDeadline());
    }

    public function endsAt(): Carbon
    {
        return $this->starts_at->copy()->addMinutes($this->duration_minutes);
    }

    public function hasEnded(): bool
    {
        return $this->endsAt()->isPast();
    }

    // Taux de remplissage en %, pour la largeur de la barre (max(1, ...) évite une division par zéro)
    public function fillPercent(): int
    {
        return (int) round(min(100, $this->confirmed_count / max(1, $this->capacity) * 100));
    }
}
