<?php

namespace Database\Seeders;

use App\Models\Greenhouse;
use App\Models\GreenhouseSchedule;
use Illuminate\Database\Seeder;

class GreenhouseScheduleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $greenhouse = Greenhouse::first();
        if ($greenhouse && ! $greenhouse->schedules()->where('kind', 'event')->exists()) {
            GreenhouseSchedule::factory()->for($greenhouse)->create(['title' => 'بررسی برنامه کشت']);
        }
    }
}
