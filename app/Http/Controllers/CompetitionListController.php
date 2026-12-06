<?php

namespace App\Http\Controllers;

use App\Models\Competition;

class CompetitionListController extends Controller
{
    public function index()
    {
        $today = now()->toDateString();

        $competitions = Competition::where('is_active', true)
            ->whereHas('matches', fn ($q) => $q->whereDate('starts_at', $today))
            ->withCount(['matches' => fn ($q) => $q->whereDate('starts_at', $today)])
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