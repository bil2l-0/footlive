<?php

namespace App\\Http\\Controllers;

use App\\Models\\Competition;
use Carbon\\Carbon;

class CompetitionListController extends Controller
{
    public function index()
    {
        // Match dates are stored in UTC, but the website's match day is Morocco time.
        $dayStart = Carbon::now('Africa/Casablanca')->startOfDay()->utc();
        $dayEnd = Carbon::now('Africa/Casablanca')->endOfDay()->utc();

        $competitions = Competition::where('is_active', true)
            ->whereHas('matches', fn ($q) => $q->whereBetween('starts_at', [$dayStart, $dayEnd]))
            ->withCount(['matches' => fn ($q) => $q->whereBetween('starts_at', [$dayStart, $dayEnd])])
            ->get()
            ->sortBy(function ($competition) {
                $name = mb_strtolower($competition->name);

                $priority = [
                    ['champions league', 'دوري أبطال أوروبا'],
                    ['premier league', 'الدوري الإنجليزي'],
                    ['la liga', 'الدوري الإسباني'],
                    ['serie a', 'الدوري الإيطالي'],
                    ['bundesliga', 'الدوري الألماني'],
                    ['ligue 1', 'الدوري الفرنسي'],
                    ['europa league', 'الدوري الأوروبي'],
                    ['conference league', 'دوري المؤتمر'],
                    ['saudi', 'الدوري السعودي'],
                    ['africa', 'دوري أبطال إفريقيا'],
                ];

                foreach ($priority as $index => $names) {
                    foreach ($names as $keyword) {
                        if (str_contains($name, mb_strtolower($keyword))) {
                            return $index;
                        }
                    }
                }

                return 100;
            })
            ->values();

        return view('competitions', compact('competitions'));
    }
}
