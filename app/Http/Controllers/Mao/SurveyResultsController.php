<?php

namespace App\Http\Controllers\Mao;

use App\Http\Controllers\Controller;
use App\Models\FarmerSurveyResponse;
use App\Services\Feedback\ModelFeedbackService;
use App\Support\MaoScope;
use App\Support\SchemaCache;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * SQA 2026-12-04 (TC-SRV-009, owner decision): MAO Staff read the farmers' survey answers, read-only. Averages of the
 * three questions (1 to 5) per subject (yield prediction, weather forecast, advisories, iClimate as a whole) and the
 * written comments, newest first, over ModelFeedbackService::WINDOW_DAYS. Staff assigned to barangays see only theirs.
 * IT keeps reviewing and deciding on the same answers (ModelFeedbackService); nothing is changed here.
 */
class SurveyResultsController extends Controller
{
    public function index(Request $request, ModelFeedbackService $feedback): View
    {
        $scope = MaoScope::barangays($request->user());
        $ready = SchemaCache::hasTable('farmer_survey_responses');

        $base = fn () => FarmerSurveyResponse::query()
            ->where('created_at', '>=', CarbonImmutable::now()->subDays(ModelFeedbackService::WINDOW_DAYS))
            ->when($scope !== null, fn ($q) => $q->whereIn('barangay', $scope));

        $rows = $ready ? $base()->get(['id', 'subject', 'useful', 'accurate', 'helpful']) : collect();
        $subjects = [];
        foreach (FarmerSurveyResponse::SUBJECTS as $subject) {
            $subjects[$subject] = ['label' => __('farmer.survey.subjects.'.$subject)] + $feedback->tally($rows->where('subject', $subject));
        }

        $comments = $ready
            ? $base()->whereNotNull('comment')->where('comment', '!=', '')->with('user:id,name')
                ->orderByDesc('created_at')->orderByDesc('id')->paginate(20)->withQueryString()
            : null;

        return view('mao.survey-results', [
            'all' => $feedback->tally($rows),
            'subjects' => $subjects,
            'comments' => $comments,
            'windowDays' => ModelFeedbackService::WINDOW_DAYS,
            'isFiltered' => MaoScope::isFiltered($request->user()),
            'scopedBarangays' => $scope,
        ]);
    }
}
