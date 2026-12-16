<?php

namespace App\Http\Controllers\Legatra\TSP;

use App\Http\Controllers\Controller;
use App\Models\Table\TspFormLegalReview;
use App\Models\Table\TspRequestDocument;
use App\Models\Table\TspRequestDocumentCustomer;
use App\Models\Table\TspRequestDocumentHistory;
use App\Models\Table\TspRequestStage;
use App\Models\Table\TspRequestSubstage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use App\Constants\TspAction;
use PhpParser\Comment\Doc;

class DashboardController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            if (Auth::user()->role_id != NULL) {
                // return redirect('/')->with('error', 'Access denied!');
            }
            return $next($request);
        });
    }

    public function index()
    {
        return view('tsp.dashboard.index');
    }

    public function getContractTypeComposition()
    {
        try {

            $baseQuery = TspRequestDocument::where('sign_status', 'Fully Signed')->whereNull('deleted_at');

            $unit = (clone $baseQuery)
                ->where('contract_type', 'Unit')
                ->count();

            $service = (clone $baseQuery)
                ->where('contract_type', 'Service')
                ->count();

            $parts = (clone $baseQuery)
                ->where('contract_type', 'Part')
                ->count();

            $reman = (clone $baseQuery)
                ->where('contract_type', 'Reman')
                ->count();

            $total = $baseQuery->count();

            return response()->json([
                'success' => true,
                'message' => 'Successfully retrieved contract type composition data.',
                'data' => [
                    'unit' => $unit,
                    'service' => $service,
                    'parts' => $parts,
                    'reman' => $reman,
                    'total' => $total,
                ]
            ]);
        } catch (\Throwable $e) {

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve contract type composition data.',
                'error_message' => $e->getMessage(),
            ], 500);
        }
    }

    public function getPendingLegalReview()
    {
        try {

            $pendingLegal = TspRequestDocument::where(function ($query) {
                $query->where(function ($query) {
                    // Revisi LD by Legal
                    $query->where('stage_id', 3)
                        ->where('substage_id', 3)
                        ->where('status_id', 10);
                })
                    ->orWhere(function ($query) {
                        // Revisi FLR by Legal
                        $query->where('stage_id', 6)
                            ->where('substage_id', 6)
                            ->where('status_id', 12);
                    })
                    ->orWhere(function ($query) {
                        // Create LD
                        $query->where('stage_id', 2);
                    })
                    ->orWhere(function ($query) {
                        // Create FLR
                        $query->where('stage_id', 5);
                    })
                    ->orWhere(function ($query) {
                        // Final Contract
                        $query->where('stage_id', 9);
                    })
                    ->orWhere(function ($query) {
                        // Document Filing
                        $query->where('stage_id', 10);
                    });
            })
                ->whereNull('deleted_at')
                ->count();

            // ========================================
            // 1. Ambil request document yang sudah ditindaklanjuti oleh legal
            // ========================================

            $DocumentsPendingLegal = TspRequestDocument::where(function ($query) {
                $query->where('stage_id', '>=', 2)
                    ->orWhere('substage_id', 3);
            })
                ->whereNull('deleted_at');


            // ========================================
            // 2. Ambil data history berdasarkan request document yang sudah ditindaklanjuti oleh legal
            // ========================================
            $histories = TspRequestDocumentHistory::whereIn('request_document_id', $DocumentsPendingLegal->pluck('id')->toArray())
                ->whereNotNull('created_at')
                ->orderBy('request_document_id')
                ->orderBy('created_at')
                ->get()
                ->groupBy('request_document_id');

            // ========================================
            // 3. Hitung actual SLA dan standar SLA berdasarkan action
            // ========================================
            $calculateActionSla = function (
                $documentHistories,
                $history,
                $action,
                $actionBreaks,
                $previousAction,
                $stageId,
                $subStageId = null
            ) {
                if ($history->action === $action) {
                    // Ambil index history saat ini dalam array documentHistories
                    $historyIndex = $documentHistories->search($history);

                    // Cari semua history sebelumnya yang memiliki action sesuai previousAction hingga menemukan action breaks
                    $previoustHistory = null;
                    for ($i = $historyIndex - 1; $i >= 0; $i--) {
                        if ($documentHistories[$i]->action === $previousAction) {
                            $previoustHistory = $documentHistories[$i];
                            break; // Hentikan loop setelah menemukan previousAction terakhir sebelum action breaks
                        }
                        if (in_array($documentHistories[$i]->action, $actionBreaks)) {
                            break; // Hentikan loop jika menemukan action breaks
                        }
                    }

                    // Hitung actual SLA dan standar SLA jika history sebelumnya ditemukan
                    if ($previoustHistory) {
                        $actualSla = Carbon::parse($previoustHistory->created_at)
                            ->diffInSeconds(
                                Carbon::parse($history->created_at)
                            ) / 3600;
                        $actualSla = $actualSla;
                        if ($subStageId) {
                            $standardSla = TspRequestSubStage::find($subStageId)->sla_hours ?? 0;
                        } else {
                            $standardSla = TspRequestStage::find($stageId)->sla_hours ?? 0;
                        }

                        return [(float) $actualSla, (float) $standardSla];
                    }
                }

                return [0, 0];
            };

            $actualSlaArr = [];
            $standardSlaArr = [];
            foreach ($histories as $documentId => $documentHistories) {
                // Pastikan history berurutan berdasarkan waktu
                $documentHistories = $documentHistories
                    ->sortBy([
                        ['created_at', 'asc'],
                        ['id', 'asc'],
                    ])
                    ->values();

                foreach ($documentHistories as $history) {
                    /**
                     * Hitung SLA Create Legal Drafting Setelah User Submit
                     * Calculation: "Submit Legal Drafting" - "Submit"
                     * Stage ID: 2
                     */
                    [$actualSlaSubmitLD, $standardSlaSubmitLD] = $calculateActionSla(
                        $documentHistories,
                        $history,
                        TspAction::LD_SUBMIT, // Current Action
                        [TspAction::LD_SUBMIT], // Action Breaks
                        TspAction::SUBMIT, // Previous Action
                        2
                    );
                    if ($actualSlaSubmitLD > 0) {
                        array_push($actualSlaArr, $actualSlaSubmitLD);
                        array_push($standardSlaArr, $standardSlaSubmitLD);
                    }

                    /**
                     * Hitung SLA Revisi Legal Drafting Setelah Diminta oleh User
                     * Calculation: "Revisi Legal Drafting" - "Request to Revision LD by User"
                     * Stage ID: 3
                     * Sub Stage ID: 3
                     */
                    [$actualSlaRevisionLD, $standardSlaRevisionLD] = $calculateActionSla(
                        $documentHistories,
                        $history,
                        TspAction::LD_REVISION_BY_ADMIN, // Current Action
                        [TspAction::LD_REVISION_BY_ADMIN], // Action Breaks
                        TspAction::LD_REQUEST_REVISION_USER, // Previous Action
                        3,
                        3
                    );
                    if ($actualSlaRevisionLD > 0) {
                        array_push($actualSlaArr, $actualSlaRevisionLD);
                        array_push($standardSlaArr, $standardSlaRevisionLD);
                    }

                    /**
                     * Hitung SLA Revisi Legal Drafting Setelah Request Document Di Revisi Oleh User
                     * Calculation: "Revisi Legal Drafting" - "Revisi LD by User"
                     * Stage ID: 3
                     * Sub Stage ID: 3
                     */
                    [$actualSlaRevisionLDAfterUserRevision, $standardSlaRevisionLDAfterUserRevision] = $calculateActionSla(
                        $documentHistories,
                        $history,
                        TspAction::LD_REVISION_BY_ADMIN, // Current Action
                        [TspAction::LD_REVISION_BY_ADMIN], // Action Breaks
                        TspAction::LD_REVISION_BY_USER, // Previous Action
                        3,
                        3
                    );
                    if ($actualSlaRevisionLDAfterUserRevision > 0) {
                        array_push($actualSlaArr, $actualSlaRevisionLDAfterUserRevision);
                        array_push($standardSlaArr, $standardSlaRevisionLDAfterUserRevision);
                    }

                    /**
                     * Hitung SLA Create Form Legal Review Setelah User Upload Final Document
                     * Calculation: "Create Form Legal Review" - "Upload Final Document"
                     * Stage ID: 5
                     */
                    [$actualSlaCreateFLR, $standardSlaCreateFLR] = $calculateActionSla(
                        $documentHistories,
                        $history,
                        TspAction::CREATE_FLR, // Current Action
                        [TspAction::CREATE_FLR], // Action Breaks
                        TspAction::UPLOAD_FINAL_DOCUMENT, // Previous Action
                        5
                    );
                    if ($actualSlaCreateFLR > 0) {
                        array_push($actualSlaArr, $actualSlaCreateFLR);
                        array_push($standardSlaArr, $standardSlaCreateFLR);
                    }

                    /**
                     * Hitung SLA Revisi Form Legal Review Setelah Diminta Oleh User
                     * Calculation: "Revisi Form Legal Review" - "Request to Revision FLR by User"
                     * Stage ID: 6
                     * Sub Stage ID: 6
                     */
                    [$actualSlaRevisionFLRRequestByUser, $standardSlaRevisionFLRRequestByUser] = $calculateActionSla(
                        $documentHistories,
                        $history,
                        TspAction::FLR_REVISION, // Current Action
                        [TspAction::FLR_REVISION], // Action Breaks
                        TspAction::FLR_REQUEST_REVISION_USER, // Previous Action
                        6,
                        6
                    );
                    if ($actualSlaRevisionFLRRequestByUser > 0) {
                        array_push($actualSlaArr, $actualSlaRevisionFLRRequestByUser);
                        array_push($standardSlaArr, $standardSlaRevisionFLRRequestByUser);
                    }

                    /**
                     * Hitung SLA Revisi Form Legal Review Setelah Diminta Oleh Committee
                     * Calculation: "Revisi Form Legal Review" - "Request to Revision FLR by Committee"
                     * Stage ID: 6
                     * Sub Stage ID: 6
                     */
                    [$actualSlaRevisionFLRRequestByCommittee, $standardSlaRevisionFLRRequestByCommittee] = $calculateActionSla(
                        $documentHistories,
                        $history,
                        TspAction::FLR_REVISION, // Current Action
                        [TspAction::FLR_REVISION], // Action Breaks
                        TspAction::FLR_REQUEST_REVISION_COMMITTEE, // Previous Action
                        6,
                        6
                    );
                    if ($actualSlaRevisionFLRRequestByCommittee > 0) {
                        array_push($actualSlaArr, $actualSlaRevisionFLRRequestByCommittee);
                        array_push($standardSlaArr, $standardSlaRevisionFLRRequestByCommittee);
                    }

                    /**
                     * Hitung SLA Document Filing
                     * Calculation: "Document Filing" - "Upload Customer Signed Document"
                     * Stage ID: 10
                     */
                    [$actualSlaDocumentFiling, $standardSlaDocumentFiling] = $calculateActionSla(
                        $documentHistories,
                        $history,
                        TspAction::DOCUMENT_FILING, // Current Action
                        [TspAction::DOCUMENT_FILING], // Action Breaks
                        TspAction::UPLOAD_CUSTOMER_SIGNED_DOCUMENT, // Previous Action
                        10
                    );
                    if ($actualSlaDocumentFiling > 0) {
                        array_push($actualSlaArr, $actualSlaDocumentFiling);
                        array_push($standardSlaArr, $standardSlaDocumentFiling);
                    }
                }
            }

            // ========================================
            // 4. HITUNG SLA ACHIEVEMENT
            // ========================================
            $totalActualSlaPendingLegal = array_sum($actualSlaArr);
            $totalSlaStandard = array_sum($standardSlaArr);
            $achSlaLegal = $totalActualSlaPendingLegal > 0
                ? round(($totalSlaStandard / $totalActualSlaPendingLegal) * 100, 2)
                : 0;

            // ========================================
            // 5. AGING DUE DATE AGREEMENT
            // ========================================    
            $agingDueDateAggrement = TspFormLegalReview::join('tsp_request_documents as documents', 'tsp_form_legal_reviews.request_document_id', '=', 'documents.id')
                ->where('documents.stage_id', 11)
                ->whereNotNull('tsp_form_legal_reviews.end_date')
                ->whereNull('documents.deleted_at')
                ->get()
                ->groupBy(function ($item) {
                    $dueDate = Carbon::parse($item->end_date);
                    $today = Carbon::today();
                    $diffInDays = $today->diffInDays($dueDate, false);

                    if ($diffInDays < 30) {
                        return 'less_than_30_days';
                    } elseif ($diffInDays >= 30 && $diffInDays < 60) {
                        return 'between_30_and_60_days';
                    } elseif ($diffInDays >= 60 && $diffInDays < 90) {
                        return 'between_60_and_90_days';
                    } else {
                        return 'more_than_90_days';
                    }
                })
                ->map(function ($group) {
                    return count($group);
                });

            return response()->json([
                'success' => true,
                'message' => 'Successfully retrieved pending legal review data.',
                'data' => [
                    'pending_legal' => $pendingLegal,
                    'ach_sla_legal' => $achSlaLegal,
                    'aging_due_date_agreement' => [
                        'less_than_30_days' => $agingDueDateAggrement->get('less_than_30_days', 0),
                        'between_30_and_60_days' => $agingDueDateAggrement->get('between_30_and_60_days', 0),
                        'between_60_and_90_days' => $agingDueDateAggrement->get('between_60_and_90_days', 0),
                        'more_than_90_days' => $agingDueDateAggrement->get('more_than_90_days', 0),
                    ]
                ]
            ]);
        } catch (\Throwable $e) {

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve pending legal review data.',
                'error_message' => $e->getMessage(),
            ], 500);
        }
    }

    public function getPendingReview()
    {
        try {

            $userReview = TspRequestDocument::where(function ($query) {
                $query->where(function ($query) {
                    // Under User Review LD
                    $query->where('stage_id', 3)
                        ->where('substage_id', 1);
                })
                    ->orWhere(function ($query) {
                        // Revision LD By User
                        $query->where('stage_id', 3)
                            ->where('substage_id', 3)
                            ->where('status_id', 11);
                    })
                    ->orWhere(function ($query) {
                        // Under User Review FLR
                        $query->where('stage_id', 6)
                            ->where('substage_id', 4);
                    })
                    ->orWhere(function ($query) {
                        // Cleared for Delivery
                        $query->where('stage_id', 8);
                    });
            })
                ->whereNull('deleted_at')
                ->count();

            $committeeReview = TspRequestDocument::where(function ($query) {
                $query->where(function ($query) {
                    $query->where('stage_id', 3)
                        ->where('substage_id', 2);
                })
                    ->orWhere(function ($query) {
                        $query->where('stage_id', 6)
                            ->where('substage_id', 5);
                    });
            })
                ->whereNull('deleted_at')
                ->count();

            $bodReview = TspRequestDocument::where('stage_id', 7)
                ->whereNull('deleted_at')
                ->count();

            // ========================================
            // 1. Ambil request document yang sudah ditindaklanjuti oleh user
            // ========================================
            $requestDocuments = TspRequestDocument::where(function ($query) {
                $query->where('stage_id', '>=', 3);
            })
                ->whereNull('deleted_at');


            // ========================================
            // 2. Ambil data history berdasarkan request document yang sudah ditindaklanjuti oleh legal
            // ========================================
            $histories = TspRequestDocumentHistory::whereIn('request_document_id', $requestDocuments->pluck('id')->toArray())
                ->whereNotNull('created_at')
                ->orderBy('request_document_id')
                ->orderBy('created_at')
                ->get()
                ->groupBy('request_document_id');


            // ========================================
            // 3. Hitung actual SLA dan standar SLA berdasarkan action
            // ========================================
            $calculateActionSla = function (
                $documentHistories,
                $history,
                $action,
                $actionBreaks,
                $previousAction,
                $stageId,
                $subStageId = null
            ) {
                if ($history->action === $action) {
                    // Ambil index history saat ini dalam array documentHistories
                    $historyIndex = $documentHistories->search($history);

                    // Cari semua history sebelumnya yang memiliki action sesuai previousAction hingga menemukan action yang sama dengan action saat ini
                    $previoustHistory = null;
                    for ($i = $historyIndex - 1; $i >= 0; $i--) {
                        if ($documentHistories[$i]->action === $previousAction) {
                            $previoustHistory = $documentHistories[$i];
                            break; // Hentikan loop setelah menemukan previousAction terakhir sebelum action breaks
                        }
                        if (in_array($documentHistories[$i]->action, $actionBreaks)) {
                            break; // Hentikan loop jika menemukan action breaks
                        }
                    }

                    // Hitung actual SLA dan standar SLA jika history sebelumnya ditemukan
                    if ($previoustHistory) {
                        $actualSla = Carbon::parse($previoustHistory->created_at)
                            ->diffInSeconds(
                                Carbon::parse($history->created_at)
                            ) / 3600;
                        $actualSla = $actualSla;
                        if ($subStageId) {
                            $standardSla = TspRequestSubStage::find($subStageId)->sla_hours ?? 0;
                        } else {
                            $standardSla = TspRequestStage::find($stageId)->sla_hours ?? 0;
                        }

                        return [(float) $actualSla, (float) $standardSla];
                    }
                }

                return [0, 0];
            };

            $actualSlaUserArr = [];
            $standardSlaUserArr = [];
            $actualSlaCommitteeArr = [];
            $standardSlaCommitteeArr = [];
            $actualSlaBodArr = [];
            $standardSlaBodArr = [];
            foreach ($histories as $documentId => $documentHistories) {
                // Pastikan history berurutan berdasarkan waktu
                $documentHistories = $documentHistories
                    ->sortBy([
                        ['created_at', 'asc'],
                        ['id', 'asc'],
                    ])
                    ->values();

                foreach ($documentHistories as $history) {
                    /**
                     * Hitung SLA User Review: Verifikasi LD Setelah Admin Submit LD 
                     * Calculation: "Verified LD by User" - "Submit Legal Drafting"
                     * Action Breaks: "Verified LD by User", "Request Revision by User"
                     * Stage ID: 3
                     * Sub Stage ID: 1
                     */
                    [$actualSlaReviewLDVerifyByUser1, $standardSlaReviewLDVerifyByUser1] = $calculateActionSla(
                        $documentHistories,
                        $history,
                        TspAction::LD_VERIFIED_USER, // Current Action
                        [TspAction::LD_VERIFIED_USER, TspAction::LD_REQUEST_REVISION_USER], // Action Breaks
                        TspAction::LD_SUBMIT, // Previous Action
                        3,
                        1
                    );
                    if ($actualSlaReviewLDVerifyByUser1 > 0) {
                        array_push($actualSlaUserArr, $actualSlaReviewLDVerifyByUser1);
                        array_push($standardSlaUserArr, $standardSlaReviewLDVerifyByUser1);
                    }

                    /**
                     * Hitung SLA User Review: Request Revision LD Setelah Admin Submit LD 
                     * Calculation: "Request to Revision LD by User" - "Submit Legal Drafting"
                     * Action Breaks: "Verified LD by User", "Request Revision by User"
                     * Stage ID: 3
                     * Sub Stage ID: 1
                     */
                    [$actualSlaReviewLDRequestRevisionByUser1, $standardSlaReviewLDRequestRevisionByUser2] = $calculateActionSla(
                        $documentHistories,
                        $history,
                        TspAction::LD_REQUEST_REVISION_USER, // Current Action
                        [TspAction::LD_VERIFIED_USER, TspAction::LD_REQUEST_REVISION_USER], // Action Breaks
                        TspAction::LD_SUBMIT, // Previous Action
                        3,
                        1
                    );
                    if ($actualSlaReviewLDRequestRevisionByUser1 > 0) {
                        array_push($actualSlaUserArr, $actualSlaReviewLDRequestRevisionByUser1);
                        array_push($standardSlaUserArr, $standardSlaReviewLDRequestRevisionByUser2);
                    }

                    /**
                     * Hitung SLA User Review: Verifikasi LD Setelah Admin Revisi LD
                     * Calculation: "Verified LD by User" - "Revisi Legal Drafting"
                     * Action Breaks: "Request Revision by User", "Verified LD by User"
                     * Stage ID: 3
                     * Sub Stage ID: 1
                     */
                    [$actualSlaReviewLDVerifyByUser2, $standardSlaReviewLDVerifyByUser2] = $calculateActionSla(
                        $documentHistories,
                        $history,
                        TspAction::LD_VERIFIED_USER, // Current Action
                        [TspAction::LD_REQUEST_REVISION_USER, TspAction::LD_VERIFIED_USER], // Action Breaks
                        TspAction::LD_REVISION_BY_ADMIN, // Previous Action
                        3,
                        1
                    );
                    if ($actualSlaReviewLDVerifyByUser2 > 0) {
                        array_push($actualSlaUserArr, $actualSlaReviewLDVerifyByUser2);
                        array_push($standardSlaUserArr, $standardSlaReviewLDVerifyByUser2);
                    }


                    /**
                     * Hitung SLA User Review: Request Revision LD Setelah Admin Revisi LD
                     * Calculation: "Request Revision by User" - "Revisi Legal Drafting"
                     * Action Breaks: "Request Revision by User", "Verified LD by User"
                     * Stage ID: 3
                     * Sub Stage ID: 1
                     */
                    [$actualSlaReviewLDRequestRevisionByUser2, $standardSlaReviewLDRequestRevisionByUser2] = $calculateActionSla(
                        $documentHistories,
                        $history,
                        TspAction::LD_REQUEST_REVISION_USER, // Current Action
                        [TspAction::LD_VERIFIED_USER, TspAction::LD_REQUEST_REVISION_USER], // Action Breaks
                        TspAction::LD_REVISION_BY_ADMIN, // Previous Action
                        3,
                        1
                    );
                    if ($actualSlaReviewLDRequestRevisionByUser2 > 0) {
                        array_push($actualSlaUserArr, $actualSlaReviewLDRequestRevisionByUser2);
                        array_push($standardSlaUserArr, $standardSlaReviewLDRequestRevisionByUser2);
                    }

                    /**
                     * Hitung SLA User Review: Revisi LD Setelah Diminta Oleh Committee
                     * Calculation: "Revisi LD by User" - "Request to Revision LD by Committee"
                     * Action Breaks: "Revisi LD by User"
                     * Stage ID: 3
                     * Sub Stage ID: 3
                     */
                    [$actualSlaRevisionLDByUser, $standardSlaRevisionLDByUser] = $calculateActionSla(
                        $documentHistories,
                        $history,
                        TspAction::LD_REVISION_BY_USER, // Current Action
                        [TspAction::LD_REVISION_BY_USER], // Action Breaks
                        TspAction::LD_REQUEST_REVISION_COMMITTEE, // Previous Action
                        3,
                        3
                    );
                    if ($actualSlaRevisionLDByUser > 0) {
                        array_push($actualSlaUserArr, $actualSlaRevisionLDByUser);
                        array_push($standardSlaUserArr, $standardSlaRevisionLDByUser);
                    }

                    /**
                     * Hitung SLA User Review: Verifikasi FLR Setelah Admin Create FRL
                     * Calculation: "Verified FLR by User" - "Create Form Legal Review"
                     * Action Breaks: "Verified FLR by User", "Request to Revision FLR by User"
                     * Stage ID: 6
                     * Sub Stage ID: 4
                     */
                    [$actualSlaReviewFLRVerifyByUser1, $standardSlaReviewFLRVerifyByUser1] = $calculateActionSla(
                        $documentHistories,
                        $history,
                        TspAction::FLR_VERIFIED_USER, // Current Action
                        [TspAction::FLR_VERIFIED_USER, TspAction::FLR_REQUEST_REVISION_USER], // Action Breaks
                        TspAction::CREATE_FLR, // Previous Action
                        6,
                        4
                    );
                    if ($actualSlaReviewFLRVerifyByUser1 > 0) {
                        array_push($actualSlaUserArr, $actualSlaReviewFLRVerifyByUser1);
                        array_push($standardSlaUserArr, $standardSlaReviewFLRVerifyByUser1);
                    }

                    /**
                     * Hitung SLA User Review: Request Revision FLR Setelah Admin Create FRL
                     * Calculation: "Request to Revision FLR by User" - "Create Form Legal Review"
                     * Action Breaks: "Request to Revision FLR by User", "Verified FLR by User"
                     * Stage ID: 6
                     * Sub Stage ID: 4
                     */
                    [$actualSlaReviewFLRRequestRevisionByUser1, $standardSlaReviewFLRRequestRevisionByUser1] = $calculateActionSla(
                        $documentHistories,
                        $history,
                        TspAction::FLR_REQUEST_REVISION_USER, // Current Action
                        [TspAction::FLR_VERIFIED_USER, TspAction::FLR_REQUEST_REVISION_USER], // Action Breaks
                        TspAction::CREATE_FLR, // Previous Action
                        6,
                        4
                    );
                    if ($actualSlaReviewFLRRequestRevisionByUser1 > 0) {
                        array_push($actualSlaUserArr, $actualSlaReviewFLRRequestRevisionByUser1);
                        array_push($standardSlaUserArr, $standardSlaReviewFLRRequestRevisionByUser1);
                    }

                    /**
                     * Hitung SLA User Review: Verifikasi FLR Setelah Admin Revisi FLR
                     * Calculation: "Verified FLR by User" - "Revision FLR by Admin"
                     * Action Breaks: "Request to Revision FLR by User", "Verified FLR by User"
                     * Stage ID: 6
                     * Sub Stage ID: 4
                     */
                    [$actualSlaReviewFLRVerifyByUser2, $standardSlaReviewFLRVerifyByUser2] = $calculateActionSla(
                        $documentHistories,
                        $history,
                        TspAction::FLR_VERIFIED_USER, // Current Action
                        [TspAction::FLR_VERIFIED_USER, TspAction::FLR_REQUEST_REVISION_USER], // Action Breaks
                        TspAction::FLR_REVISION, // Previous Action
                        6,
                        4
                    );
                    if ($actualSlaReviewFLRVerifyByUser2 > 0) {
                        array_push($actualSlaUserArr, $actualSlaReviewFLRVerifyByUser2);
                        array_push($standardSlaUserArr, $standardSlaReviewFLRVerifyByUser2);
                    }

                    /**
                     * Hitung SLA User Review: Request Revision FLR Setelah Admin Revisi FLR
                     * Calculation: "Request Revision FLR by User" - "Revision FLR by Admin"
                     * Action Breaks: "Request to Revision FLR by User", "Verified FLR by User"
                     * Stage ID: 6
                     * Sub Stage ID: 4
                     */
                    [$actualSlaReviewFLRRequestRevisionByUser2, $standardSlaReviewFLRRequestRevisionByUser2] = $calculateActionSla(
                        $documentHistories,
                        $history,
                        TspAction::FLR_REQUEST_REVISION_USER, // Current Action
                        [TspAction::FLR_VERIFIED_USER, TspAction::FLR_REQUEST_REVISION_USER], // Action Breaks
                        TspAction::FLR_REVISION, // Previous Action
                        6,
                        4
                    );
                    if ($actualSlaReviewFLRRequestRevisionByUser2 > 0) {
                        array_push($actualSlaUserArr, $actualSlaReviewFLRRequestRevisionByUser2);
                        array_push($standardSlaUserArr, $standardSlaReviewFLRRequestRevisionByUser2);
                    }

                    /**
                     * Hitung SLA Committee Review: Verifikasi LD Setelah User Verifikasi LD
                     * Calculation: "Verified LD by Committee" - "Verified LD by User"
                     * Action Breaks: "Verified LD by Committee", "Request to Revision LD by Committee"
                     * Stage ID: 3
                     * Sub Stage ID: 2
                     */
                    [$actualSlaCommitteeReviewLDVerified1, $slaSlaCommitteeReviewLDVerified1] = $calculateActionSla(
                        $documentHistories,
                        $history,
                        TspAction::LD_VERIFIED_COMMITTEE, // Current Action
                        [TspAction::LD_VERIFIED_COMMITTEE, TspAction::LD_REQUEST_REVISION_COMMITTEE], // Action Breaks
                        TspAction::LD_VERIFIED_USER, // Previous Action
                        3,
                        2
                    );
                    if ($actualSlaCommitteeReviewLDVerified1 > 0) {
                        array_push($actualSlaCommitteeArr, $actualSlaCommitteeReviewLDVerified1);
                        array_push($standardSlaCommitteeArr, $slaSlaCommitteeReviewLDVerified1);
                    }

                    /**
                     * Hitung SLA Committee Review: Request Revision LD Setelah User Verifikasi LD
                     * Calculation: "Request Revision LD by Committee" - "Verified LD by User"
                     * Action Breaks: "Verified LD by Committee", "Request to Revision LD by Committee"
                     * Stage ID: 3
                     * Sub Stage ID: 2
                     */
                    [$actualSlaCommitteeRequestRevisionLD1, $slaSlaCommitteeRequestRevisionLD1] = $calculateActionSla(
                        $documentHistories,
                        $history,
                        TspAction::LD_REQUEST_REVISION_COMMITTEE, // Current Action
                        [TspAction::LD_VERIFIED_COMMITTEE, TspAction::LD_REQUEST_REVISION_COMMITTEE], // Action Breaks
                        TspAction::LD_VERIFIED_USER, // Previous Action
                        3,
                        2
                    );
                    if ($actualSlaCommitteeRequestRevisionLD1 > 0) {
                        array_push($actualSlaCommitteeArr, $actualSlaCommitteeRequestRevisionLD1);
                        array_push($standardSlaCommitteeArr, $slaSlaCommitteeRequestRevisionLD1);
                    }

                    /**
                     * Hitung SLA Committee Review: Verifikasi LD Setelah Admin Revisi LD
                     * Calculation: "Verified LD by Committee" - "Revisi Legal Drafting"
                     * Action Breaks: "Verified LD by Committee", "Request to Revision LD by Committee"
                     * Stage ID: 3
                     * Sub Stage ID: 2
                     */
                    [$actualSlaCommitteeVerifiedLD2, $slaSlaCommitteeVerifiedLD2] = $calculateActionSla(
                        $documentHistories,
                        $history,
                        TspAction::LD_VERIFIED_COMMITTEE, // Current Action
                        [TspAction::LD_VERIFIED_COMMITTEE, TspAction::LD_REQUEST_REVISION_COMMITTEE, TspAction::LD_VERIFIED_USER], // Action Breaks
                        TspAction::LD_REVISION_BY_ADMIN, // Previous Action
                        3,
                        2
                    );
                    if ($actualSlaCommitteeVerifiedLD2 > 0) {
                        array_push($actualSlaCommitteeArr, $actualSlaCommitteeVerifiedLD2);
                        array_push($standardSlaCommitteeArr, $slaSlaCommitteeVerifiedLD2);
                    }

                    /**
                     * Hitung SLA Committee Review: Request Revision LD Setelah Admin Revisi LD
                     * Calculation: "Request to Revision LD by Committee" - "Revisi Legal Drafting"
                     * Action Breaks: "Verified LD by Committee", "Request to Revision LD by Committee"
                     * Stage ID: 3
                     * Sub Stage ID: 2
                     */
                    [$actualSlaCommitteeRequestRevisionLD2, $slaSlaCommitteeRequestRevisionLD2] = $calculateActionSla(
                        $documentHistories,
                        $history,
                        TspAction::LD_REQUEST_REVISION_COMMITTEE, // Current Action
                        [TspAction::LD_VERIFIED_COMMITTEE, TspAction::LD_REQUEST_REVISION_COMMITTEE, TspAction::LD_VERIFIED_USER], // Action Breaks
                        TspAction::LD_REVISION_BY_ADMIN, // Previous Action
                        3,
                        2
                    );
                    if ($actualSlaCommitteeRequestRevisionLD2 > 0) {
                        array_push($actualSlaCommitteeArr, $actualSlaCommitteeRequestRevisionLD2);
                        array_push($standardSlaCommitteeArr, $slaSlaCommitteeRequestRevisionLD2);
                    }

                    /**
                     * Hitung SLA Committee Review: Verifikasi LD Setelah Committe Lain Verifikasi LD
                     * Calculation: "Verified LD by Committee" - "Verified LD by Committee"
                     * Action Breaks: "Verified LD by Committee", "Request to Revision LD by Committee"
                     * Stage ID: 3
                     * Sub Stage ID: 2
                     */
                    [$actualSlaCommitteeVerifiedLDByOther, $slaSlaCommitteeVerifiedLDByOther] = $calculateActionSla(
                        $documentHistories,
                        $history,
                        TspAction::LD_VERIFIED_COMMITTEE, // Current Action
                        [TspAction::LD_VERIFIED_COMMITTEE, TspAction::LD_REQUEST_REVISION_COMMITTEE, TspAction::LD_REVISION_BY_ADMIN], // Action Breaks
                        TspAction::LD_VERIFIED_COMMITTEE, // Previous Action
                        3,
                        2
                    );
                    if ($actualSlaCommitteeVerifiedLDByOther > 0) {
                        array_push($actualSlaCommitteeArr, $actualSlaCommitteeVerifiedLDByOther);
                        array_push($standardSlaCommitteeArr, $slaSlaCommitteeVerifiedLDByOther);
                    }

                    /**
                     * Hitung SLA Committee Review: Request Revision LD Setelah Committe Lain Verifikasi LD
                     * Calculation: "Request to Revision LD by Committee" - "Verified LD by Committee"
                     * Action Breaks: "Request to Revision LD by Committee", "Verified LD by Committee"
                     * Stage ID: 3
                     * Sub Stage ID: 2
                     */
                    [$actualSlaCommitteeRequestRevisionLDByOther, $slaSlaCommitteeRequestRevisionLDByOther] = $calculateActionSla(
                        $documentHistories,
                        $history,
                        TspAction::LD_REQUEST_REVISION_COMMITTEE, // Current Action
                        [TspAction::LD_REQUEST_REVISION_COMMITTEE, TspAction::LD_VERIFIED_COMMITTEE], // Action Breaks
                        TspAction::LD_VERIFIED_COMMITTEE, // Previous Action
                        3,
                        2
                    );
                    if ($actualSlaCommitteeRequestRevisionLDByOther > 0) {
                        array_push($actualSlaCommitteeArr, $actualSlaCommitteeRequestRevisionLDByOther);
                        array_push($standardSlaCommitteeArr, $slaSlaCommitteeRequestRevisionLDByOther);
                    }

                    /**
                     * Hitung SLA Committee Review: Verifikasi FLR Setelah User Verifikasi FLR
                     * Calculation: "Verified FLR by Committee" - "Verified FLR by User"
                     * Action Breaks: "Verified FLR by Committee", "Request to Revision FLR by Committee"
                     * Stage ID: 6
                     * Sub Stage ID: 5
                     */
                    [$actualSlaCommitteeVerifiedFLRAfterUserVerifiedFLR, $slaSlaCommitteeVerifiedFLRAfterUserVerifiedFLR] = $calculateActionSla(
                        $documentHistories,
                        $history,
                        TspAction::FLR_VERIFIED_COMMITTEE, // Current Action
                        [TspAction::FLR_VERIFIED_COMMITTEE, TspAction::FLR_REQUEST_REVISION_COMMITTEE], // Action Breaks
                        TspAction::FLR_VERIFIED_USER, // Previous Action
                        6,
                        5
                    );
                    if ($actualSlaCommitteeVerifiedFLRAfterUserVerifiedFLR > 0) {
                        array_push($actualSlaCommitteeArr, $actualSlaCommitteeVerifiedFLRAfterUserVerifiedFLR);
                        array_push($standardSlaCommitteeArr, $slaSlaCommitteeVerifiedFLRAfterUserVerifiedFLR);
                    }

                    /**
                     * Hitung SLA Committee Review: Request Revision FLR Setelah User Verifikasi FLR
                     * Calculation: "Request to Revision FLR by Committee" - "Verified FLR by User"
                     * Action Breaks: "Verified FLR by Committee", "Request to Revision FLR by Committee"
                     * Stage ID: 6
                     * Sub Stage ID: 5
                     */
                    [$actualSlaCommitteeRequestRevisionFLRAfterUserVerifiedFLR, $slaSlaCommitteeRequestRevisionFLRAfterUserVerifiedFLR] = $calculateActionSla(
                        $documentHistories,
                        $history,
                        TspAction::FLR_REQUEST_REVISION_COMMITTEE, // Current Action
                        [TspAction::FLR_VERIFIED_COMMITTEE, TspAction::FLR_REQUEST_REVISION_COMMITTEE], // Action Breaks
                        TspAction::FLR_VERIFIED_USER, // Previous Action
                        6,
                        5
                    );
                    if ($actualSlaCommitteeRequestRevisionFLRAfterUserVerifiedFLR > 0) {
                        array_push($actualSlaCommitteeArr, $actualSlaCommitteeRequestRevisionFLRAfterUserVerifiedFLR);
                        array_push($standardSlaCommitteeArr, $slaSlaCommitteeRequestRevisionFLRAfterUserVerifiedFLR);
                    }

                    /**
                     * Hitung SLA Committee Review: Verifikasi FLR Setelah Committe Lain Verifikasi FLR
                     * Calculation: "Verified FLR by Committee" - "Verified FLR by Other Committee"
                     * Action Breaks: "Verified FLR by Committee", "Request to Revision FLR by Committee"
                     * Stage ID: 6
                     * Sub Stage ID: 5
                     */
                    [$actualSlaCommitteeVerifiedFLRAfterOtherCommitteeVerifiedFLR, $slaSlaCommitteeVerifiedFLRAfterOtherCommitteeVerifiedFLR] = $calculateActionSla(
                        $documentHistories,
                        $history,
                        TspAction::FLR_VERIFIED_COMMITTEE, // Current Action
                        [TspAction::FLR_VERIFIED_COMMITTEE, TspAction::FLR_REQUEST_REVISION_COMMITTEE], // Action Breaks
                        TspAction::FLR_VERIFIED_COMMITTEE, // Previous Action
                        6,
                        5
                    );
                    if ($actualSlaCommitteeVerifiedFLRAfterOtherCommitteeVerifiedFLR > 0) {
                        array_push($actualSlaCommitteeArr, $actualSlaCommitteeVerifiedFLRAfterOtherCommitteeVerifiedFLR);
                        array_push($standardSlaCommitteeArr, $slaSlaCommitteeVerifiedFLRAfterOtherCommitteeVerifiedFLR);
                    }

                    /**
                     * Hitung SLA Committee Review: Request Revision FLR Setelah Committe Lain Verifikasi FLR
                     * Calculation: "Request to Revision FLR by Committee" - "Verified FLR by Other Committee"
                     * Action Breaks: "Verified FLR by Committee", "Request to Revision FLR by Committee"
                     * Stage ID: 6
                     * Sub Stage ID: 5
                     */
                    [$actualSlaCommitteeRequestRevisionFLRAfterOtherCommitteeVerifiedFLR, $slaSlaCommitteeRequestRevisionFLRAfterOtherCommitteeVerifiedFLR] = $calculateActionSla(
                        $documentHistories,
                        $history,
                        TspAction::FLR_REQUEST_REVISION_COMMITTEE, // Current Action
                        [TspAction::FLR_VERIFIED_COMMITTEE, TspAction::FLR_REQUEST_REVISION_COMMITTEE], // Action Breaks
                        TspAction::FLR_VERIFIED_COMMITTEE, // Previous Action
                        6,
                        5
                    );
                    if ($actualSlaCommitteeRequestRevisionFLRAfterOtherCommitteeVerifiedFLR > 0) {
                        array_push($actualSlaCommitteeArr, $actualSlaCommitteeRequestRevisionFLRAfterOtherCommitteeVerifiedFLR);
                        array_push($standardSlaCommitteeArr, $slaSlaCommitteeRequestRevisionFLRAfterOtherCommitteeVerifiedFLR);
                    }

                    /**
                     * Hitung SLA BOD Review
                     * Calculation: "Upload BOD Signed Document" - "Verified FLR by Committee"
                     * Action Breaks: "Upload BOD Signed Document", "Verified FLR by Committee"
                     * Stage ID: 7
                     */
                    [$actualSlaBodReview, $slaSlaBodReview] = $calculateActionSla(
                        $documentHistories,
                        $history,
                        TspAction::UPLOAD_BOD_SIGNED_DOCUMENT, // Current Action
                        [TspAction::UPLOAD_BOD_SIGNED_DOCUMENT, TspAction::FLR_VERIFIED_COMMITTEE], // Action Breaks
                        TspAction::FLR_VERIFIED_COMMITTEE, // Previous Action
                        7
                    );
                    if ($actualSlaBodReview > 0) {
                        array_push($actualSlaBodArr, $actualSlaBodReview);
                        array_push($standardSlaBodArr, $slaSlaBodReview);
                    }
                }
            }

            // ========================================
            // 4. HITUNG SLA ACHIEVEMENT
            // ========================================
            $totalSlaActualUser = array_sum($actualSlaUserArr);
            $totalSlaStandardUser = array_sum($standardSlaUserArr);
            $achSlaUser = $totalSlaActualUser > 0
                ? round(($totalSlaStandardUser / $totalSlaActualUser) * 100, 2)
                : 0;

            $totalSlaActualCommittee = array_sum($actualSlaCommitteeArr);
            $totalSlaStandardCommittee = array_sum($standardSlaCommitteeArr);
            $achSlaCommittee = $totalSlaActualCommittee > 0
                ? round(($totalSlaStandardCommittee / $totalSlaActualCommittee) * 100, 2)
                : 0;

            $totalSlaActualBod = array_sum($actualSlaBodArr);
            $totalSlaStandardBod = array_sum($standardSlaBodArr);
            $achSlaBod = $totalSlaActualBod > 0
                ? round(($totalSlaStandardBod / $totalSlaActualBod) * 100, 2)
                : 0;

            // // HITUNG SLA ACHIEVEMENT USER
            // $DocumentUserReview = TspRequestDocument::where(function ($query) {
            //     $query->where('stage_id', ">=", 3);
            // })
            //     ->whereNull('deleted_at');


            // // AMBIL DATA HISTORY YANG SUDAH MELEWATI USER REVIEW
            // $histories = TspRequestDocumentHistory::whereIn('request_document_id', $DocumentUserReview->pluck('id')->toArray())
            //     ->whereNotNull('created_at')
            //     ->orderBy('request_document_id')
            //     ->orderBy('created_at')
            //     ->get()
            //     ->groupBy('request_document_id');

            // // ========================================
            // // HITUNG ACTUAL SLA BERDASARKAN ACTION
            // // ========================================
            // $totalStandardSlaUserReview = 0;
            // $totalActualSlaUserReview = 0;

            // // Helper untuk menghitung pasangan action
            // $calculateActionSla = function (
            //     $histories,
            //     $startActions,
            //     $endActions,
            //     $stageId,
            //     $subStageId = null
            // ) {
            //     $totalSla = 0;
            //     $totalSlaStandard = 0;
            //     $pendingStarts = [];

            //     // Pastikan parameter selalu berbentuk array
            //     $startActions = (array) $startActions;
            //     $endActions = (array) $endActions;

            //     foreach ($histories as $history) {

            //         // Simpan action awal
            //         if (in_array($history->action, $startActions, true)) {
            //             $pendingStarts[] = $history;
            //         }

            //         // Cari action akhir
            //         if (in_array($history->action, $endActions, true) && count($pendingStarts) > 0) {

            //             // Pasangkan dengan action awal yang paling dahulu
            //             $startHistory = array_shift($pendingStarts);

            //             $actualSla = Carbon::parse($startHistory->created_at)
            //                 ->diffInSeconds(
            //                     Carbon::parse($history->created_at)
            //                 ) / 3600;

            //             $totalSla += $actualSla;

            //             if ($subStageId !== null) {
            //                 $totalSlaStandard += TspRequestSubStage::find($subStageId)->sla_hours ?? 0;
            //             } else {
            //                 $totalSlaStandard += TspRequestStage::find($stageId)->sla_hours ?? 0;
            //             }
            //         }
            //     }

            //     return [$totalSla, $totalSlaStandard];
            // };

            // foreach ($histories as $documentId => $documentHistories) {

            //     // Pastikan history berurutan berdasarkan waktu
            //     $documentHistories = $documentHistories
            //         ->sortBy([
            //             ['created_at', 'asc'],
            //             ['id', 'asc'],
            //         ])
            //         ->values();


            //     // User Review LD
            //     [$slaUserReviewLD, $slaUserReviewLDStandard] = $calculateActionSla(
            //         $documentHistories,
            //         [TspAction::LD_SUBMIT],
            //         [
            //             TspAction::LD_REQUEST_REVISION_USER,
            //             TspAction::LD_VERIFIED_USER
            //         ],
            //         3,
            //         1
            //     );
            //     $totalActualSlaUserReview += $slaUserReviewLD;
            //     $totalStandardSlaUserReview += $slaUserReviewLDStandard;

            //     // User Review LD After Revision LD By Admin (Request Revision From User)
            //     [$slaUserReviewAfterRevisionLD, $slaUserReviewAfterRevisionLDStandard] = $calculateActionSla(
            //         $documentHistories,
            //         [TspAction::LD_REVISION_BY_ADMIN],
            //         [
            //             TspAction::LD_REQUEST_REVISION_USER,
            //             TspAction::LD_VERIFIED_USER
            //         ],
            //         3,
            //         1
            //     );

            //     $totalActualSlaUserReview += $slaUserReviewAfterRevisionLD;
            //     $totalStandardSlaUserReview += $slaUserReviewAfterRevisionLDStandard;

            //     // User Revision LD
            //     [$slaUserRevisionLD, $slaUserRevisionLDStandard] = $calculateActionSla(
            //         $documentHistories,
            //         [TspAction::LD_REQUEST_REVISION_COMMITTEE],
            //         [TspAction::LD_REVISION_BY_USER],
            //         3,
            //         3
            //     );
            //     $totalActualSlaUserReview += $slaUserRevisionLD;
            //     $totalStandardSlaUserReview += $slaUserRevisionLDStandard;

            //     // User Review FLR
            //     [$slaUserReviewFLR, $slaUserReviewFLRStandard] = $calculateActionSla(
            //         $documentHistories,
            //         [TspAction::CREATE_FLR],
            //         [TspAction::FLR_REQUEST_REVISION_USER, TspAction::FLR_VERIFIED_USER],
            //         6,
            //         4
            //     );
            //     $totalActualSlaUserReview += $slaUserReviewFLR;
            //     $totalStandardSlaUserReview += $slaUserReviewFLRStandard;

            //     // Upload Customer Signed Document
            //     [$slaUserUploadCustomerSigned, $slaUserUploadCustomerSignedStandard] = $calculateActionSla(
            //         $documentHistories,
            //         [TspAction::UPLOAD_CUSTOMER_SIGNED_DOCUMENT],
            //         [TspAction::CONFIRM_DOCUMENT_FILING],
            //         3,
            //         2
            //     );
            //     $totalActualSlaUserReview += $slaUserUploadCustomerSigned;
            //     $totalStandardSlaUserReview += $slaUserUploadCustomerSignedStandard;
            // }

            // // HITUNG ACHIEVEMENT USER REVIEW
            // $achSlaUser = $totalActualSlaUserReview > 0
            //     ? round(($totalStandardSlaUserReview / $totalActualSlaUserReview) * 100, 2)
            //     : 0;


            // // HITUNG SLA ACHIEVEMENT COMMITTEE
            // $DocumentsCommitteeReview = TspRequestDocument::where(function ($query) {
            //     $query->whereIn('stage_id', [3, 6])
            //         ->orWhereIn('substage_id', [2, 5]);
            // })
            //     ->whereNull('deleted_at');

            // // AMBIL DATA HISTORY
            // $historiesComittee = TspRequestDocumentHistory::whereIn('request_document_id', $DocumentsCommitteeReview->pluck('id')->toArray())
            //     ->whereNotNull('created_at')
            //     ->orderBy('request_document_id')
            //     ->orderBy('created_at')
            //     ->get()
            //     ->groupBy('request_document_id');

            // $totalStandardSlaCommittee = 0;
            // $totalActualSlaCommittee = 0;

            // foreach ($historiesComittee as $documentId => $documentHistories) {

            //     // Pastikan history berurutan berdasarkan waktu
            //     $documentHistories = $documentHistories
            //         ->sortBy([
            //             ['created_at', 'asc'],
            //             ['id', 'asc'],
            //         ])
            //         ->values();

            //     // Comittee Review LD
            //     [$slaActualReviewLDComittee, $slaStandardReviewLDComittee] = $calculateActionSla(
            //         $documentHistories,
            //         [TspAction::LD_VERIFIED_USER],
            //         [
            //             TspAction::LD_REQUEST_REVISION_COMMITTEE,
            //             TspAction::LD_VERIFIED_COMMITTEE
            //         ],
            //         3,
            //         2
            //     );
            //     $totalActualSlaCommittee += $slaActualReviewLDComittee;
            //     $totalStandardSlaCommittee += $slaStandardReviewLDComittee;

            //     // Comittee Review LD After Revision By Admin
            //     [$slaActualReviewLDAfterRevisionByAdmin, $slaStandardReviewLDAfterRevisionByAdmin] = $calculateActionSla(
            //         $documentHistories,
            //         [TspAction::LD_REVISION_BY_ADMIN],
            //         [TspAction::LD_VERIFIED_COMMITTEE],
            //         3,
            //         2
            //     );
            //     $totalActualSlaCommittee += $slaActualReviewLDAfterRevisionByAdmin;
            //     $totalStandardSlaCommittee += $slaStandardReviewLDAfterRevisionByAdmin;

            //     // Committee Review FLR
            //     [$slaActualReviewFLRComittee, $slaStandardReviewFLRComittee] = $calculateActionSla(
            //         $documentHistories,
            //         [TspAction::FLR_VERIFIED_USER],
            //         [TspAction::FLR_REQUEST_REVISION_COMMITTEE, TspAction::FLR_VERIFIED_COMMITTEE],
            //         6,
            //         5
            //     );
            //     $totalActualSlaCommittee += $slaActualReviewFLRComittee;
            //     $totalStandardSlaCommittee += $slaStandardReviewFLRComittee;

            //     // Committee Review FLR After Revision By Admin
            //     [$slaActualReviewFLRAfterRevisionByAdmin, $slaStandardReviewFLRAfterRevisionByAdmin] = $calculateActionSla(
            //         $documentHistories,
            //         [TspAction::FLR_REVISION],
            //         [TspAction::FLR_REQUEST_REVISION_COMMITTEE, TspAction::FLR_VERIFIED_COMMITTEE],
            //         6,
            //         5
            //     );
            //     $totalActualSlaCommittee += $slaActualReviewFLRAfterRevisionByAdmin;
            //     $totalStandardSlaCommittee += $slaStandardReviewFLRAfterRevisionByAdmin;

            //     // // Committee Review FLR After Another Committee Verified
            //     // [$slaActualReviewFLRAfterAnotherCommittee, $slaStandardReviewFLRAfterAnotherCommittee] = $calculateActionSla(
            //     //     $documentHistories,
            //     //     [TspAction::FLR_VERIFIED_COMMITTEE],
            //     //     [TspAction::FLR_REQUEST_REVISION_COMMITTEE, TspAction::FLR_VERIFIED_COMMITTEE],
            //     //     6,
            //     //     5
            //     // );
            //     // $totalActualSlaCommittee += $slaActualReviewFLRAfterAnotherCommittee;
            //     // $totalStandardSlaCommittee += $slaStandardReviewFLRAfterAnotherCommittee;
            // }



            // // 5. HITUNG ACHIEVEMENT
            // $achSlaCommittee = $totalActualSlaCommittee > 0
            //     ? round(($totalStandardSlaCommittee / $totalActualSlaCommittee) * 100, 2)
            //     : 0;

            // // HITUNG SLA ACHIEVEMENT BOD
            // // 1. TOTAL SLA STANDARD

            // $subStage7 = TspRequestStage::find(7);

            // $DocumentsSubStage7 = TspRequestDocument::where('stage_id', '>', 7)->whereNull('deleted_at');

            // // sla_hours
            // $totalSlaStandardSubStage7 = ($subStage7->sla_hours ?? 0) * $DocumentsSubStage7->count();

            // // 2. AMBIL DATA HISTORY
            // $historiesBOD = TspRequestDocumentHistory::whereIn('request_document_id', $DocumentsSubStage7->pluck('id')->toArray())
            //     ->whereNotNull('created_at')
            //     ->orderBy('request_document_id')
            //     ->orderBy('created_at')
            //     ->get()
            //     ->groupBy('request_document_id');

            // $totalActualSlaBOD = 0;

            // foreach ($historiesBOD as $documentHistories) {

            //     // Ambil history Verified FLR committee terakhir
            //     $VerifiedCommittee = $documentHistories
            //         ->where('action', TspAction::FLR_VERIFIED_COMMITTEE)
            //         ->last();

            //     if (!$VerifiedCommittee) {
            //         continue;
            //     }

            //     // Ambil Upload BOD Signed Document yang terakhir setelah Verified FLR Committee
            //     $uploadBodSignedDocument = $documentHistories
            //         ->filter(function ($history) use ($VerifiedCommittee) {

            //             return $history->action === TspAction::UPLOAD_BOD_SIGNED_DOCUMENT
            //                 && (
            //                     $history->created_at > $VerifiedCommittee->created_at
            //                     || (
            //                         $history->created_at == $VerifiedCommittee->created_at
            //                         && $history->id > $VerifiedCommittee->id
            //                     )
            //                 );
            //         })
            //         ->last();

            //     if (!$uploadBodSignedDocument) {
            //         continue;
            //     }

            //     // Actual SLA = Upload BOD Signed Document - Verified FLR Committee
            //     $actualSla = Carbon::parse($VerifiedCommittee->created_at)
            //         ->diffInSeconds(
            //             Carbon::parse($uploadBodSignedDocument->created_at)
            //         ) / 3600;

            //     $totalActualSlaBOD += $actualSla;
            // }

            // // 5. HITUNG ACHIEVEMENT
            // $achSlaBOD = $totalActualSlaBOD > 0
            //     ? round(($totalSlaStandardSubStage7 / $totalActualSlaBOD) * 100, 2)
            //     : 0;

            return response()->json([
                'success' => true,
                'message' => 'Successfully retrieved pending review data.',
                'data' => [

                    'user_review' => $userReview,

                    'committee_review' => $committeeReview,

                    'bod_review' => $bodReview,
                    'ach_sla_user' => $achSlaUser,
                    'ach_sla_committee' => $achSlaCommittee,
                    'ach_sla_bod' => $achSlaBod,

                ]
            ]);
        } catch (\Throwable $e) {

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve pending review data.',
                'error_message' => $e->getMessage(),
            ], 500);
        }
    }

    public function getPendingSignCustomer()
    {
        try {

            /*Total Pending Sign Customer*/
            $total = TspRequestDocument::where('sign_status', 'Partial Signed')
                ->whereNull('deleted_at')
                ->count();


            /*Top 5 Customer Pending Sign*/
            $topCustomers = TspRequestDocumentCustomer::join(
                'tsp_request_documents as documents',
                'tsp_request_document_customers.request_document_id',
                '=',
                'documents.id'
            )
                ->where(
                    'documents.sign_status',
                    'Partial Signed'
                )
                ->whereNull('documents.deleted_at')
                ->select(
                    'tsp_request_document_customers.name as customer_name',
                    DB::raw('COUNT(*) as pending_sign_count'),
                    'documents.created_at'
                )
                ->groupBy('tsp_request_document_customers.name')
                ->orderBy('pending_sign_count', 'desc')
                ->orderBy('created_at', 'asc')
                ->limit(5)
                ->get();


            $data = [
                'total' => $total,

                'top_5_customers' => $topCustomers
                    ->map(function ($customer) {
                        return [
                            'customer_name' => $customer->customer_name,
                            'pending_sign_count' => (int) $customer->pending_sign_count,
                        ];
                    })
                    ->values(),
            ];


            return response()->json([
                'success' => true,
                'message' => 'Successfully retrieved pending sign customer data.',
                'data' => $data
            ]);
        } catch (\Throwable $e) {

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve pending sign customer data.',
                'error_message' => $e->getMessage(),
            ], 500);
        }
    }

    public function getContractCustomerAllSite()
    {
        try {

            $data = TspRequestDocument::select('site', DB::raw('COUNT(*) as total_contract'))
                ->whereNotIn('status_id', [1, 3, 4])
                ->whereNull('deleted_at')
                ->groupBy('site')
                ->get()
                ->map(function ($item) {
                    return [
                        'site' => $item->site,
                        'total_contract' => (int) $item->total_contract,
                    ];
                })
                ->values();

            return response()->json([
                'success' => true,
                'message' => 'Successfully retrieved contract customer all site data.',
                'data' => $data,
            ]);
        } catch (\Throwable $e) {

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve contract customer all site data.',
                'error_message' => $e->getMessage(),
            ], 500);
        }
    }


    public function getWaitingCustomer()
    {
        try {

            /*Total Pending Sign Customer*/
            $total = TspRequestDocument::where('stage_id', 4)
                ->whereNull('deleted_at')
                ->count();


            /*Top 5 Customer Pending Sign*/
            $topCustomers = TspRequestDocumentCustomer::join(
                'tsp_request_documents as documents',
                'tsp_request_document_customers.request_document_id',
                '=',
                'documents.id'
            )
                ->where(
                    'documents.stage_id',
                    4
                )
                ->whereNull('documents.deleted_at')
                ->select(
                    'tsp_request_document_customers.name as customer_name',
                    DB::raw('COUNT(*) as waiting_customer_count'),
                    'documents.created_at'
                )
                ->groupBy('tsp_request_document_customers.name')
                ->orderBy('waiting_customer_count', 'desc')
                ->orderBy('created_at', 'asc')
                ->limit(5)
                ->get();

            // HITUNG SLA ACHIEVEMENT NEGOTIATION
            // 1. TOTAL SLA STANDARD

            $subStage4 = TspRequestStage::find(4);

            $DocumentsSubStage4 = TspRequestDocument::where('stage_id', '>', 4)->whereNull('deleted_at');

            // sla_hours
            $totalSlaStandardSubStage4 = ($subStage4->sla_hours ?? 0) * $DocumentsSubStage4->count();

            // 2. AMBIL DATA HISTORY
            $historiesNegotiation = TspRequestDocumentHistory::whereIn('request_document_id', $DocumentsSubStage4->pluck('id')->toArray())
                ->whereNotNull('created_at')
                ->orderBy('request_document_id')
                ->orderBy('created_at')
                ->get()
                ->groupBy('request_document_id');

            $totalActualSlaNegotiation = 0;

            foreach ($historiesNegotiation as $documentHistories) {

                // Ambil history Verified LD committee terakhir
                $VerifiedCommittee = $documentHistories
                    ->where('action', TspAction::LD_VERIFIED_COMMITTEE)
                    ->last();

                if (!$VerifiedCommittee) {
                    continue;
                }

                // Ambil Upload Final Document yang terakhir setelah Verified LD Committee
                $uploadFinalDocument = $documentHistories
                    ->filter(function ($history) use ($VerifiedCommittee) {

                        return $history->action === TspAction::UPLOAD_FINAL_DOCUMENT
                            && (
                                $history->created_at > $VerifiedCommittee->created_at
                                || (
                                    $history->created_at == $VerifiedCommittee->created_at
                                    && $history->id > $VerifiedCommittee->id
                                )
                            );
                    })
                    ->last();

                if (!$uploadFinalDocument) {
                    continue;
                }

                // Actual SLA = Upload Final Document - Verified LD Committee
                $actualSla = Carbon::parse($VerifiedCommittee->created_at)
                    ->diffInSeconds(
                        Carbon::parse($uploadFinalDocument->created_at)
                    ) / 3600;

                $totalActualSlaNegotiation += $actualSla;
            }

            // 5. HITUNG ACHIEVEMENT
            $achSlaNegotiation = $totalActualSlaNegotiation > 0
                ? round(($totalSlaStandardSubStage4 / $totalActualSlaNegotiation) * 100, 2)
                : 0;


            $data = [
                'total' => $total,

                'top_5_customers' => $topCustomers
                    ->map(function ($customer) {
                        return [
                            'customer_name' => $customer->customer_name,
                            'waiting_customer_count' => (int) $customer->waiting_customer_count,
                        ];
                    })
                    ->values(),
                'ach_sla_negotiation' => $achSlaNegotiation
            ];


            return response()->json([
                'success' => true,
                'message' => 'Successfully retrieved waiting customer data.',
                'data' => $data
            ]);
        } catch (\Throwable $e) {

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve waiting customer data.',
                'error_message' => $e->getMessage(),
            ], 500);
        }
    }
}
