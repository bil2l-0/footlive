<?php

namespace Tests\Unit;

use App\Models\Competition;
use App\Services\ApiFootballService;
use Tests\TestCase;

class EgyptCupCompetitionTest extends TestCase
{
    public function test_importer_maps_the_sirtv_egypt_cup_label(): void
    {
        $service = app(ApiFootballService::class);

        foreach (['كأس مصر – دور الـ', 'كاس مصر', 'كأس مصر – دور الـ 16'] as $label) {
            $competition = $service->resolveCompetitionFromSourceName($label);

            $this->assertSame('Egypt Cup', $competition['name'] ?? null, $label);
            $this->assertSame('Egypt', $competition['country']);
            $this->assertSame('domestic', $competition['competition_type']);
        }
    }

    public function test_row_already_saved_in_arabic_shows_english_name_and_flag(): void
    {
        // What the site stored before the mapping existed.
        $competition = new Competition([
            'name' => 'كأس مصر – دور الـ',
            'competition_type' => 'international',
        ]);

        $this->assertSame('Egypt Cup', $competition->name);
        $this->assertSame('https://flagcdn.com/w80/eg.png', $competition->emblem);
    }

    public function test_other_egyptian_cups_are_not_renamed(): void
    {
        $service = app(ApiFootballService::class);

        foreach (['كأس السوبر المصري', 'كأس عاصمة مصر', 'كأس الرابطة المصرية'] as $label) {
            $this->assertNull($service->resolveCompetitionFromSourceName($label), $label);
            $this->assertSame($label, (new Competition(['name' => $label]))->name);
        }
    }
}
