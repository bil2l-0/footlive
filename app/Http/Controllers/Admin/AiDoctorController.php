<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AiDoctor\ProjectScanner;
use App\Services\AiDoctor\RepairProposalService;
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
            'aiEnabled' => (bool) config('ai-doctor.ai_enabled'),
            'proposals' => $repairs->allPending(),
            'githubReady' => filled(config('ai-doctor.github_token')),
        ]);
    }

    public function scan(ProjectScanner $scanner, RepairProposalService $repairs): RedirectResponse
    {
        try {
            $report = $scanner->scan();
            $newProposals = $repairs->createFromReport($report);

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

    public function approve(string $proposal, RepairProposalService $repairs): RedirectResponse
    {
        try {
            $result = $repairs->submit($proposal);

            return redirect()->route('admin.ai-doctor.index')
                ->with('success', 'تم إرسال الإصلاح إلى GitHub للمراجعة: '.($result['pull_request_url'] ?? ''));
        } catch (Throwable $exception) {
            report($exception);

            return redirect()->route('admin.ai-doctor.index')
                ->with('error', 'تعذر إرسال الإصلاح. تأكد من إعداد GitHub Token وأن الملف لم يتغير منذ الفحص.');
        }
    }

    public function reject(string $proposal, RepairProposalService $repairs): RedirectResponse
    {
        try {
            $repairs->reject($proposal);

            return redirect()->route('admin.ai-doctor.index')
                ->with('success', 'تم رفض مقترح الإصلاح.');
        } catch (Throwable $exception) {
            report($exception);

            return redirect()->route('admin.ai-doctor.index')
                ->with('error', 'تعذر رفض المقترح.');
        }
    }
}
