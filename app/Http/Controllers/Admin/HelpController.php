<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminHelpSearchRequest;
use App\Services\Admin\AdminHelpService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HelpController extends Controller
{
    public function index(AdminHelpSearchRequest $request, AdminHelpService $helpService): View
    {
        abort_unless($request->user()?->isAdmin() === true, 403);

        $validated = $request->validated();
        $searchQuery = is_string($validated['q'] ?? null) ? $validated['q'] : '';
        $topicSlug = is_string($validated['assunto'] ?? null) ? $validated['assunto'] : '';

        $faqData = $helpService->queryFaq($searchQuery, $topicSlug);

        return view('admin.help.index', [
            'topics' => $faqData['topics'],
            'sections' => $faqData['sections'],
            'totalQuestions' => $faqData['total_questions'],
            'filters' => [
                'q' => $searchQuery,
                'assunto' => $topicSlug,
            ],
        ]);
    }

    public function manual(Request $request, AdminHelpService $helpService): View
    {
        abort_unless($request->user()?->isAdmin() === true, 403);

        return view('admin.help.manual', [
            'chapters' => $helpService->manualChapters(),
        ]);
    }
}
