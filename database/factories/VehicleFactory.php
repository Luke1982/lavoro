<?php

namespace Database\Factories;

use App\Domain\Vehicles\LicensePlate;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vehicle>
 */
class VehicleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'license_plate' => LicensePlate::normalize($this->faker->unique()->bothify('??###?')),
            'brand' => 'Volkswagen',
            'model' => $this->faker->randomElement(['Caddy', 'Crafter', 'Transporter']),
        ];
    }
}
