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
                            $query->where('stage_id', 5);
                        })
                        ->orWhere(function ($query) {
                            // Create FLR
                            $query->where('stage_id', 6);
                        });
            })
                ->whereNull('deleted_at')
                ->count();

            // ========================================
            // 1. TOTAL SLA STANDARD
            // ========================================

            $DocumentsPendingLegal = TspRequestDocument::where(function ($query) {
                $query->whereIn('stage_id', [2, 3, 5])
                    ->orWhere('substage_id', 3);
            })
                ->whereNull('deleted_at');


            // ========================================
            // 2. AMBIL DATA HISTORY
            // ========================================
            // $requestDocumentIds = TspRequestDocument::whereIn('stage_id', [2])->whereNull('deleted_at')->pluck('id')->toArray();

            $histories = TspRequestDocumentHistory::whereIn('request_document_id', $DocumentsPendingLegal->pluck('id')->toArray())
                ->whereNotNull('created_at')
                ->orderBy('request_document_id')
                ->orderBy('created_at')
                ->get()
                ->groupBy('request_document_id');



            // ========================================
            // 3. HITUNG ACTUAL SLA BERDASARKAN ACTION
            // ========================================
            $totalActualSlaPendingLegal = 0;
            $totalSlaStandard = 0;
            $countActualPendingLegal = 0;

            foreach ($histories as $documentId => $documentHistories) {

                // Pastikan history berurutan berdasarkan waktu
                $documentHistories = $documentHistories
                    ->sortBy([
                        ['created_at', 'asc'],
                        ['id', 'asc'],
                    ])
                    ->values();

                // Helper untuk menghitung pasangan action
                $calculateActionSla = function (
                    $histories,
                    $startActions,
                    $endAction,
                    $stageId,
                    $subStageId = null
                ) {
                    $totalSla = 0;
                    $totalSlaStandard = 0;
                    $pendingStarts = [];

                    foreach ($histories as $history) {

                        // Simpan waktu mulai
                        if (in_array($history->action, $startActions, true)) {
                            $pendingStarts[] = $history;
                        }

                        // Jika menemukan action selesai
                        if ($history->action === $endAction && count($pendingStarts) > 0) {

                            // Ambil start paling awal yang belum dipasangkan
                            $startHistory = array_shift($pendingStarts);

                            $actualSla = Carbon::parse($startHistory->created_at)
                                ->diffInSeconds(
                                    Carbon::parse($history->created_at)
                                ) / 3600;

                            $totalSla += $actualSla;

                            if ($subStageId !== null) {
                                $totalSlaStandard += TspRequestSubStage::find($subStageId)->sla_hours ?? 0;
                            } else {
                                $totalSlaStandard += TspRequestStage::find($stageId)->sla_hours ?? 0;
                            }
                        }
                    }

                    return [$totalSla, $totalSlaStandard];
                };

                // 1. Submit -> Submit Legal Drafting
                [$slaSubmit, $slaSubmitStandard] = $calculateActionSla(
                    $documentHistories,
                    [TspAction::SUBMIT],
                    TspAction::LD_SUBMIT,
                    2
                );

                // 2 & 3. Request Revision / Revisi LD by User
                //    -> Revisi Legal Drafting
                // Semua siklus revisi dihitung.
                [$slaRevision, $slaRevisionStandard] = $calculateActionSla(
                    $documentHistories,
                    [
                        TspAction::LD_REQUEST_REVISION_USER,
                        TspAction::LD_REVISION_BY_USER,
                    ],
                    TspAction::LD_REVISION_BY_ADMIN,
                    3,
                    3
                );

                // 4. Upload Final Document -> Create Form Legal Review
                [$slaLegalReview, $slaLegalReviewStandard] = $calculateActionSla(
                    $documentHistories,
                    [TspAction::UPLOAD_FINAL_DOCUMENT],
                    TspAction::CREATE_FLR,
                    5
                );

                // Akumulasi Actual SLA per dokumen
                $actualSlaDocument = $slaSubmit
                    + $slaRevision
                    + $slaLegalReview;

                $totalActualSlaPendingLegal += $actualSlaDocument;
                $totalSlaStandard += $slaSubmitStandard + $slaRevisionStandard + $slaLegalReviewStandard;

                if ($actualSlaDocument > 0) {
                    $countActualPendingLegal++;
                }
            }

            // ========================================
            // 4. TOTAL ACTUAL SLA DAN ACHIEVEMENT
            // ========================================

            $totalActualSla = $totalActualSlaPendingLegal;

            $achSlaLegal = $totalActualSla > 0
                ? round(($totalSlaStandard / $totalActualSla) * 100, 2)
                : 0;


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
                            // Final Contract
                            $query->where('stage_id', 9);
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


            // HITUNG SLA ACHIEVEMENT USER
            //DOKUMEN YANG SUDAH MELEWATI USER REVIEW
            $DocumentUserReview = TspRequestDocument::where(function ($query) {
                $query->whereIn('stage_id', [3, 6, 9])
                    ->orWhereIn('substage_id', [1, 3, 4, 6]);
            })
                ->whereNull('deleted_at');


            // AMBIL DATA HISTORY YANG SUDAH MELEWATI USER REVIEW

            $histories = TspRequestDocumentHistory::whereIn('request_document_id', $DocumentUserReview->pluck('id')->toArray())
                ->whereNotNull('created_at')
                ->orderBy('request_document_id')
                ->orderBy('created_at')
                ->get()
                ->groupBy('request_document_id');

            // ========================================
            // HITUNG ACTUAL SLA BERDASARKAN ACTION
            // ========================================
            $totalStandardSlaUserReview = 0;
            $totalActualSlaUserReview = 0;

            // Helper untuk menghitung pasangan action
            $calculateActionSla = function (
                $histories,
                $startActions,
                $endActions,
                $stageId,
                $subStageId = null
            ) {
                $totalSla = 0;
                $totalSlaStandard = 0;
                $pendingStarts = [];

                // Pastikan parameter selalu berbentuk array
                $startActions = (array) $startActions;
                $endActions = (array) $endActions;

                foreach ($histories as $history) {

                    // Simpan action awal
                    if (in_array($history->action, $startActions, true)) {
                        $pendingStarts[] = $history;
                    }

                    // Cari action akhir
                    if (in_array($history->action, $endActions, true) && count($pendingStarts) > 0) {

                        // Pasangkan dengan action awal yang paling dahulu
                        $startHistory = array_shift($pendingStarts);

                        $actualSla = Carbon::parse($startHistory->created_at)
                            ->diffInSeconds(
                                Carbon::parse($history->created_at)
                            ) / 3600;

                        $totalSla += $actualSla;

                        if ($subStageId !== null) {
                            $totalSlaStandard += TspRequestSubStage::find($subStageId)->sla_hours ?? 0;
                        } else {
                            $totalSlaStandard += TspRequestStage::find($stageId)->sla_hours ?? 0;
                        }
                    }
                }

                return [$totalSla, $totalSlaStandard];
            };

            foreach ($histories as $documentId => $documentHistories) {

                // Pastikan history berurutan berdasarkan waktu
                $documentHistories = $documentHistories
                    ->sortBy([
                        ['created_at', 'asc'],
                        ['id', 'asc'],
                    ])
                    ->values();


                // User Review LD
                [$slaUserReviewLD, $slaUserReviewLDStandard] = $calculateActionSla(
                    $documentHistories,
                    [TspAction::LD_SUBMIT],
                    [
                        TspAction::LD_REQUEST_REVISION_USER,
                        TspAction::LD_VERIFIED_USER
                    ],
                    3,
                    1
                );
                $totalActualSlaUserReview += $slaUserReviewLD;
                $totalStandardSlaUserReview += $slaUserReviewLDStandard;

                // User Review LD After Revision LD By Admin (Request Revision From User)
                [$slaUserReviewAfterRevisionLD, $slaUserReviewAfterRevisionLDStandard] = $calculateActionSla(
                    $documentHistories,
                    [TspAction::LD_REVISION_BY_ADMIN],
                    [
                        TspAction::LD_REQUEST_REVISION_USER,
                        TspAction::LD_VERIFIED_USER
                    ],
                    3,
                    1
                );

                $totalActualSlaUserReview += $slaUserReviewAfterRevisionLD;
                $totalStandardSlaUserReview += $slaUserReviewAfterRevisionLDStandard;

                // User Revision LD
                [$slaUserRevisionLD, $slaUserRevisionLDStandard] = $calculateActionSla(
                    $documentHistories,
                    [TspAction::LD_REQUEST_REVISION_COMMITTEE],
                    [TspAction::LD_REVISION_BY_USER],
                    3,
                    3
                );
                $totalActualSlaUserReview += $slaUserRevisionLD;
                $totalStandardSlaUserReview += $slaUserRevisionLDStandard;

                // User Review FLR
                [$slaUserReviewFLR, $slaUserReviewFLRStandard] = $calculateActionSla(
                    $documentHistories,
                    [TspAction::CREATE_FLR],
                    [TspAction::FLR_REQUEST_REVISION_USER, TspAction::FLR_VERIFIED_USER],
                    6,
                    4
                );
                $totalActualSlaUserReview += $slaUserReviewFLR;
                $totalStandardSlaUserReview += $slaUserReviewFLRStandard;

                // Upload Customer Signed Document
                [$slaUserUploadCustomerSigned, $slaUserUploadCustomerSignedStandard] = $calculateActionSla(
                    $documentHistories,
                    [TspAction::UPLOAD_CUSTOMER_SIGNED_DOCUMENT],
                    [TspAction::CONFIRM_DOCUMENT_FILING],
                    3,
                    2
                );
                $totalActualSlaUserReview += $slaUserUploadCustomerSigned;
                $totalStandardSlaUserReview += $slaUserUploadCustomerSignedStandard;
            }

            // HITUNG ACHIEVEMENT USER REVIEW
            $achSlaUser = $totalActualSlaUserReview > 0
                ? round(($totalStandardSlaUserReview / $totalActualSlaUserReview) * 100, 2)
                : 0;


            // HITUNG SLA ACHIEVEMENT COMMITTEE
            $DocumentsCommitteeReview = TspRequestDocument::where(function ($query) {
                $query->whereIn('stage_id', [3, 6])
                    ->orWhereIn('substage_id', [2, 5]);
            })
                ->whereNull('deleted_at');

            // AMBIL DATA HISTORY
            $historiesComittee = TspRequestDocumentHistory::whereIn('request_document_id', $DocumentsCommitteeReview->pluck('id')->toArray())
                ->whereNotNull('created_at')
                ->orderBy('request_document_id')
                ->orderBy('created_at')
                ->get()
                ->groupBy('request_document_id');

            $totalStandardSlaCommittee = 0;
            $totalActualSlaCommittee = 0;

            foreach ($historiesComittee as $documentId => $documentHistories) {

                // Pastikan history berurutan berdasarkan waktu
                $documentHistories = $documentHistories
                    ->sortBy([
                        ['created_at', 'asc'],
                        ['id', 'asc'],
                    ])
                    ->values();

                // Comittee Review LD
                [$slaActualReviewLDComittee, $slaStandardReviewLDComittee] = $calculateActionSla(
                    $documentHistories,
                    [TspAction::LD_VERIFIED_USER],
                    [
                        TspAction::LD_REQUEST_REVISION_COMMITTEE,
                        TspAction::LD_VERIFIED_COMMITTEE
                    ],
                    3,
                    2
                );
                $totalActualSlaCommittee += $slaActualReviewLDComittee;
                $totalStandardSlaCommittee += $slaStandardReviewLDComittee;

                // Comittee Review LD After Revision By Admin
                [$slaActualReviewLDAfterRevisionByAdmin, $slaStandardReviewLDAfterRevisionByAdmin] = $calculateActionSla(
                    $documentHistories,
                    [TspAction::LD_REVISION_BY_ADMIN],
                    [TspAction::LD_VERIFIED_COMMITTEE],
                    3,
                    2
                );
                $totalActualSlaCommittee += $slaActualReviewLDAfterRevisionByAdmin;
                $totalStandardSlaCommittee += $slaStandardReviewLDAfterRevisionByAdmin;

                // Committee Review FLR
                [$slaActualReviewFLRComittee, $slaStandardReviewFLRComittee] = $calculateActionSla(
                    $documentHistories,
                    [TspAction::FLR_VERIFIED_USER],
                    [TspAction::FLR_REQUEST_REVISION_COMMITTEE, TspAction::FLR_VERIFIED_COMMITTEE],
                    6,
                    5
                );
                $totalActualSlaCommittee += $slaActualReviewFLRComittee;
                $totalStandardSlaCommittee += $slaStandardReviewFLRComittee;

                // Committee Review FLR After Revision By Admin
                [$slaActualReviewFLRAfterRevisionByAdmin, $slaStandardReviewFLRAfterRevisionByAdmin] = $calculateActionSla(
                    $documentHistories,
                    [TspAction::FLR_REVISION],
                    [TspAction::FLR_REQUEST_REVISION_COMMITTEE, TspAction::FLR_VERIFIED_COMMITTEE],
                    6,
                    5
                );
                $totalActualSlaCommittee += $slaActualReviewFLRAfterRevisionByAdmin;
                $totalStandardSlaCommittee += $slaStandardReviewFLRAfterRevisionByAdmin;

                // // Committee Review FLR After Another Committee Verified
                // [$slaActualReviewFLRAfterAnotherCommittee, $slaStandardReviewFLRAfterAnotherCommittee] = $calculateActionSla(
                //     $documentHistories,
                //     [TspAction::FLR_VERIFIED_COMMITTEE],
                //     [TspAction::FLR_REQUEST_REVISION_COMMITTEE, TspAction::FLR_VERIFIED_COMMITTEE],
                //     6,
                //     5
                // );
                // $totalActualSlaCommittee += $slaActualReviewFLRAfterAnotherCommittee;
                // $totalStandardSlaCommittee += $slaStandardReviewFLRAfterAnotherCommittee;
            }



            // 5. HITUNG ACHIEVEMENT
            $achSlaCommittee = $totalActualSlaCommittee > 0
                ? round(($totalStandardSlaCommittee / $totalActualSlaCommittee) * 100, 2)
                : 0;

            // HITUNG SLA ACHIEVEMENT BOD
            // 1. TOTAL SLA STANDARD

            $subStage7 = TspRequestStage::find(7);

            $DocumentsSubStage7 = TspRequestDocument::where('stage_id', '>', 7)->whereNull('deleted_at');

            // sla_hours
            $totalSlaStandardSubStage7 = ($subStage7->sla_hours ?? 0) * $DocumentsSubStage7->count();

            // 2. AMBIL DATA HISTORY
            $historiesBOD = TspRequestDocumentHistory::whereIn('request_document_id', $DocumentsSubStage7->pluck('id')->toArray())
                ->whereNotNull('created_at')
                ->orderBy('request_document_id')
                ->orderBy('created_at')
                ->get()
                ->groupBy('request_document_id');

            $totalActualSlaBOD = 0;

            foreach ($historiesBOD as $documentHistories) {

                // Ambil history Verified FLR committee terakhir
                $VerifiedCommittee = $documentHistories
                    ->where('action', TspAction::FLR_VERIFIED_COMMITTEE)
                    ->last();

                if (!$VerifiedCommittee) {
                    continue;
                }

                // Ambil Upload BOD Signed Document yang terakhir setelah Verified FLR Committee
                $uploadBodSignedDocument = $documentHistories
                    ->filter(function ($history) use ($VerifiedCommittee) {

                        return $history->action === TspAction::UPLOAD_BOD_SIGNED_DOCUMENT
                            && (
                                $history->created_at > $VerifiedCommittee->created_at
                                || (
                                    $history->created_at == $VerifiedCommittee->created_at
                                    && $history->id > $VerifiedCommittee->id
                                )
                            );
                    })
                    ->last();

                if (!$uploadBodSignedDocument) {
                    continue;
                }

                // Actual SLA = Upload BOD Signed Document - Verified FLR Committee
                $actualSla = Carbon::parse($VerifiedCommittee->created_at)
                    ->diffInSeconds(
                        Carbon::parse($uploadBodSignedDocument->created_at)
                    ) / 3600;

                $totalActualSlaBOD += $actualSla;
            }

            // 5. HITUNG ACHIEVEMENT
            $achSlaBOD = $totalActualSlaBOD > 0
                ? round(($totalSlaStandardSubStage7 / $totalActualSlaBOD) * 100, 2)
                : 0;

            return response()->json([
                'success' => true,
                'message' => 'Successfully retrieved pending review data.',
                'data' => [

                    'user_review' => $userReview,

                    'committee_review' => $committeeReview,

                    'bod_review' => $bodReview,
                    'ach_sla_user' => $achSlaUser,

                    'ach_sla_committee' => $achSlaCommittee,
                    'ach_sla_bod' => $achSlaBOD,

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
