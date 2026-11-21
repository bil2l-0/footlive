<?php

namespace App\Http\Controllers\Admin;


use App\Http\Controllers\Controller;
use App\Models\Channel;
use Illuminate\Http\Request;

class ChannelController extends Controller
{
    public function index()
    {
        $channels = Channel::latest()->paginate(10);

        return view('admin.channels.index', compact('channels'));
    }

    public function create()
    {
        return view('admin.channels.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'logo' => 'nullable|string|max:255',
            'stream_url' => 'nullable|string',
            'stream_type' => 'required|in:hls,iframe,dash',
            'language' => 'nullable|string|max:100',
            'is_active' => 'required|boolean',
        ]);

        Channel::create($validated);

        return redirect()->route('admin.channels.index')
            ->with('success', 'تمت إضافة القناة بنجاح');
    }

    public function show(Channel $channel)
    {
        return redirect()->route('admin.channels.edit', $channel);
    }

    public function edit(Channel $channel)
    {
        return view('admin.channels.edit', compact('channel'));
    }

    public function update(Request $request, Channel $channel)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'logo' => 'nullable|string|max:255',
            'stream_url' => 'nullable|string',
            'stream_type' => 'required|in:hls,iframe,dash',
            'language' => 'nullable|string|max:100',
            'is_active' => 'required|boolean',
        ]);

        $channel->update($validated);

        return redirect()->route('admin.channels.index')
            ->with('success', 'تم تحديث القناة بنجاح');
    }

    public function destroy(Channel $channel)
    {
        $channel->delete();

        return redirect()->route('admin.channels.index')
            ->with('success', 'تم حذف القناة بنجاح');
    }
}
