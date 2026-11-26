<?php

namespace Database\Factories;

use App\Models\AuditEvent;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * @extends Factory<AuditEvent>
 */
class AuditEventFactory extends Factory
{
    protected $model = AuditEvent::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event' => 'patient.updated',
            'subject_type' => Patient::class,
            'subject_id' => Patient::factory(),
            'actor_id' => User::factory(),
            'before' => ['status' => 'active'],
            'after' => ['status' => 'inactive'],
            'request_id' => (string) Str::uuid(),
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Pest',
            'created_at' => now(),
        ];
    }

    /**
     * Attribute the event to a given user.
     */
    public function forActor(User $actor): static
    {
        return $this->state(fn (): array => ['actor_id' => $actor->getKey()]);
    }

    /**
     * Point the event at a given record.
     */
    public function forSubject(Model $subject): static
    {
        return $this->state(fn (): array => [
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
        ]);
    }

    /**
     * A read rather than a change.
     */
    public function view(): static
    {
        return $this->state(fn (): array => [
            'event' => 'patient.viewed',
            'before' => null,
            'after' => null,
        ]);
    }
}
