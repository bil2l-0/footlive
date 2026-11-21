<?php

namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\Team;
use Illuminate\Http\Request;

class TeamController extends Controller
{
    public function index()
    {
        $teams = Team::latest()->paginate(10);

        return view('admin.teams.index', compact('teams'));
    }

    public function create()
    {
        return view('admin.teams.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'short_name' => 'nullable|string|max:20',
            'country' => 'nullable|string|max:100',
            'logo' => 'nullable|string|max:255',
        ]);

        Team::create($validated);

        return redirect()->route('admin.teams.index')
            ->with('success', 'تمت إضافة الفريق بنجاح');
    }

    public function show(Team $team)
    {
        return redirect()->route('admin.teams.edit', $team);
    }

    public function edit(Team $team)
    {
        return view('admin.teams.edit', compact('team'));
    }

    public function update(Request $request, Team $team)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'short_name' => 'nullable|string|max:20',
            'country' => 'nullable|string|max:100',
            'logo' => 'nullable|string|max:255',
        ]);

        $team->update($validated);

        return redirect()->route('admin.teams.index')
            ->with('success', 'تم تحديث الفريق بنجاح');
    }

    public function destroy(Team $team)
    {
        if (
            $team->homeMatches()->exists() ||
            $team->awayMatches()->exists()
        ) {
            return redirect()->route('admin.teams.index')
                ->with('error', 'لا يمكن حذف فريق مرتبط بمباريات');
        }

        $team->delete();

        return redirect()->route('admin.teams.index')
            ->with('success', 'تم حذف الفريق بنجاح');
    }
}