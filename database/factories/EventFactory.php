<?php

namespace Database\Factories;

use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Event>
 */
class EventFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startAt = now()->addWeek();

        return [
            'title' => fake()->unique()->sentence(5),
            'description' => fake()->paragraph(),
            'event_type' => 'seminar',
            'organizer' => 'Program Studi Sistem Informasi',
            'location' => 'Universitas Trunojoyo Madura',
            'online_url' => null,
            'start_at' => $startAt,
            'end_at' => $startAt->copy()->addHours(2),
            'registration_required' => true,
            'registration_open_at' => now(),
            'registration_close_at' => $startAt->copy()->subHour(),
            'capacity' => 50,
            'status' => 'draft',
            'created_by' => User::factory(),
        ];
    }
}
