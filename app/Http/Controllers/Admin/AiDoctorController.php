<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AiDoctor\ProjectScanner;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Throwable;

class AiDoctorController extends Controller
{
    public function index(ProjectScanner $scanner): View
    {
        return view('admin.ai-doctor.index', [
            'report' => $scanner->latestReport(),
            'history' => $scanner->recentReports(),
            'aiEnabled' => (bool) config('ai-doctor.ai_enabled'),
        ]);
    }

    public function scan(ProjectScanner $scanner): RedirectResponse
    {
        try {
            $report = $scanner->scan();

            return redirect()
                ->route('admin.ai-doctor.index')
                ->with('success', 'اكتمل الفحص. '.$report['summary']['failed'].' أخطاء و'.$report['summary']['warnings'].' تحذيرات.');
        } catch (Throwable $exception) {
            report(new \RuntimeException('FootLive AI Doctor scan failed.'));

            return redirect()
                ->route('admin.ai-doctor.index')
                ->with('error', 'تعذر إكمال الفحص. راجع سجل Laravel أو إعدادات الخادم.');
        }
    }
}
