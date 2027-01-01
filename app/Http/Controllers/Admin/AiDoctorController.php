<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AiDoctor\ProjectScanner;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Throwable;

class AiDoctorController extends Controller
{
    public function index(ProjectScanner $scanner, RepairProposalService $repairs): View
    {
        return view('admin.ai-doctor.index', [
            'report' => $scanner->latestReport(),
            'history' => $scanner->recentReports(),
            'aiEnabled' => (bool) config('ai-doctor.ai_enabled'),\n            'proposals' => $repairs->allPending(),\n            'githubReady' => filled(config('ai-doctor.github_token')),
        ]);
    }

    public function scan(ProjectScanner $scanner, RepairProposalService $repairs): RedirectResponse
    {
        try {
            $report = $scanner->scan();\n            $newProposals = $repairs->createFromReport($report);

            return redirect()
                ->route('admin.ai-doctor.index')
                ->with('success', 'اكتمل الفحص. '.$report['summary']['failed'].' أخطاء و'.$report['summary']['warnings'].' تحذيرات. تم إنشاء '.count($newProposals).' مقترحات إصلاح.');
        } catch (Throwable $exception) {
            report($exception);

            return redirect()
                ->route('admin.ai-doctor.index')
                ->with('error', 'تعذر إكمال الفحص. راجع سجل Laravel أو إعدادات الخادم.');
        }
    }
}
