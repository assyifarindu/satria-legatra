<?php

namespace App\Http\Controllers\Legatra\TSP;

use App\Http\Controllers\Controller;
use App\Models\Table\TspRequestDocument;
use App\Models\Table\TspRequestDocumentCommittees;
use App\Models\Table\TspRequestDocumentFile;
use App\Models\Table\TspRequestDocumentPic;
use App\Models\Table\TspRequestDocumentCustomer;
use App\Models\Table\TspRequestDocumentCustomerPic;
use App\Models\Table\TspRequestDocumentFeedback;
use App\Models\Table\TspRequestDocumentHistory;
use App\Models\Table\TspRequestDocumentFeedbackFile;
use App\Models\Table\TspDocument;
use App\Models\Table\TspDocumentCommittee;
use App\Models\Table\TspDocumentCustomer;
use App\Models\Table\TspDocumentCustomerPic;
use App\Models\Table\TspDocumentFile;
use App\Models\Table\TspDocumentPic;
use App\Models\Table\TspDocumentRequestDocument;
use App\Models\User;
use App\Models\Department;
use App\Models\Division;
use App\Models\Table\TspFormLegalReview;
use Illuminate\Validation\Rule;
use Illuminate\Http\Request;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RealRashid\SweetAlert\Facades\Alert;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use niklasravnsborg\LaravelPdf\Facades\Pdf;
use Illuminate\Support\Facades\Http;
use Vinkla\Hashids\Facades\Hashids;
use Illuminate\Support\Carbon;
use App\Models\Table\Notification;
use Illuminate\Support\Facades\Log;
use App\Constants\TspAction;


class RequestDocumentController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    // public function __construct()
    // {
    //     $this->middleware(function ($request, $next) {
    //         if (Auth::user()->role_id != NULL) {
    //             // return redirect('/')->with('error', 'Access denied!');
    //         }
    //         return $next($request);
    //     });
    // }

    /**
     * Display a listing of the resource.
     * @return \Illuminate\View\View
     */
    public function index()
    {
        return view('tsp.request-document.index');
    }

    /**
     * Get request documents with pagination, search, and sorting.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getRequestDocuments(Request $request)
    {
        try {
            $user_id = Auth::id();
            $role = getRoles($user_id);
            $start = $request->input('start', 0);
            $draw = $request->input('draw', 1);
            $length = $request->input('length', 10);
            $searchValue = $request->input('search.value');

            //Validasi & fallback pengurutan (mencegah error offset/undefined index)
            $order = $request->input('order.0');
            $columnIndex = $order['column'] ?? null;
            $columnName = $request->input("columns.{$columnIndex}.name") ?? 'id';
            $dir = ($order['dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

            // Inisialisasi Query Base
            $query = TspRequestDocument::leftJoin('satria_legatra.tsp_request_status', 'satria_legatra.tsp_request_documents.status_id', '=', 'satria_legatra.tsp_request_status.id')
                ->leftJoin('satria_legatra.tsp_request_stages', 'satria_legatra.tsp_request_documents.stage_id', '=', 'satria_legatra.tsp_request_stages.id')
                ->leftJoin('satria_legatra.tsp_request_substages', 'satria_legatra.tsp_request_documents.substage_id', '=', 'satria_legatra.tsp_request_substages.id')
                ->leftJoin('satria.users', 'satria_legatra.tsp_request_documents.requester_id', '=', 'satria.users.id')
                ->leftJoin('satria_legatra.tsp_request_document_histories', 'satria_legatra.tsp_request_documents.id', '=', 'satria_legatra.tsp_request_document_histories.request_document_id')
                ->select(
                    'satria_legatra.tsp_request_documents.id',
                    'satria_legatra.tsp_request_documents.stage_id',
                    'satria_legatra.tsp_request_documents.substage_id',
                    'satria_legatra.tsp_request_documents.status_id',
                    'satria_legatra.tsp_request_status.status as status',
                    'satria_legatra.tsp_request_documents.ticket_number',
                    'satria_legatra.tsp_request_documents.document_number',
                    'satria_legatra.tsp_request_documents.title',
                    'satria_legatra.tsp_request_documents.contract_type',
                    'satria.users.name as requester',
                    'satria_legatra.tsp_request_documents.potential_amount',
                    'satria_legatra.tsp_request_documents.sign_status',
                    'satria_legatra.tsp_request_documents.is_project',
                    'satria_legatra.tsp_request_documents.created_at',
                    'satria_legatra.tsp_request_documents.updated_at'
                )
                ->distinct()
                ->whereNotIn('satria_legatra.tsp_request_documents.stage_id', [11]);


            if ($role === 'Admin Legal TSP') {
                $query->whereNotIn('satria_legatra.tsp_request_documents.status_id', [1, 3]);
            } else {
                $query->where(function ($q) use ($user_id) {
                    $q->where('satria_legatra.tsp_request_documents.requester_id', $user_id)
                        ->orWhere('satria_legatra.tsp_request_document_histories.assigned_to', $user_id);
                });
            }

            $query->orderByRaw("
                CASE 
                    WHEN satria_legatra.tsp_request_documents.status_id IN (3, 4) THEN 2
                    WHEN satria_legatra.tsp_request_documents.status_id < 18 THEN 0
                    ELSE 1
                END
            ")
                // ->orderBy('satria_legatra.tsp_request_documents.stage_id', 'asc')
                ->orderBy('satria_legatra.tsp_request_documents.created_at', 'asc');

            // Hitung total seluruh record secara efisien (tanpa memuat data ke memori)
            $recordsTotal = count($query->get());

            // Filtering Search
            if (!empty($searchValue)) {
                $query->where(function ($q) use ($searchValue) {
                    $q->where('satria_legatra.tsp_request_documents.document_number', 'like', '%' . $searchValue . '%')
                        ->orWhere('satria_legatra.tsp_request_documents.title', 'like', '%' . $searchValue . '%')
                        ->orWhere('satria_legatra.tsp_request_documents.ticket_number', 'like', '%' . $searchValue . '%')
                        ->orWhere('satria_legatra.tsp_request_documents.contract_type', 'like', '%' . $searchValue . '%')
                        ->orWhere('satria.users.name', 'like', '%' . $searchValue . '%');
                });
            }



            // Hitung total record setelah di-filter
            $recordsFiltered = count($query->get());



            // Ambil data terpaginasi
            $data = $query->orderBy($columnName, $dir)
                ->skip($start)
                ->take($length)
                ->get();


            // Mapping data untuk response
            $data = $data->map(function ($item) {
                return [
                    'id' => $item->id,
                    'stage_id' => $item->stage_id,
                    'substage_id' => $item->substage_id,
                    'status_id' => $item->status_id,
                    'status' => $item->status ?? '-',
                    'ticket_number' => $item->ticket_number ?? '-',
                    'document_number' => $item->document_number ?? '-',
                    'title' => $item->title ?? '-',
                    'contract_type' => $item->contract_type ?? '-',
                    'requester' => $item->requester ?? '-',
                    'potential_amount' => $item->potential_amount ?? '-',
                    'sign_status' => $item->sign_status ?? '-',
                    'project_category' => $item->is_project === null
                        ? '-'
                        : ((bool) $item->is_project ? 'Project' : 'Non-Project')
                ];
            });

            return response()->json([
                'draw'            => (int) $draw,
                'recordsTotal'    => $recordsTotal,
                'recordsFiltered' => $recordsFiltered,
                'data'            => $data
            ]);
        } catch (\Exception $e) {
            return response()->json([
                "success"       => false,
                "error_message" => $e->getMessage(),
                "message"       => "An error has occurred!"
            ], 500);
        }
    }

    /**
     * Show the form for creating a new request document.
     * @return \Illuminate\View\View
     */
    public function showCreate()
    {
        return view('tsp.request-document.create');
    }

    /**
     * Get customers based on search query.
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getCustomers(Request $request)
    {
        try {
            $search = $request->input('search', '');

            // // Login TSP
            // $triatra_base_url = env('TRIATRA_BASE_URL_API');
            // $nrp = env('TRIATRA_LOGIN_NRP');
            // $source = env('TRIATRA_LOGIN_SOURCE');
            // $login = Http::post($triatra_base_url . '/api1/auth/ext-login', [
            //     'nrp' => $nrp,
            //     'source' => $source
            // ]);
            // $access_token = $login->json()['values']['accessToken'] ?? null;

            // // Get customers
            // $getCustomers = Http::withHeaders([
            //     'Authorization' => 'Bearer ' . $access_token,
            //     'Site' => 'external'
            // ])->get($triatra_base_url . '/api2/tsp/customers');
            // $customers = $getCustomers->json()['data'] ?? [];
            $customers = [
                [
                    'id' => 2125,
                    'name' => 'ACSET PONDASI INDONUSA',
                    'nib' => null,
                    'npwp' => '806713822028000',
                    'address' => 'ACSET Building, Jalan Majapahit No.26',
                    'postal_code' => null,
                    'email' => null,
                ],
                [
                    'id' => 2126,
                    'name' => 'ADARO WAMCO PRIMA',
                    'nib' => null,
                    'npwp' => '918362351735000',
                    'address' => 'JL HAULING PARINGIN KM 69 RISA',
                    'postal_code' => '71611',
                    'email' => null,
                ],
                [
                    'id' => 2127,
                    'name' => 'AGINCOURT RESOURCES',
                    'nib' => null,
                    'npwp' => '10720811091000',
                    'address' => 'Wisma Pondok Indah 2 Suite 1201',
                    'postal_code' => '1231',
                    'email' => null,
                ],
                [
                    'id' => 2128,
                    'name' => 'Anugerah Ramos Prima',
                    'nib' => null,
                    'npwp' => '851321927216000',
                    'address' => 'Komplek Beringin Surya Damai Blok X',
                    'postal_code' => null,
                    'email' => null,
                ],
                [
                    'id' => 2129,
                    'name' => 'ASTRA INTERNATIONAL TBK',
                    'nib' => null,
                    'npwp' => '13025846092000',
                    'address' => 'LT 58-63 GEDUNG MENARA ASTRA',
                    'postal_code' => '122',
                    'email' => null,
                ],
                [
                    'id' => 2130,
                    'name' => 'ASYATEK INDONESIA',
                    'nib' => null,
                    'npwp' => '29019247417000',
                    'address' => 'KOMP PCI BLOK D46 NO 23 RT004 RW004',
                    'postal_code' => '3166',
                    'email' => null,
                ],
                [
                    'id' => 2131,
                    'name' => 'ATHA MARTH NAHA KRAMO',
                    'nib' => null,
                    'npwp' => '28528537727000',
                    'address' => 'JL. IR. JUANDA RT 006',
                    'postal_code' => '77212',
                    'email' => null,
                ],
                [
                    'id' => 2132,
                    'name' => 'AZZKA JAYA MANDIRI',
                    'nib' => null,
                    'npwp' => '430556175407000',
                    'address' => 'AIR MANCUR II RT.001 RW.004',
                    'postal_code' => '17152',
                    'email' => null,
                ],
                [
                    'id' => 2133,
                    'name' => 'BERKAH PERMATA GEMILANG',
                    'nib' => null,
                    'npwp' => '826717308721000',
                    'address' => 'JL.RE Martadinata GG Hasanudin No 3',
                    'postal_code' => '75251',
                    'email' => null,
                ],
                [
                    'id' => 2134,
                    'name' => 'BINA BANGUN ESA',
                    'nib' => null,
                    'npwp' => '21592407432000',
                    'address' => 'Jalan Raya Narogong',
                    'postal_code' => '17131',
                    'email' => null,
                ],
                [
                    'id' => 2135,
                    'name' => 'BINA SARANA SUKSES.',
                    'nib' => null,
                    'npwp' => '24601528046000',
                    'address' => 'JALAN PLUIT SELATAN RAYA',
                    'postal_code' => '1234',
                    'email' => null,
                ],
                [
                    'id' => 2136,
                    'name' => 'BINTANG ARWANA',
                    'nib' => null,
                    'npwp' => '22293054701000',
                    'address' => 'JL.A.YANI KP.MEGAMALL BLOK E NO.3-4',
                    'postal_code' => '77554',
                    'email' => null,
                ],
                [
                    'id' => 2137,
                    'name' => 'BINUANG JAYA MULIA',
                    'nib' => null,
                    'npwp' => '18340752733000',
                    'address' => 'JL. A. YANI KM 6, KOMPLEK BUNYAMIN',
                    'postal_code' => '7117',
                    'email' => null,
                ],
                [
                    'id' => 2138,
                    'name' => 'BUMIPUTERA MAHA TERPERCAYA',
                    'nib' => null,
                    'npwp' => '844316331503000',
                    'address' => 'Jalan Raya Provinsi No. 02 RT. 002',
                    'postal_code' => '72211',
                    'email' => null,
                ],
                [
                    'id' => 2139,
                    'name' => 'CAHAYA MUGIA GEMILANG',
                    'nib' => null,
                    'npwp' => '628605909407000',
                    'address' => 'RUKO DGREEN SQUARE DUKUH ZAMRUD',
                    'postal_code' => '17151',
                    'email' => null,
                ],
                [
                    'id' => 2140,
                    'name' => 'CIPTA KRIDATAMA',
                    'nib' => null,
                    'npwp' => '17972670091000',
                    'address' => 'Gedung TMT 2,3rd floor suite 301',
                    'postal_code' => '1256',
                    'email' => null,
                ],
                [
                    'id' => 2141,
                    'name' => 'CV BERAU SANGGAM ABADI',
                    'nib' => null,
                    'npwp' => '933982639727000',
                    'address' => 'JL. DURIAN III',
                    'postal_code' => '77311',
                    'email' => null,
                ],
                [
                    'id' => 2142,
                    'name' => 'CV CITRA KARYA SANTOSA',
                    'nib' => null,
                    'npwp' => '26921940712000',
                    'address' => 'Jalan Kapten Mulyono Selatan No.88',
                    'postal_code' => '72271',
                    'email' => null,
                ],
                [
                    'id' => 2143,
                    'name' => 'CV KANA SURYA GEMILANG',
                    'nib' => null,
                    'npwp' => '19971431504000',
                    'address' => 'JL. MUARA MAS RAYA BLOK B NO.19',
                    'postal_code' => '3258',
                    'email' => null,
                ],
                [
                    'id' => 2144,
                    'name' => 'CV SUKSES SARANA SEJAHTERA',
                    'nib' => null,
                    'npwp' => '916655053732000',
                    'address' => 'JL A YANI KM 21 RT.004',
                    'postal_code' => '71571',
                    'email' => null,
                ],
                [
                    'id' => 2145,
                    'name' => 'CV. PUSPA JUITA',
                    'nib' => null,
                    'npwp' => '28428860725000',
                    'address' => 'JL. MAKASSAR RT.11',
                    'postal_code' => '75',
                    'email' => null,
                ],
                [
                    'id' => 2146,
                    'name' => 'CV.CATURPILAR BERSATU',
                    'nib' => null,
                    'npwp' => '808406268085000',
                    'address' => 'Rukan Citi Square Business Park, Jl Peta Selatan C9',
                    'postal_code' => '1153',
                    'email' => null,
                ],
                [
                    'id' => 2147,
                    'name' => 'DGAS ALAM SEMESTA',
                    'nib' => null,
                    'npwp' => '24147548056000',
                    'address' => 'GEDUNG CIBIS NINE LT.12',
                    'postal_code' => '1256',
                    'email' => null,
                ],
                [
                    'id' => 2148,
                    'name' => 'DUTA FLOW HIDROLIK',
                    'nib' => null,
                    'npwp' => '16803355039000',
                    'address' => 'Rukan Green Garden Blok Z2',
                    'postal_code' => '161',
                    'email' => null,
                ],
                [
                    'id' => 2149,
                    'name' => 'Dwiwira Lestari Jaya',
                    'nib' => null,
                    'npwp' => '16845927725000',
                    'address' => 'JL. Belatuk, 06, Temindung Permai',
                    'postal_code' => '75',
                    'email' => null,
                ],
                [
                    'id' => 2151,
                    'name' => 'GARUDA ASIA SERVICE',
                    'nib' => null,
                    'npwp' => '412718090741000',
                    'address' => 'JL. NIAGA 2 RT.002',
                    'postal_code' => '75131',
                    'email' => null,
                ],
                [
                    'id' => 2152,
                    'name' => 'Gebe Prima Mandiri',
                    'nib' => null,
                    'npwp' => '904234937805000',
                    'address' => 'JL PELITA RAYA A 32 NO.15 D RT. 004',
                    'postal_code' => '77554',
                    'email' => null,
                ],
                [
                    'id' => 2153,
                    'name' => 'HAMZAH BAJA INDONESIA',
                    'nib' => null,
                    'npwp' => '414820811436000',
                    'address' => 'JL. SABILLILAH RT.003 RW.002',
                    'postal_code' => '1551',
                    'email' => null,
                ],
                [
                    'id' => 2154,
                    'name' => 'HEXINDO ADIPERKASA Tbk',
                    'nib' => null,
                    'npwp' => '13859574091000',
                    'address' => 'Jl. Pulo Kambing II KAV I & II /33',
                    'postal_code' => '1392',
                    'email' => null,
                ],
                [
                    'id' => 2155,
                    'name' => 'ISCO PERKASA ENGINEERING',
                    'nib' => null,
                    'npwp' => '32894990722000',
                    'address' => 'JL. CIPTOMANGUN KUSUMO',
                    'postal_code' => '75131',
                    'email' => null,
                ],
                [
                    'id' => 2156,
                    'name' => 'JIM',
                    'nib' => null,
                    'npwp' => '317566040721000',
                    'address' => 'KOMPLEK PELANGI RESIDENCE, SEPINGGA',
                    'postal_code' => '76115',
                    'email' => null,
                ],
                [
                    'id' => 2157,
                    'name' => 'KALIMANTAN INTI MAJU',
                    'nib' => null,
                    'npwp' => '662646801211000',
                    'address' => 'JL RIAU GG GELIGA 9E, PADANG TERUBU',
                    'postal_code' => '17828',
                    'email' => null,
                ],
                [
                    'id' => 2158,
                    'name' => 'KALTIM DIAMOND COAL',
                    'nib' => null,
                    'npwp' => '30340533722000',
                    'address' => 'PERUM. BUKIT MEDITERANIA',
                    'postal_code' => '75117',
                    'email' => null,
                ],
                [
                    'id' => 2159,
                    'name' => 'Karya Kubotindo Sejahtera',
                    'nib' => null,
                    'npwp' => '393054978427000',
                    'address' => 'Jl. Bulevar Hijau Blok H.2 No.8A',
                    'postal_code' => '17131',
                    'email' => null,
                ],
                [
                    'id' => 2160,
                    'name' => 'Karya Surya Lestari',
                    'nib' => null,
                    'npwp' => '911823474013000',
                    'address' => 'Jalan Teuku nyak Arif Ruko blok h',
                    'postal_code' => '1219',
                    'email' => null,
                ],
                [
                    'id' => 2150,
                    'name' => 'PT ETAM BERSAMA LESTARI',
                    'nib' => null,
                    'npwp' => '18335547725000',
                    'address' => 'Jl. Belatuk No. 6 RT 32, Termindung Permai',
                    'postal_code' => '75243',
                    'email' => null,
                ],
            ];

            $customers = collect($customers)->filter(function ($customer) use ($search) {
                if (empty($search)) {
                    return true; // Jika query kosong, tampilkan semua customer
                }
                return stripos($customer['name'], $search) !== false;
            })->values();

            return response()->json([
                "success" => true,
                "message" => "Customers retrieved successfully.",
                "data" => $customers
            ]);
        } catch (Exception $e) {
            return response()->json([
                "success"       => false,
                "error_message" => $e->getMessage(),
                "message"       => "An error has occurred!"
            ], 500);
        }
    }

    /**
     * Get customer by ID
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function getCustomerById($id)
    {
        try {
            // // Login TSP
            // $triatra_base_url = env('TRIATRA_BASE_URL_API');
            // $nrp = env('TRIATRA_LOGIN_NRP');
            // $source = env('TRIATRA_LOGIN_SOURCE');
            // $login = Http::post($triatra_base_url . '/api1/auth/ext-login', [
            //     'nrp' => $nrp,
            //     'source' => $source
            // ]);
            // $access_token = $login->json()['values']['accessToken'] ?? null;

            // // Get customer by ID
            // $getCustomer = Http::withHeaders([
            //     'Authorization' => 'Bearer ' . $access_token,
            //     'Site' => 'external'
            // ])->get($triatra_base_url . '/api2/tsp/customers/' . $id);
            // $customer = $getCustomer->json()['data'] ?? null;
            $customers = [
                [
                    'id' => 2125,
                    'name' => 'ACSET PONDASI INDONUSA',
                    'nib' => null,
                    'npwp' => '806713822028000',
                    'address' => 'ACSET Building, Jalan Majapahit No.26',
                    'postal_code' => null,
                    'email' => null,
                ],
                [
                    'id' => 2126,
                    'name' => 'ADARO WAMCO PRIMA',
                    'nib' => null,
                    'npwp' => '918362351735000',
                    'address' => 'JL HAULING PARINGIN KM 69 RISA',
                    'postal_code' => '71611',
                    'email' => null,
                ],
                [
                    'id' => 2127,
                    'name' => 'AGINCOURT RESOURCES',
                    'nib' => null,
                    'npwp' => '10720811091000',
                    'address' => 'Wisma Pondok Indah 2 Suite 1201',
                    'postal_code' => '1231',
                    'email' => null,
                ],
                [
                    'id' => 2128,
                    'name' => 'Anugerah Ramos Prima',
                    'nib' => null,
                    'npwp' => '851321927216000',
                    'address' => 'Komplek Beringin Surya Damai Blok X',
                    'postal_code' => null,
                    'email' => null,
                ],
                [
                    'id' => 2129,
                    'name' => 'ASTRA INTERNATIONAL TBK',
                    'nib' => null,
                    'npwp' => '13025846092000',
                    'address' => 'LT 58-63 GEDUNG MENARA ASTRA',
                    'postal_code' => '122',
                    'email' => null,
                ],
                [
                    'id' => 2130,
                    'name' => 'ASYATEK INDONESIA',
                    'nib' => null,
                    'npwp' => '29019247417000',
                    'address' => 'KOMP PCI BLOK D46 NO 23 RT004 RW004',
                    'postal_code' => '3166',
                    'email' => null,
                ],
                [
                    'id' => 2131,
                    'name' => 'ATHA MARTH NAHA KRAMO',
                    'nib' => null,
                    'npwp' => '28528537727000',
                    'address' => 'JL. IR. JUANDA RT 006',
                    'postal_code' => '77212',
                    'email' => null,
                ],
                [
                    'id' => 2132,
                    'name' => 'AZZKA JAYA MANDIRI',
                    'nib' => null,
                    'npwp' => '430556175407000',
                    'address' => 'AIR MANCUR II RT.001 RW.004',
                    'postal_code' => '17152',
                    'email' => null,
                ],
                [
                    'id' => 2133,
                    'name' => 'BERKAH PERMATA GEMILANG',
                    'nib' => null,
                    'npwp' => '826717308721000',
                    'address' => 'JL.RE Martadinata GG Hasanudin No 3',
                    'postal_code' => '75251',
                    'email' => null,
                ],
                [
                    'id' => 2134,
                    'name' => 'BINA BANGUN ESA',
                    'nib' => null,
                    'npwp' => '21592407432000',
                    'address' => 'Jalan Raya Narogong',
                    'postal_code' => '17131',
                    'email' => null,
                ],
                [
                    'id' => 2135,
                    'name' => 'BINA SARANA SUKSES.',
                    'nib' => null,
                    'npwp' => '24601528046000',
                    'address' => 'JALAN PLUIT SELATAN RAYA',
                    'postal_code' => '1234',
                    'email' => null,
                ],
                [
                    'id' => 2136,
                    'name' => 'BINTANG ARWANA',
                    'nib' => null,
                    'npwp' => '22293054701000',
                    'address' => 'JL.A.YANI KP.MEGAMALL BLOK E NO.3-4',
                    'postal_code' => '77554',
                    'email' => null,
                ],
                [
                    'id' => 2137,
                    'name' => 'BINUANG JAYA MULIA',
                    'nib' => null,
                    'npwp' => '18340752733000',
                    'address' => 'JL. A. YANI KM 6, KOMPLEK BUNYAMIN',
                    'postal_code' => '7117',
                    'email' => null,
                ],
                [
                    'id' => 2138,
                    'name' => 'BUMIPUTERA MAHA TERPERCAYA',
                    'nib' => null,
                    'npwp' => '844316331503000',
                    'address' => 'Jalan Raya Provinsi No. 02 RT. 002',
                    'postal_code' => '72211',
                    'email' => null,
                ],
                [
                    'id' => 2139,
                    'name' => 'CAHAYA MUGIA GEMILANG',
                    'nib' => null,
                    'npwp' => '628605909407000',
                    'address' => 'RUKO DGREEN SQUARE DUKUH ZAMRUD',
                    'postal_code' => '17151',
                    'email' => null,
                ],
                [
                    'id' => 2140,
                    'name' => 'CIPTA KRIDATAMA',
                    'nib' => null,
                    'npwp' => '17972670091000',
                    'address' => 'Gedung TMT 2,3rd floor suite 301',
                    'postal_code' => '1256',
                    'email' => null,
                ],
                [
                    'id' => 2141,
                    'name' => 'CV BERAU SANGGAM ABADI',
                    'nib' => null,
                    'npwp' => '933982639727000',
                    'address' => 'JL. DURIAN III',
                    'postal_code' => '77311',
                    'email' => null,
                ],
                [
                    'id' => 2142,
                    'name' => 'CV CITRA KARYA SANTOSA',
                    'nib' => null,
                    'npwp' => '26921940712000',
                    'address' => 'Jalan Kapten Mulyono Selatan No.88',
                    'postal_code' => '72271',
                    'email' => null,
                ],
                [
                    'id' => 2143,
                    'name' => 'CV KANA SURYA GEMILANG',
                    'nib' => null,
                    'npwp' => '19971431504000',
                    'address' => 'JL. MUARA MAS RAYA BLOK B NO.19',
                    'postal_code' => '3258',
                    'email' => null,
                ],
                [
                    'id' => 2144,
                    'name' => 'CV SUKSES SARANA SEJAHTERA',
                    'nib' => null,
                    'npwp' => '916655053732000',
                    'address' => 'JL A YANI KM 21 RT.004',
                    'postal_code' => '71571',
                    'email' => null,
                ],
                [
                    'id' => 2145,
                    'name' => 'CV. PUSPA JUITA',
                    'nib' => null,
                    'npwp' => '28428860725000',
                    'address' => 'JL. MAKASSAR RT.11',
                    'postal_code' => '75',
                    'email' => null,
                ],
                [
                    'id' => 2146,
                    'name' => 'CV.CATURPILAR BERSATU',
                    'nib' => null,
                    'npwp' => '808406268085000',
                    'address' => 'Rukan Citi Square Business Park, Jl Peta Selatan C9',
                    'postal_code' => '1153',
                    'email' => null,
                ],
                [
                    'id' => 2147,
                    'name' => 'DGAS ALAM SEMESTA',
                    'nib' => null,
                    'npwp' => '24147548056000',
                    'address' => 'GEDUNG CIBIS NINE LT.12',
                    'postal_code' => '1256',
                    'email' => null,
                ],
                [
                    'id' => 2148,
                    'name' => 'DUTA FLOW HIDROLIK',
                    'nib' => null,
                    'npwp' => '16803355039000',
                    'address' => 'Rukan Green Garden Blok Z2',
                    'postal_code' => '161',
                    'email' => null,
                ],
                [
                    'id' => 2149,
                    'name' => 'Dwiwira Lestari Jaya',
                    'nib' => null,
                    'npwp' => '16845927725000',
                    'address' => 'JL. Belatuk, 06, Temindung Permai',
                    'postal_code' => '75',
                    'email' => null,
                ],
                [
                    'id' => 2151,
                    'name' => 'GARUDA ASIA SERVICE',
                    'nib' => null,
                    'npwp' => '412718090741000',
                    'address' => 'JL. NIAGA 2 RT.002',
                    'postal_code' => '75131',
                    'email' => null,
                ],
                [
                    'id' => 2152,
                    'name' => 'Gebe Prima Mandiri',
                    'nib' => null,
                    'npwp' => '904234937805000',
                    'address' => 'JL PELITA RAYA A 32 NO.15 D RT. 004',
                    'postal_code' => '77554',
                    'email' => null,
                ],
                [
                    'id' => 2153,
                    'name' => 'HAMZAH BAJA INDONESIA',
                    'nib' => null,
                    'npwp' => '414820811436000',
                    'address' => 'JL. SABILLILAH RT.003 RW.002',
                    'postal_code' => '1551',
                    'email' => null,
                ],
                [
                    'id' => 2154,
                    'name' => 'HEXINDO ADIPERKASA Tbk',
                    'nib' => null,
                    'npwp' => '13859574091000',
                    'address' => 'Jl. Pulo Kambing II KAV I & II /33',
                    'postal_code' => '1392',
                    'email' => null,
                ],
                [
                    'id' => 2155,
                    'name' => 'ISCO PERKASA ENGINEERING',
                    'nib' => null,
                    'npwp' => '32894990722000',
                    'address' => 'JL. CIPTOMANGUN KUSUMO',
                    'postal_code' => '75131',
                    'email' => null,
                ],
                [
                    'id' => 2156,
                    'name' => 'JIM',
                    'nib' => null,
                    'npwp' => '317566040721000',
                    'address' => 'KOMPLEK PELANGI RESIDENCE, SEPINGGA',
                    'postal_code' => '76115',
                    'email' => null,
                ],
                [
                    'id' => 2157,
                    'name' => 'KALIMANTAN INTI MAJU',
                    'nib' => null,
                    'npwp' => '662646801211000',
                    'address' => 'JL RIAU GG GELIGA 9E, PADANG TERUBU',
                    'postal_code' => '17828',
                    'email' => null,
                ],
                [
                    'id' => 2158,
                    'name' => 'KALTIM DIAMOND COAL',
                    'nib' => null,
                    'npwp' => '30340533722000',
                    'address' => 'PERUM. BUKIT MEDITERANIA',
                    'postal_code' => '75117',
                    'email' => null,
                ],
                [
                    'id' => 2159,
                    'name' => 'Karya Kubotindo Sejahtera',
                    'nib' => null,
                    'npwp' => '393054978427000',
                    'address' => 'Jl. Bulevar Hijau Blok H.2 No.8A',
                    'postal_code' => '17131',
                    'email' => null,
                ],
                [
                    'id' => 2160,
                    'name' => 'Karya Surya Lestari',
                    'nib' => null,
                    'npwp' => '911823474013000',
                    'address' => 'Jalan Teuku nyak Arif Ruko blok h',
                    'postal_code' => '1219',
                    'email' => null,
                ],
                [
                    'id' => 2150,
                    'name' => 'PT ETAM BERSAMA LESTARI',
                    'nib' => null,
                    'npwp' => '18335547725000',
                    'address' => 'Jl. Belatuk No. 6 RT 32, Termindung Permai',
                    'postal_code' => '75243',
                    'email' => null,
                ],
            ];
            $customer = collect($customers)->firstWhere('id', $id);

            if ($customer) {
                return response()->json([
                    "success" => true,
                    "message" => "Customer retrieved successfully.",
                    "data" => $customer
                ]);
            } else {
                return response()->json([
                    "success" => false,
                    "message" => "Customer not found."
                ], 404);
            }
        } catch (Exception $e) {
            return response()->json([
                "success"       => false,
                "error_message" => $e->getMessage(),
                "message"       => "An error has occurred!"
            ], 500);
        }
    }

    /**
     * Get work locations based on search query.
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getWorkLocations(Request $request)
    {
        try {
            $search = $request->input('search', '');

            // // Base URL API Triatra
            // $triatra_base_url = env('TRIATRA_BASE_URL_API');

            // Get Work Location
            // $response = Http::get(
            //     $triatra_base_url . '/api2/hc/master-data/work-location/index'
            // );

            // $workLocations = $response->json()['values'] ?? [];
            $workLocations = [
                [
                    'id' => 25,
                    'name' => '1000 - HEAD OFFICE',
                ],
                [
                    'id' => 13,
                    'name' => '1001 - SITE OPERATION SANGATTA',
                ],
                [
                    'id' => 24,
                    'name' => '1002 - SITE REPRESENTATIVE TANJUNG REDEB',
                ],
                [
                    'id' => 22,
                    'name' => '1003 - SITE REPRESENTATIVE TABANG',
                ],
                [
                    'id' => 18,
                    'name' => '1004 - SITE REPRESENTATIVE MELAK',
                ],
                [
                    'id' => 26,
                    'name' => '1005 - SITE OPERATION BALIKPAPAN',
                ],
                [
                    'id' => 33,
                    'name' => '1006 - SITE REPRESENTATIVE KALIORANG',
                ],
                [
                    'id' => 28,
                    'name' => '1200 - DEPO WAREHOUSE BALIKPAPAN',
                ],
                [
                    'id' => 14,
                    'name' => '2001 - SITE OPERATION TANJUNG',
                ],
                [
                    'id' => 17,
                    'name' => '2002 - SITE REPRESENTATIVE BATU KAJANG',
                ],
                [
                    'id' => 16,
                    'name' => '2003 - SITE REPRESENTATIVE BANJARMASIN',
                ],
                [
                    'id' => 21,
                    'name' => '2004 - SITE REPRESENTATIVE SUNGAI DANAU',
                ],
                [
                    'id' => 19,
                    'name' => '2005 - SITE REPRESENTATIVE MUARA TEWEH',
                ],
                [
                    'id' => 27,
                    'name' => '9001 - SITE OPERATION JAKARTA',
                ],
                [
                    'id' => 15,
                    'name' => '9002 - SITE OPERATION TIMIKA',
                ],
                [
                    'id' => 23,
                    'name' => '9003 - SITE REPRESENTATIVE TANJUNG ENIM',
                ],
                [
                    'id' => 20,
                    'name' => '9004 - SITE REPRESENTATIVE PEKANBARU',
                ],
                [
                    'id' => 34,
                    'name' => '9005 - SITE REPRESENTATIVE SUMBAWA',
                ],
                [
                    'id' => 32,
                    'name' => '9009 - SITE OPERATION JAKARTA UNIT',
                ],
                [
                    'id' => 30,
                    'name' => '9100 - DEPO WAREHOUSE JAKARTA',
                ],
                [
                    'id' => 29,
                    'name' => 'OTHER',
                ],
            ];

            // Filter berdasarkan query
            $workLocations = collect($workLocations)
                ->filter(function ($workLocation) use ($search) {

                    if (empty($search)) {
                        return true;
                    }

                    return stripos(
                        $workLocation['name'] ?? '',
                        $search
                    ) !== false;
                })
                ->values();

            return response()->json([
                'success' => true,
                'message' => 'Work locations retrieved successfully.',
                'data' => $workLocations
            ]);
        } catch (Exception $e) {

            return response()->json([
                'success'       => false,
                'error_message' => $e->getMessage(),
                'message'       => 'An error has occurred!'
            ], 500);
        }
    }

    /**
     * Store a newly created request document in storage.
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        $db = DB::connection('legatra');
        $action = $request->input('action_type');
        $rules = [];

        /* VALIDASI DRAFT*/

        if ($action === 'draft') {

            $rules = [

                'title' => ['required', 'string', 'max:255'],
                // Optional fields
                'contract_type' => [
                    'nullable',
                    Rule::in([
                        'Part',
                        'Service',
                        'Reman',
                        'Unit'
                    ])
                ],

                'potential_amount' => ['nullable', 'numeric'],

                'sign_status' => [
                    'nullable',
                    Rule::in([
                        'Not Signed',
                        'Partial Signed',
                        'Fully Signed'
                    ])
                ],

                'is_project' => ['nullable', 'boolean'],

                'sow' => ['nullable', 'string'],
                'transaction_procedure' => ['nullable', 'string'],
                'kpi' => ['nullable', 'string'],
                'site' => ['nullable', 'string', 'max:255'],

                'pic_name' => ['nullable', 'string', 'max:255'],

                'pic_position' => ['nullable', 'string', 'max:255'],


                'pic_email' => ['nullable', 'email', 'max:255'],

                'pic_phone' => ['nullable', 'string', 'max:50'],
                'draft_contract' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],

                'quotation' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],

                'other' => ['nullable', 'array'],
                'other.*' => ['file', 'mimes:pdf', 'max:10240'],

                'customer_id' => ['nullable'],

                'customer_name' => ['nullable', 'string', 'max:255'],
                'customer_nib' => ['nullable', 'string', 'max:255'],
                'customer_npwp' => ['nullable', 'string', 'max:255'],
                'customer_address' => ['nullable', 'string', 'max:255'],
                'customer_postal_code' => ['nullable', 'string', 'max:10'],
                'customer_email' => ['nullable', 'email', 'max:255'],
                'customer_pic_name' => ['nullable', 'string', 'max:255'],
                'customer_pic_position' => ['nullable', 'string', 'max:255'],
                'customer_pic_email' => ['nullable', 'email', 'max:255'],
                'customer_pic_phone' => ['nullable', 'string', 'max:50'],
            ];
        }

        /* VALIDASI SUBMIT
        */

        if ($action === 'submit') {

            $rules = [

                'title' => ['required', 'string', 'max:255'],
                'contract_type' => ['required', Rule::in(['Part', 'Service', 'Reman', 'Unit'])],
                'potential_amount' => ['required', 'numeric', 'min:0'],
                'sign_status' => [
                    'required',
                    Rule::in([
                        'Not Signed',
                        'Partial Signed',
                        'Fully Signed'
                    ])
                ],

                'is_project' => ['required', 'boolean'],

                'sow' => ['required', 'string'],

                'transaction_procedure' => ['required', 'string'],

                'kpi' => ['required', 'string'],
                'site' => ['required', 'string', 'max:255'],

                'pic_name' => ['required', 'string', 'max:255'],


                'pic_position' => ['required', 'string', 'max:255'],

                'pic_email' => ['required', 'email', 'max:255'],


                'pic_phone' => ['required', 'string', 'max:50'],

                'draft_contract' => ['required', 'file', 'mimes:pdf', 'max:10240'],

                'quotation' => ['required', 'file', 'mimes:pdf', 'max:10240'],
                'other' => ['nullable', 'array'],
                'other.*' => ['file', 'mimes:pdf', 'max:10240'],

                'customer_id' => ['required'],
                'customer_name' => ['required', 'string', 'max:255'],
                'customer_nib' => ['required', 'string', 'max:255'],
                'customer_npwp' => ['required', 'string', 'max:255'],
                'customer_address' => ['required', 'string', 'max:255'],
                'customer_postal_code' => ['required', 'string', 'max:10'],

                'customer_email' => ['required', 'email', 'max:255'],
                'customer_pic_name' => ['required', 'string', 'max:255'],
                'customer_pic_position' => ['required', 'string', 'max:255'],

                'customer_pic_email' => ['required', 'email', 'max:255'],

                'customer_pic_phone' => ['required', 'string', 'max:50'],


            ];
        }


        $validated = $request->validate($rules);


        /* VALIDASI PREFIX FILE */

        // Draft Contract
        if ($request->hasFile('draft_contract')) {

            $draftFileName = $request->file('draft_contract')->getClientOriginalName();

            $draftPrefix = 'draft contract';

            if (!str_starts_with(
                strtolower(trim($draftFileName)),
                strtolower($draftPrefix)
            )) {
                return back()
                    ->withInput()
                    ->withErrors([
                        'draft_contract' =>
                        'Nama file Draft Contract harus diawali dengan prefix Draft Contract.'
                    ]);
            }
        }

        // Quotation
        if ($request->hasFile('quotation')) {

            $quotationFileName = $request->file('quotation')->getClientOriginalName();

            $quotationPrefix = 'quotation';

            if (!str_starts_with(
                strtolower(trim($quotationFileName)),
                strtolower($quotationPrefix)
            )) {
                return back()
                    ->withInput()
                    ->withErrors([
                        'quotation' =>
                        'Nama file Quotation harus diawali dengan prefix Quotation.'
                    ]);
            }
        }


        /*DATABASE TRANSACTION*/

        $db->beginTransaction();

        try {
            /* Generate Ticket Number */
            $year = date('Y');
            $last_request = TspRequestDocument::whereYear('created_at', $year)->orderByDesc("id")->first();
            $last_ticket_number =  $last_request ? substr($last_request->ticket_number, -5) : 0;
            $last_ticket_number = (int) $last_ticket_number;
            $ticket_number = $year . "-" . str_pad($last_ticket_number + 1, 5, "0", STR_PAD_LEFT);

            /* CREATE REQUEST DOCUMENT */

            $requestDocument = TspRequestDocument::create([
                'ticket_number' => $ticket_number,
                'stage_id' => $action === 'draft' ? 1 : 2,
                'status_id' => $action === 'draft' ? 1 : 2,
                'title' => $validated['title'],
                'contract_type' => $validated['contract_type'] ?? null,
                'requester_id' => Auth::id(),
                'potential_amount' => $validated['potential_amount'] ?? null,
                'sign_status' => $validated['sign_status'] ?? null,
                'is_project' =>  $validated['is_project'] ?? null,
                'sow' => $validated['sow'] ?? null,
                'transaction_procedure' => $validated['transaction_procedure'] ?? null,
                'kpi' => $validated['kpi'] ?? null,
                'site' => $validated['site'] ?? null,
            ]);

            // CREATE PIC
            if (
                !empty($validated['pic_name'])
            ) {
                $pic = TspRequestDocumentPic::create([

                    'request_document_id' => $requestDocument->id,

                    'name' => $validated['pic_name'] ?? null,

                    'position' => $validated['pic_position'] ?? null,

                    'email' => $validated['pic_email'] ?? null,

                    'phone' => $validated['pic_phone'] ?? null,
                ]);
            }

            /*  CREATE CUSTOMER */
            if (
                !empty($validated['customer_name'])
            ) {
                $requestDocumentCustomer = TspRequestDocumentCustomer::create([

                    'request_document_id' => $requestDocument->id,
                    'name' => $validated['customer_name'] ?? null,

                    'nib' => $validated['customer_nib'] ?? null,

                    'npwp' => $validated['customer_npwp'] ?? null,

                    'address' => $validated['customer_address'] ?? null,
                    'postal_code' => $validated['customer_postal_code'] ?? null,

                    'email' => $validated['customer_email'] ?? null,
                ]);
            }

            /*  CREATE CUSTOMER PIC */

            if (
                !empty($validated['customer_id']) ||
                !empty($validated['customer_pic_name'])
            ) {

                TspRequestDocumentCustomerPic::create([

                    'request_document_customer_id' => $requestDocumentCustomer->id,

                    'name' => $validated['customer_pic_name'] ?? null,

                    'position' => $validated['customer_pic_position'] ?? null,

                    'email' => $validated['customer_pic_email'] ?? null,
                    'phone' => $validated['customer_pic_phone'] ?? null,
                ]);
            }

            /* UPLOAD FILE */

            $draftContractPath = null;
            $quotationPath = null;

            if ($request->hasFile('draft_contract')) {

                $file = $request->file('draft_contract');

                // Ambil nama file tanpa extension
                $name = pathinfo(
                    $file->getClientOriginalName(),
                    PATHINFO_FILENAME
                );

                // Buat nama file baru
                $fileName = $name . '-' . time() . '.' . $file->getClientOriginalExtension();

                // Simpan langsung ke public/upload/request_document
                $file->move(public_path('upload/request_document'), $fileName);

                // Path yang disimpan ke database
                $draftContractPath = 'upload/request_document/' . $fileName;

                // Simpan record ke database
                TspRequestDocumentFile::create([
                    'request_document_id' => $requestDocument->id,
                    'name' => $fileName,
                    'document_type' => 'Draft Contract User',
                    'file_path' => $draftContractPath,
                    'created_by' => Auth::id(),
                ]);
            }

            if ($request->hasFile('quotation')) {

                $quotationPath = $request
                    ->file('quotation')
                    ->store(
                        'request-documents/quotation',
                        'public'
                    );
            }


            if ($request->hasFile('quotation')) {

                $file = $request->file('quotation');

                // Ambil nama file tanpa extension
                $name = pathinfo(
                    $file->getClientOriginalName(),
                    PATHINFO_FILENAME
                );

                // Buat nama file baru
                $fileName = $name . '-' . time() . '.' . $file->getClientOriginalExtension();

                // Simpan langsung ke public/upload/request_document
                $file->move(
                    public_path('upload/request_document'),
                    $fileName
                );

                // Path yang disimpan ke database
                $quotationPath =
                    'upload/request_document/' . $fileName;

                // Simpan record ke database
                TspRequestDocumentFile::create([
                    'request_document_id' => $requestDocument->id,
                    'name' => $fileName,
                    'document_type' => 'Quotation',
                    'file_path' => $quotationPath,
                    'created_by' => Auth::id(),
                ]);
            }

            if ($request->hasFile('other')) {
                foreach ($request->file('other') as $file) {
                    // Ambil nama file tanpa extension
                    $name = pathinfo(
                        $file->getClientOriginalName(),
                        PATHINFO_FILENAME
                    );

                    // Buat nama file baru
                    $fileName = $name . '-' . time() . '.' . $file->getClientOriginalExtension();

                    // Simpan langsung ke public/upload/request_document
                    $file->move(
                        public_path('upload/request_document'),
                        $fileName
                    );

                    // Path yang disimpan ke database
                    $otherPath =
                        'upload/request_document/' . $fileName;

                    // Simpan record ke database
                    TspRequestDocumentFile::create([
                        'request_document_id' => $requestDocument->id,
                        'name' => $fileName,
                        'document_type' => 'Other',
                        'file_path' => $otherPath,
                        'created_by' => Auth::id(),
                    ]);
                }
            }

            if ($action === 'draft') {
                TspRequestDocumentHistory::create([
                    'request_document_id' => $requestDocument->id,
                    'stage_id' => 1,
                    'status_id' => 1,
                    'action' => TspAction::CREATE_DRAFT,
                    'action_by' => Auth::id(),
                    'created_by' => Auth::id(),
                    'created_at' => now(),
                ]);
            } else if ($action === 'submit') {
                TspRequestDocumentHistory::create([
                    'request_document_id' => $requestDocument->id,
                    'stage_id' => 1,
                    'status_id' => 2,
                    'action' => TspAction::SUBMIT,
                    'action_by' => Auth::id(),
                    'assigned_to' => getAdminLegalTSP()->first()->id ?? null,
                    'created_by' => Auth::id(),
                    'created_at' => now(),
                ]);

                /* SEND EMAIL NOTIFICATION TO ADMIN */
                $detail_email = array(
                    'title' => $requestDocument->title,
                    'subject' => 'Request Document',
                    'message' => 'Email Pemberitahuan, ada request document baru yang perlu ditindaklanjuti.',

                );

                // Mail::to(getAdminLegalTSP()->first()->email_sf ?? null)->send(new \App\Mail\TSP\RequestDocumentNotification($detail_email));
                addNotification(getAdminLegalTSP()->first()->id ?? null, 'tsp.request-document.tracking', 'New Request Document', $requestDocument->id);
            }


            /* RESPONSE */
            Alert::success('Data Saved Successfully', 'Success Message');
            $db->commit();
            return redirect()
                ->route('tsp.request-document')
                ->with('success', $action === 'draft' ? 'Request document berhasil disimpan sebagai draft.' : 'Request document berhasil disubmit.');
        } catch (\Throwable $e) {
            $db->rollBack();

            report($e);

            return back()->withInput()->with('error', 'Terjadi kesalahan saat menyimpan request document.');
        }
    }

    /** Show the form for editing the specified request document.
     * @param int $id
     * @return \Illuminate\View\View
     */
    public function showEdit($id)
    {
        try {

            $requestDocument = TspRequestDocument::with([
                'customer',
                'files',
            ])->findOrFail($id);

            $draftContract = $requestDocument->files
                ->where('document_type', 'Draft Contract User')
                ->first();

            $quotation = $requestDocument->files
                ->where('document_type', 'Quotation')
                ->first();

            $other = $requestDocument->files
                ->where('document_type', 'Other')
                ->all();

            return view(
                'tsp.request-document.edit',
                compact(
                    'requestDocument',
                    'draftContract',
                    'quotation',
                    'other'
                )
            );
        } catch (\Throwable $e) {
            return redirect()->route('tsp.request-document')
                ->with('error', 'Data Request Document tidak ditemukan.');
        }
    }


    /** Edit the specified request document.
     * @param \Illuminate\Http\Request $request
     * @param int $id
     * @return \Illuminate\Http\RedirectResponse
     */
    public function edit(Request $request, $id)
    {
        // dd($request->all());
        $action = $request->input('action_type');
        $requestDocument = TspRequestDocument::findOrFail($id);
        $previousStatusId = $requestDocument->status_id;
        $draftContract = TspRequestDocumentFile::where('request_document_id', $requestDocument->id)
            ->where(
                'document_type',
                'Draft Contract User'
            )
            ->first();
        $quotation = TspRequestDocumentFile::where('request_document_id', $requestDocument->id)
            ->where(
                'document_type',
                'Quotation'
            )
            ->first();

        /* Jika status bukan draft (status_id = 1), maka tidak bisa di edit */
        if ($requestDocument->status_id != 1) {
            return redirect()
                ->route('tsp.request-document')
                ->with('error', 'Request document tidak bisa di edit karena sudah di submit.');
        }

        /*VALIDATION */

        if ($action === 'draft') {

            $rules = [

                'title' => ['required', 'string', 'max:255'],
                // Optional fields
                'contract_type' => [
                    'nullable',
                    Rule::in([
                        'Part',
                        'Service',
                        'Reman',
                        'Unit'
                    ])
                ],

                'potential_amount' => ['nullable', 'numeric'],

                'sign_status' => [
                    'nullable',
                    Rule::in([
                        'Not Signed',
                        'Partial Signed',
                        'Fully Signed'
                    ])
                ],

                'is_project' => ['nullable', 'boolean'],

                'sow' => ['nullable', 'string'],
                'transaction_procedure' => ['nullable', 'string'],
                'kpi' => ['nullable', 'string'],
                'site' => ['nullable', 'string', 'max:255'],

                'pic_name' => ['nullable', 'string', 'max:255'],

                'pic_position' => ['nullable', 'string', 'max:255'],


                'pic_email' => ['nullable', 'email', 'max:255'],

                'pic_phone' => ['nullable', 'string', 'max:50'],
                'draft_contract' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],

                'quotation' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],

                'other' => ['nullable', 'array'],
                'other.*' => ['file', 'mimes:pdf', 'max:10240'],

                'customer_id' => ['nullable'],

                'customer_name' => ['nullable', 'string', 'max:255'],
                'customer_nib' => ['nullable', 'string', 'max:255'],
                'customer_npwp' => ['nullable', 'string', 'max:255'],
                'customer_address' => ['nullable', 'string', 'max:255'],
                'customer_postal_code' => ['nullable', 'string', 'max:10'],
                'customer_email' => ['nullable', 'email', 'max:255'],
                'customer_pic_name' => ['nullable', 'string', 'max:255'],
                'customer_pic_position' => ['nullable', 'string', 'max:255'],
                'customer_pic_email' => ['nullable', 'email', 'max:255'],
                'customer_pic_phone' => ['nullable', 'string', 'max:50'],
            ];
        } else {

            $rules = [

                'title' => ['required', 'string', 'max:255'],
                'contract_type' => ['required', Rule::in(['Part', 'Service', 'Reman', 'Unit'])],
                'potential_amount' => ['required', 'numeric', 'min:0'],
                'sign_status' => [
                    'required',
                    Rule::in([
                        'Not Signed',
                        'Partial Signed',
                        'Fully Signed'
                    ])
                ],

                'is_project' => ['required', 'boolean'],

                'sow' => ['required', 'string'],

                'transaction_procedure' => ['required', 'string'],

                'kpi' => ['required', 'string'],
                'site' => ['required', 'string', 'max:255'],

                'pic_name' => ['required', 'string', 'max:255'],


                'pic_position' => ['required', 'string', 'max:255'],

                'pic_email' => ['required', 'email', 'max:255'],


                'pic_phone' => ['required', 'string', 'max:50'],

                'draft_contract' => [($requestDocument->status_id == 1 && !$draftContract) ? 'required' : 'nullable', 'file', 'mimes:pdf', 'max:10240'],

                'quotation' => [($requestDocument->status_id == 1 && !$quotation) ? 'required' : 'nullable', 'file', 'mimes:pdf', 'max:10240'],

                'other' => ['nullable', 'array'],
                'other.*' => ['file', 'mimes:pdf', 'max:10240'],

                'customer_id' => ['required'],
                'customer_name' => ['required', 'string', 'max:255'],
                'customer_nib' => ['required', 'string', 'max:255'],
                'customer_npwp' => ['required', 'string', 'max:255'],
                'customer_address' => ['required', 'string', 'max:255'],
                'customer_postal_code' => ['required', 'string', 'max:10'],

                'customer_email' => ['required', 'email', 'max:255'],
                'customer_pic_name' => ['required', 'string', 'max:255'],
                'customer_pic_position' => ['required', 'string', 'max:255'],

                'customer_pic_email' => ['required', 'email', 'max:255'],

                'customer_pic_phone' => ['required', 'string', 'max:50'],


            ];
        }

        $validated = $request->validate($rules);


        /*VALIDASI PREFIX FILE*/

        // Draft Contract
        if ($request->hasFile('draft_contract')) {

            $draftFileName = $request->file('draft_contract')->getClientOriginalName();

            $draftPrefix = 'draft contract';

            if (!str_starts_with(
                strtolower(trim($draftFileName)),
                strtolower($draftPrefix)
            )) {
                return back()
                    ->withInput()
                    ->withErrors([
                        'draft_contract' =>
                        'Nama file Draft Contract harus diawali dengan prefix Draft Contract.'
                    ]);
            }
        }

        // Quotation
        if ($request->hasFile('quotation')) {

            $quotationFileName = $request->file('quotation')->getClientOriginalName();

            $quotationPrefix = 'quotation';

            if (!str_starts_with(
                strtolower(trim($quotationFileName)),
                strtolower($quotationPrefix)
            )) {
                return back()
                    ->withInput()
                    ->withErrors([
                        'quotation' =>
                        'Nama file Quotation harus diawali dengan prefix Quotation.'
                    ]);
            }
        }


        /*UPDATE*/

        $db = DB::connection('legatra');

        $db->beginTransaction();
        try {

            $requestDocument = TspRequestDocument::findOrFail($id);

            /* UPDATE REQUEST DOCUMENT */

            $requestDocument->update([
                'stage_id' => $action === 'draft' ? 1 : 2,
                'status_id' => $action === 'draft' ? 1 : 2,

                'title' => $validated['title'],

                'contract_type' => $validated['contract_type']
                    ?? $requestDocument->contract_type,

                'potential_amount' => $validated['potential_amount']
                    ?? $requestDocument->potential_amount,

                'sign_status' => $validated['sign_status']
                    ?? $requestDocument->sign_status,

                'is_project' => $validated['is_project']
                    ?? $requestDocument->is_project,

                'sow' => $validated['sow']
                    ?? $requestDocument->sow,

                'transaction_procedure' =>
                $validated['transaction_procedure']
                    ?? $requestDocument->transaction_procedure,

                'kpi' => $validated['kpi']
                    ?? $requestDocument->kpi,

                'site' => $validated['site']
                    ?? $requestDocument->site,


            ]);


            // UPDATE PIC
            if (
                !empty($validated['pic_name'])
            ) {
                $pic = TspRequestDocumentPic::updateOrCreate(
                    [
                        'request_document_id' => $requestDocument->id,
                    ],
                    [
                        'name' => $validated['pic_name'] ?? null,

                        'position' => $validated['pic_position'] ?? null,

                        'email' => $validated['pic_email'] ?? null,

                        'phone' => $validated['pic_phone'] ?? null,
                    ]
                );
            }



            /*  UPDATE CUSTOMER */
            if (
                !empty($validated['customer_name'])
            ) {
                $customer = TspRequestDocumentCustomer::updateOrCreate(
                    [
                        'request_document_id' => $requestDocument->id,
                    ],
                    [
                        'name' => $validated['customer_name'] ?? null,

                        'nib' => $validated['customer_nib'] ?? null,

                        'npwp' => $validated['customer_npwp'] ?? null,

                        'address' => $validated['customer_address'] ?? null,
                        'postal_code' => $validated['customer_postal_code'] ?? null,

                        'email' => $validated['customer_email'] ?? null,
                    ]
                );
            }


            /*  UPDATE CUSTOMER PIC */
            if (
                !empty($validated['customer_id']) ||
                !empty($validated['customer_pic_name'])
            ) {
                TspRequestDocumentCustomerPic::updateOrCreate(
                    [
                        'request_document_customer_id' => $customer->id,
                    ],
                    [
                        'name' => $validated['customer_pic_name'] ?? null,

                        'position' => $validated['customer_pic_position'] ?? null,

                        'email' => $validated['customer_pic_email'] ?? null,
                        'phone' => $validated['customer_pic_phone'] ?? null,
                    ]
                );
            }



            /*UPDATE DRAFT CONTRACT*/

            if ($request->hasFile('draft_contract')) {

                $file = $validated['draft_contract'];

                $name = pathinfo(
                    $file->getClientOriginalName(),
                    PATHINFO_FILENAME
                );

                $fileName = $name
                    . '-'
                    . time()
                    . '.'
                    . $file->getClientOriginalExtension();

                $file->move(
                    public_path('upload/request_document'),
                    $fileName
                );

                $filePath =
                    'upload/request_document/' . $fileName;


                $existingFile = TspRequestDocumentFile::where(
                    'request_document_id',
                    $requestDocument->id
                )
                    ->where(
                        'document_type',
                        'Draft Contract User'
                    )
                    ->first();


                if ($existingFile) {

                    /*
                    | Hapus file lama jika ada
                    */

                    if (
                        $existingFile->file_path &&
                        file_exists(
                            public_path($existingFile->file_path)
                        )
                    ) {
                        unlink(
                            public_path(
                                $existingFile->file_path
                            )
                        );
                    }


                    $existingFile->update([
                        'name' => $fileName,

                        'file_path' =>
                        $filePath,
                    ]);
                } else {

                    TspRequestDocumentFile::create([
                        'request_document_id' =>
                        $requestDocument->id,

                        'name' => $fileName,

                        'document_type' =>
                        'Draft Contract User',

                        'file_path' =>
                        $filePath,
                        'created_by' => Auth::id(),
                    ]);
                }
            }


            /*UPDATE QUOTATION*/

            if ($request->hasFile('quotation')) {

                $file = $validated['quotation'];

                $name = pathinfo(
                    $file->getClientOriginalName(),
                    PATHINFO_FILENAME
                );

                $fileName = $name
                    . '-'
                    . time()
                    . '.'
                    . $file->getClientOriginalExtension();

                $file->move(
                    public_path('upload/request_document'),
                    $fileName
                );

                $filePath =
                    'upload/request_document/' . $fileName;


                $existingFile = TspRequestDocumentFile::where(
                    'request_document_id',
                    $requestDocument->id
                )
                    ->where(
                        'document_type',
                        'Quotation'
                    )
                    ->first();


                if ($existingFile) {

                    if (
                        $existingFile->file_path &&
                        file_exists(
                            public_path($existingFile->file_path)
                        )
                    ) {
                        unlink(
                            public_path(
                                $existingFile->file_path
                            )
                        );
                    }


                    $existingFile->update([
                        'name' => $fileName,

                        'file_path' =>
                        $filePath,
                    ]);
                } else {

                    TspRequestDocumentFile::create([
                        'request_document_id' =>
                        $requestDocument->id,

                        'name' => $fileName,

                        'document_type' =>
                        'Quotation',

                        'file_path' =>
                        $filePath,
                        'created_by' => Auth::id(),
                    ]);
                }
            }

            /* ADD OTHER FILES */
            if ($request->hasFile('other')) {
                foreach ($request->file('other') as $file) {
                    $name = pathinfo(
                        $file->getClientOriginalName(),
                        PATHINFO_FILENAME
                    );

                    $fileName = $name
                        . '-'
                        . time()
                        . '.'
                        . $file->getClientOriginalExtension();

                    $file->move(
                        public_path('upload/request_document'),
                        $fileName
                    );

                    $filePath =
                        'upload/request_document/' . $fileName;

                    TspRequestDocumentFile::create([
                        'request_document_id' =>
                        $requestDocument->id,

                        'name' => $fileName,

                        'document_type' =>
                        'Other',

                        'file_path' =>
                        $filePath,
                        'created_by' => Auth::id(),
                    ]);
                }
            }


            /*UPDATE HISTORY*/

            if ($action === 'draft') {

                TspRequestDocumentHistory::create([
                    'request_document_id' =>
                    $requestDocument->id,

                    'stage_id' => 1,
                    'substage_id' => null,
                    'status_id' => 1,
                    'action' => TspAction::UPDATE_DRAFT,
                    'action_by' => Auth::id(),
                    'created_by' => Auth::id(),
                    'created_at' => now(),
                ]);
            } elseif ($action === 'submit') {

                TspRequestDocumentHistory::create([
                    'request_document_id' =>
                    $requestDocument->id,

                    'stage_id' => 1,
                    'substage_id' => null,
                    'status_id' => 2,
                    'action' => TspAction::SUBMIT,
                    'action_by' => Auth::id(),
                    'assigned_to' => getAdminLegalTSP()->first()->id ?? null,
                    'created_by' => Auth::id(),
                    'created_at' => now(),
                ]);

                /* SEND EMAIL NOTIFICATION TO ADMIN */
                $detail_email = array(
                    'title' => $requestDocument->title,
                    'subject' => 'Request Document',
                    'message' => 'Email Pemberitahuan, ada request document baru yang perlu ditindaklanjuti.',

                );

                // jika status request document sebelum di update adalah draft maka baru kirim email,tapi jika sudah submit maka tidak  kirim email lagi ketika submit di edit
                if ($previousStatusId == 1) {
                    // Mail::to(getAdminLegalTSP()->first()->email_sf ?? null)->send(new \App\Mail\TSP\RequestDocumentNotification($detail_email));
                    addNotification(getAdminLegalTSP()->first()->id ?? null, 'tsp.request-document.tracking', 'New Request Document', $requestDocument->id);
                }
            }


            Alert::success('Data Saved Successfully', 'Success Message');
            $db->commit();
            return redirect()
                ->route('tsp.request-document')
                ->with(
                    'success',
                    $action === 'draft'
                        ? 'Draft berhasil diperbarui.'
                        : 'Request Document berhasil diperbarui dan disubmit.'
                );
        } catch (\Throwable $e) {
            $db->rollBack();

            return back()
                ->withInput()
                ->with(
                    'error',
                    'Terjadi kesalahan saat memperbarui data.'
                );
        }
    }

    /**
     * Delete a file associated with a request document.
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function deleteFile($id)
    {
        try {
            $file = TspRequestDocumentFile::findOrFail($id);

            // Hapus file dari storage
            if ($file->file_path && file_exists(public_path($file->file_path))) {
                unlink(public_path($file->file_path));
            }

            // Hapus record dari database
            $file->delete();

            return response()->json([
                'success' => true,
                'message' => 'File berhasil dihapus.',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus file.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /** Display the specified request document.
     * @param int $id
     * @return \Illuminate\View\View
     */
    public function showDetail($id)
    {
        $requestDocument = TspRequestDocument::leftJoin('satria_legatra.tsp_request_stages', 'satria_legatra.tsp_request_documents.stage_id', '=', 'satria_legatra.tsp_request_stages.id')
            ->leftJoin('satria_legatra.tsp_request_status', 'satria_legatra.tsp_request_documents.status_id', '=', 'satria_legatra.tsp_request_status.id')
            ->leftJoin('satria_legatra.tsp_request_substages', 'satria_legatra.tsp_request_documents.substage_id', '=', 'satria_legatra.tsp_request_substages.id')
            ->select(
                'satria_legatra.tsp_request_documents.*',
                'satria_legatra.tsp_request_stages.stage as stage_name',
                'satria_legatra.tsp_request_status.status as status_name',
                'satria_legatra.tsp_request_substages.substage as substage_name'
            )
            ->findOrFail($id);
        return view('tsp.request-document.detail', compact('requestDocument'));
    }

    /** Get the specified request document detail as JSON.
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function getDetail($id)
    {
        try {

            $requestDocument = TspRequestDocument::leftJoin('satria.users', 'satria_legatra.tsp_request_documents.requester_id', '=', 'satria.users.id')
                ->select('satria_legatra.tsp_request_documents.*', 'satria.users.name as requester')
                ->with([
                    'customer',
                    'customer.customerPics',
                    'files',
                    'pics',
                ])->findOrFail($id);

            $feedbacks = TspRequestDocumentFeedback::where('satria_legatra.tsp_request_document_feedbacks.request_document_id', $id)
                ->leftJoin('satria_legatra.tsp_request_document_feedback_files', 'satria_legatra.tsp_request_document_feedbacks.id', '=', 'satria_legatra.tsp_request_document_feedback_files.request_document_feedback_id')
                ->leftJoin('satria_legatra.tsp_request_document_histories', 'satria_legatra.tsp_request_document_feedbacks.history_id', '=', 'satria_legatra.tsp_request_document_histories.id')
                ->leftJoin('satria.users', 'satria_legatra.tsp_request_document_histories.action_by', '=', 'satria.users.id')
                ->select(
                    'satria_legatra.tsp_request_document_feedbacks.*',
                    'satria.users.name as action_by_name',
                    'satria_legatra.tsp_request_document_histories.action as history_action',
                    'satria_legatra.tsp_request_document_histories.created_at as created_at',
                    'satria_legatra.tsp_request_document_feedback_files.id as file_id',
                    'satria_legatra.tsp_request_document_feedback_files.name as file_name',
                    'satria_legatra.tsp_request_document_feedback_files.file_path as file_path'
                )
                ->get();

            $committees = TspRequestDocumentCommittees::leftJoin(
                'satria.users as user',
                'tsp_request_document_committees.committee_id',
                '=',
                'user.id'
            )
                ->leftJoin('satria.ms_emp_list as emp', 'user.personal_number', '=', 'emp.personal_number')
                ->select(
                    'tsp_request_document_committees.id',
                    'tsp_request_document_committees.committee_id',
                    'tsp_request_document_committees.sequence',
                    'user.name as committee_name',
                )
                ->where(
                    'tsp_request_document_committees.request_document_id',
                    $id
                )
                ->whereNull(
                    'tsp_request_document_committees.deleted_at'
                )
                ->orderBy(
                    'tsp_request_document_committees.sequence'
                )
                ->get();

            return response()->json([
                'success' => true,
                'message' => 'Data retrieved successfully',
                'data' => $requestDocument,
                'feedbacks' => $feedbacks,
                'committees' => $committees,
            ]);
        } catch (\Throwable $e) {

            return redirect()->route('tsp.request-document')
                ->with('error', 'Data Request Document tidak ditemukan.');
        }
    }

    /** Show the cancel confirmation modal for the specified request document.
     * @param int $id
     * @return \Illuminate\View\View
     */
    public function cancelConfirmation($id)
    {
        $requestDocument = TspRequestDocument::findOrFail($id);

        return view(
            'tsp.request-document.modal.cancel-confirmation',
            compact('requestDocument')
        );
    }

    /** Cancel Request Document
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function cancel($id)
    {
        $db = DB::connection('legatra');
        try {

            $db->beginTransaction();

            $requestDocument =
                TspRequestDocument::findOrFail($id);

            /*UPDATE REQUEST DOCUMENT*/

            $requestDocument->update([

                'status_id' => 3,

                'stage_id' => 1,

                'substage_id' => null,

                'updated_by' => Auth::id(),

            ]);


            /*INSERT HISTORY*/

            TspRequestDocumentHistory::create([

                'request_document_id' => $requestDocument->id,
                'stage_id' => 1,
                'substage_id' => null,
                'status_id' => 3,
                'action' => TspAction::CANCEL,
                'action_by' => Auth::id(),
                'created_by' => Auth::id(),
                'created_at' => now(),
            ]);

            $db->commit();

            return response()->json([

                'success' => true,
                'message' =>
                'Request Document berhasil dibatalkan.',

            ]);
        } catch (\Throwable $e) {
            $db->rollBack();

            return response()->json([

                'success' => false,
                'message' =>
                'Gagal membatalkan Request Document.',

                'error' =>
                $e->getMessage(),

            ], 500);
        }
    }

    /** Show the history modal for the specified request document.
     * @param int $id
     * @return \Illuminate\View\View
     */
    public function showHistory($id)
    {
        $requestDocument = TspRequestDocument::findOrFail($id);
        return view('tsp.request-document.modal.history', compact('requestDocument'));
    }

    /** Get the history of the specified request document as JSON.
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */

    public function history(Request $request, $id)
    {
        try {

            $start = $request->input('start', 0);
            $draw = $request->input('draw', 1);
            $length = $request->input('length', 10);
            $searchValue = $request->input('search.value');

            /* ORDERING */

            $order = $request->input('order.0');

            $columnIndex = $order['column'] ?? 1;

            $columnName = $request->input(
                "columns.{$columnIndex}.name"
            ) ?? 'satria_legatra.tsp_request_document_histories.created_at';

            $dir = ($order['dir'] ?? 'desc') === 'asc'
                ? 'asc'
                : 'desc';


            /* BASE QUERY */

            $query = TspRequestDocumentHistory::leftJoin(
                'satria.users',
                'satria_legatra.tsp_request_document_histories.action_by',
                '=',
                'satria.users.id'
            )
                ->leftJoin(
                    'satria_legatra.tsp_request_stages',
                    'satria_legatra.tsp_request_document_histories.stage_id',
                    '=',
                    'satria_legatra.tsp_request_stages.id'
                )
                ->leftJoin(
                    'satria_legatra.tsp_request_substages',
                    'satria_legatra.tsp_request_document_histories.substage_id',
                    '=',
                    'satria_legatra.tsp_request_substages.id'
                )
                ->select(
                    'satria_legatra.tsp_request_document_histories.id',
                    'satria_legatra.tsp_request_document_histories.created_at as date',
                    'satria_legatra.tsp_request_stages.sla_hours as std_sla_stage',
                    'satria_legatra.tsp_request_substages.sla_hours as std_sla_substage',
                    'satria_legatra.tsp_request_document_histories.action',
                    'satria.users.name as action_by'
                )

                // Ambil created_at histori sebelumnya

                ->selectSub(function ($sub) {

                    $sub->from('satria_legatra.tsp_request_document_histories as previous')
                        ->select('previous.created_at')

                        ->whereColumn(
                            'previous.request_document_id',
                            'satria_legatra.tsp_request_document_histories.request_document_id'
                        )

                        // History harus lebih dahulu berdasarkan created_at dan ID
                        ->where(function ($q) {

                            $q->whereColumn(
                                'previous.created_at',
                                '<',
                                'satria_legatra.tsp_request_document_histories.created_at'
                            )
                                ->orWhere(function ($q) {

                                    $q->whereColumn(
                                        'previous.created_at',
                                        '=',
                                        'satria_legatra.tsp_request_document_histories.created_at'
                                    )
                                        ->whereColumn(
                                            'previous.id',
                                            '<',
                                            'satria_legatra.tsp_request_document_histories.id'
                                        );
                                });
                        })

                        // Khusus Committee Review:
                        // previous.assigned_to harus sama dengan current.action_by
                        ->whereRaw("
                            (
                                NOT (
                                    (
                                        satria_legatra.tsp_request_document_histories.stage_id = 3
                                        AND satria_legatra.tsp_request_document_histories.substage_id = 2
                                    )
                                    OR
                                    (
                                        satria_legatra.tsp_request_document_histories.stage_id = 6
                                        AND satria_legatra.tsp_request_document_histories.substage_id = 5
                                    )
                                )
                                OR previous.assigned_to =
                                    satria_legatra.tsp_request_document_histories.action_by
                            )
                        ")

                        ->orderByDesc('previous.created_at')
                        ->orderByDesc('previous.id')
                        ->limit(1);
                }, 'previous_created_at')


                ->where(
                    'satria_legatra.tsp_request_document_histories.request_document_id',
                    $id
                );



            /* TOTAL DATA */

            $recordsTotal = TspRequestDocumentHistory::where(
                'request_document_id',
                $id
            )->count();


            /* SEARCH */

            if (!empty($searchValue)) {

                $query->where(function ($q) use ($searchValue) {

                    $q->where(
                        'satria_legatra.tsp_request_document_histories.action',
                        'like',
                        '%' . $searchValue . '%'
                    )

                        ->orWhere(
                            'satria.users.name',
                            'like',
                            '%' . $searchValue . '%'
                        );
                });
            }


            /* FILTERED TOTAL */

            $recordsFiltered = $query->count();


            /* PAGINATION */

            $data = $query
                ->orderBy($columnName, $dir)
                ->skip($start)
                ->take($length)
                ->get();


            /* CALCULATE ACTUAL SLA */

            $data->transform(function ($history) {

                $history->actual_sla = $history->previous_created_at
                    ? round(
                        \Carbon\Carbon::parse($history->previous_created_at)
                            ->diffInSeconds(
                                \Carbon\Carbon::parse($history->date)
                            ) / 3600,
                        2
                    )
                    : null;

                return $history;
            });


            /* RESPONSE */

            return response()->json([

                'draw' => (int) $draw,

                'recordsTotal' => $recordsTotal,

                'recordsFiltered' => $recordsFiltered,

                'data' => $data

            ]);
        } catch (\Throwable $e) {

            return response()->json([

                'success' => false,

                'message' => 'Gagal mengambil data history.',

                'error' => $e->getMessage()

            ], 500);
        }
    }


    /** Show the decline confirmation modal for the specified request document.
     * @param int $id
     *  @return \Illuminate\View\View
     */
    public function declineConfirmation($id)
    {
        $requestDocument = TspRequestDocument::findOrFail($id);

        return view(
            'tsp.request-document.modal.form-decline',
            compact('requestDocument')
        );
    }

    /** Decline Request Document
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function decline(Request $request, $id)
    {
        $db = DB::connection('legatra');
        try {
            $validated = $request->validate([
                'remark' => ['required', 'string'],
            ]);


            $db->beginTransaction();

            $requestDocument =
                TspRequestDocument::findOrFail($id);

            /*UPDATE REQUEST DOCUMENT*/

            $requestDocument->update([

                'status_id' => 4,

            ]);

            /*INSERT HISTORY*/

            $history = TspRequestDocumentHistory::create([

                'request_document_id' => $requestDocument->id,
                'stage_id' => $requestDocument->stage_id,
                'substage_id' => $requestDocument->substage_id ?? null,
                'status_id' => 4,
                'action' => TspAction::DECLINE,
                'action_by' => Auth::id(),
                'assigned_to' => $requestDocument->requester_id,
                'created_by' => Auth::id(),
                'created_at' => now(),

            ]);

            /*INSERT REMARKS DECLINE*/
            TspRequestDocumentFeedback::create([

                'request_document_id' => $requestDocument->id,

                'history_id' => $history->id,

                'stage_id' => $requestDocument->stage_id,

                'substage_id' => $requestDocument->substage_id ?? null,

                'remark' => $validated['remark'],

            ]);

            /* SEND EMAIL NOTIFICATION TO PIC */
            $detail_email = array(
                'title' => $requestDocument->title,
                'remark' => $validated['remark'],
                'subject' => 'Request Document Declined',
                'message' => 'Email Pemberitahuan, request document anda telah ditolak',
            );

            $user = User::find($requestDocument->requester_id);

            // Mail::to($user->email_sf)->send(new \App\Mail\TSP\RequestDocumentNotification($detail_email));
            addNotification($user->id, 'tsp.request-document.tracking', 'Request Document Declined', $requestDocument->id);

            $db->commit();

            return response()->json([

                'success' => true,

                'message' =>
                'Request Document berhasil dibatalkan.',

            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            $db->rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Gagal menolak Request Document.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /** Show the detail view for the specified request document.
     * @param int $id
     * @return \Illuminate\View\View
     */
    public function showTracking($id)
    {
        $decodedId = Hashids::decode($id);
        $id = !empty($decodedId) ? $decodedId[0] : $id;

        $requestDocument = TspRequestDocument::leftJoin('satria_legatra.tsp_request_stages', 'satria_legatra.tsp_request_documents.stage_id', '=', 'satria_legatra.tsp_request_stages.id')
            ->leftJoin('satria_legatra.tsp_request_status', 'satria_legatra.tsp_request_documents.status_id', '=', 'satria_legatra.tsp_request_status.id')
            ->leftJoin('satria_legatra.tsp_request_substages', 'satria_legatra.tsp_request_documents.substage_id', '=', 'satria_legatra.tsp_request_substages.id')
            ->select(
                'satria_legatra.tsp_request_documents.*',
                'satria_legatra.tsp_request_stages.stage as stage_name',
                'satria_legatra.tsp_request_status.status as status_name',
                'satria_legatra.tsp_request_substages.substage as substage_name'
            )
            ->findOrFail($id);

        clickedNotification(Auth::user()->id, $id, 'New Request Document');
        clickedNotification(Auth::user()->id, $id, 'Request Document Declined');
        clickedNotification(Auth::user()->id, $id, 'Legal Drafting Completed');
        clickedNotification(Auth::user()->id, $id, 'Request to Revision Legal Drafting');
        clickedNotification(Auth::user()->id, $id, 'Revision Legal Drafting Completed');
        clickedNotification(Auth::user()->id, $id, 'Request Document Verified by User');
        clickedNotification(Auth::user()->id, $id, 'Request to Revision Legal Drafting by Committee');
        clickedNotification(Auth::user()->id, $id, 'Request to Revision Legal Drafting After Committee Review');
        clickedNotification(Auth::user()->id, $id, 'Request Document Waiting for Verification');
        clickedNotification(Auth::user()->id, $id, 'Request Document Verified by Committee');
        clickedNotification(Auth::user()->id, $id, 'Final Document Uploaded');
        clickedNotification(Auth::user()->id, $id, 'Form Legal Review Created');
        clickedNotification(Auth::user()->id, $id, 'Form Legal Review Need Revision');
        clickedNotification(Auth::user()->id, $id, 'Form Legal Review Revised');
        clickedNotification(Auth::user()->id, $id, 'Form Legal Review Waiting for Verification');
        clickedNotification(Auth::user()->id, $id, 'Form Legal Review Need Revision');
        clickedNotification(Auth::user()->id, $id, 'Form Legal Review Verified by Committee');
        clickedNotification(Auth::user()->id, $id, 'Signed BOD Document Uploaded');
        clickedNotification(Auth::user()->id, $id, 'Request Document Confirmed for Filing');

        return view('tsp.request-document.tracking', compact('requestDocument'));
    }

    /** Show the legal drafting view for the specified request document.
     * @param int $id
     * @return \Illuminate\View\View
     */
    public function showLegalDrafting($id)
    {
        $db = DB::connection('legatra');
        try {

            $db->beginTransaction();

            $requestDocument = TspRequestDocument::findOrFail($id);

            $deptHead = Department::query()
                ->where('company_id', 16731)
                ->select(
                    'depthead_name as name',
                    'depthead_nrp as nrp'

                )
                ->get();
            $divHead = Division::query()
                ->where('company_id', 16731)
                ->select(
                    'divhead_name as name',
                    'divhead_nrp as nrp'

                )
                ->get();

            $merge = $deptHead->concat($divHead)->values();

            $committee = User::query()
                ->whereIn('personal_number', $merge->pluck('nrp')->toArray())
                ->select(
                    'id',
                    'name',
                    'title'
                )
                ->orderBy('name', 'asc')
                ->get();

            /*UPDATE REQUEST DOCUMENT*/

            $requestDocument->update([

                'status_id' => 5,

                'stage_id' => 2,

                'substage_id' => null,

                'updated_by' => Auth::id(),

            ]);


            /*INSERT HISTORY*/

            TspRequestDocumentHistory::create([

                'request_document_id' => $requestDocument->id,

                'stage_id' => 2,

                'substage_id' => null,

                'status_id' => 5,

                'action' => TspAction::LEGAL_DRAFTING,
                'action_by' => Auth::id(),

                'created_by' => Auth::id(),

                'created_at' => now(),

            ]);

            $db->commit();

            return view('tsp.request-document.legal-drafting', compact('requestDocument', 'committee'));
        } catch (\Throwable $e) {

            $db->rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Gagal menampilkan halaman legal drafting.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /** Store the legal drafting action for the specified request document.
     * @param \Illuminate\Http\Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */

    public function storeLegalDrafting(Request $request, $id)
    {
        $db = DB::connection('legatra');
        try {
            $validated = $request->validate([
                'draft_contract' => ['required', 'file', 'mimes:pdf', 'max:10240'],

                'committee_id' => ['required', 'array', 'min:1'],
                'committee_id.*' => ['required', 'integer'],
            ]);

            /*VALIDASI PREFIX FILE*/

            // Draft Contract
            if ($request->hasFile('draft_contract')) {

                $draftFileName = $request->file('draft_contract')->getClientOriginalName();

                $draftPrefix = 'draft contract';

                if (!str_starts_with(
                    strtolower(trim($draftFileName)),
                    strtolower($draftPrefix)
                )) {
                    return back()
                        ->withInput()
                        ->withErrors([
                            'draft_contract' =>
                            'Nama file Draft Contract harus diawali dengan prefix Draft Contract.'
                        ]);
                }
            }


            $db->beginTransaction();

            $requestDocument = TspRequestDocument::findOrFail($id);
            $requestDocumentExisting = TspRequestDocument::findOrFail($id);

            /*UPDATE REQUEST DOCUMENT*/

            $requestDocument->update([
                'status_id' => 6,
                'stage_id' => 3,
                'substage_id' => 1,
            ]);

            /*INSERT COMMITTEE*/
            foreach ($validated['committee_id'] as $index => $committeeId) {

                TspRequestDocumentCommittees::create([

                    'request_document_id' => $requestDocument->id,

                    'committee_id' => $committeeId,

                    'sequence' => $index + 1,
                    'verification_ld_status' => false,
                    'verification_flr_status' => false,
                    'created_by' => Auth::id(),
                ]);
            }

            $name = pathinfo(
                $validated['draft_contract']->getClientOriginalName(),
                PATHINFO_FILENAME
            );

            $file = $validated['draft_contract'];

            // Buat nama file baru
            $fileName = $name . '-' . time() . '.' . $file->getClientOriginalExtension();

            // Simpan langsung ke public/upload/request_document
            $file->move(
                public_path('upload/request_document'),
                $fileName
            );

            // Path yang disimpan ke database
            $path =  'upload/request_document/' . $fileName;

            /*UPDATE DRAFT CONTRACT*/
            TspRequestDocumentFile::updateOrCreate(
                [
                    'request_document_id' => $requestDocument->id,
                    'document_type' => 'Draft Contract Legal',
                ],
                [
                    'name' => $fileName,

                    'file_path' => $path,
                    'updated_by' => Auth::id(),
                ]
            );

            /*INSERT HISTORY*/

            TspRequestDocumentHistory::create([

                'request_document_id' => $requestDocument->id,
                'stage_id' => $requestDocumentExisting->stage_id,
                'substage_id' => $requestDocumentExisting->substage_id ?? null,
                'status_id' => $requestDocument->status_id,
                'action' => TspAction::LD_SUBMIT,
                'action_by' => Auth::id(),
                'assigned_to' => $requestDocument->requester_id,
                'created_by' => Auth::id(),
                'created_at' => now(),

            ]);


            /* SEND EMAIL NOTIFICATION TO USER */
            $detail_email = array(
                'title' => $requestDocument->title,
                'subject' => 'Request Document Legal Drafting Completed',
                'message' => 'Request dokumen Anda telah selesai dibuat dan saat ini sudah siap untuk direview.',

            );

            $user = User::find($requestDocument->requester_id);

            // Mail::to($user->email_sf)->send(new \App\Mail\TSP\RequestDocumentNotification($detail_email));
            addNotification($user->id, 'tsp.request-document.tracking', 'Legal Drafting Completed', $requestDocument->id);

            Alert::success('Data Saved Successfully', 'Success Message');
            $db->commit();
            return redirect()
                ->route('tsp.request-document')
                ->with(
                    'success',
                    'Legal Drafting berhasil disubmit.'
                );
        } catch (ValidationException $e) {

            return back()
                ->withErrors($e->errors())
                ->withInput();
        } catch (\Throwable $e) {

            $db->rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Legal Drafting gagal disubmit.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /** Show the request to revision modal for the specified request document.
     * @param int $id
     * @return \Illuminate\View\View
     */
    public function showRequestToRevisionByUser($id)
    {
        $requestDocument = TspRequestDocument::findOrFail($id);

        return view(
            'tsp.request-document.modal.ld.form-request-to-revision-by-user',
            compact('requestDocument')
        );
    }

    /** Request to Revision LD by User
     * @param \Illuminate\Http\Request $request
     * @param int $id
     * @return \Illuminate\Http\RedirectResponse|\Illuminate\Http\JsonResponse
     */
    public function requestToRevisionLDByUser(Request $request, $id)
    {
        $db = DB::connection('legatra');
        try {
            $validated = $request->validate([
                'remark' => ['required', 'string'],
                'attachment' => ['required', 'file', 'mimes:pdf', 'max:10240'],
            ]);

            $db->beginTransaction();

            $requestDocumentExisting = TspRequestDocument::findOrFail($id);
            $requestDocument = TspRequestDocument::findOrFail($id);

            /*UPDATE REQUEST DOCUMENT*/

            $requestDocument->update([
                'status_id' => 10,
                'substage_id' => 3,
            ]);

            /*INSERT HISTORY*/

            $history = TspRequestDocumentHistory::create([
                'request_document_id' => $requestDocument->id,
                'stage_id' => $requestDocumentExisting->stage_id,
                'substage_id' => $requestDocumentExisting->substage_id ?? null,
                'status_id' => $requestDocument->status_id,
                'action' => TspAction::LD_REQUEST_REVISION_USER,
                'action_by' => Auth::id(),
                'created_by' => Auth::id(),
                'assigned_to' => getAdminLegalTSP()->first()->id ?? null,
            ]);

            /*INSERT REMARKS REQUEST TO REVISION*/
            $feedback = TspRequestDocumentFeedback::create([
                'request_document_id' => $requestDocument->id,
                'history_id' => $history->id,
                'stage_id' => $requestDocument->stage_id,
                'substage_id' => $requestDocument->substage_id ?? null,
                'remark' => $validated['remark'],
            ]);

            /*INSERT ATTACHMENT REQUEST TO REVISION */
            if ($request->hasFile('attachment')) {
                $file = $request->file('attachment');
                $name = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
                $fileName = $name . '-' . time() . '.' . $file->getClientOriginalExtension();
                $file->move(public_path('upload/request_document'), $fileName);
                $filePath = 'upload/request_document/' . $fileName;

                TspRequestDocumentFeedbackFile::create([
                    'request_document_feedback_id' => $feedback->id,
                    'name' => $fileName,
                    'file_path' => $filePath,
                ]);
            }

            $data_email = array(
                'title' => $requestDocument->title,
                'remark' => $validated['remark'],
                'subject' => 'Request Document Need Revision',
                'message' => 'Email Pemberitahuan, ada request document yang perlu direvisi',
            );

            // Mail::to(getAdminLegalTSP()->first()->email_sf ?? null)->send(new \App\Mail\TSP\RequestDocumentNotification($data_email));
            addNotification(getAdminLegalTSP()->first()->id ?? null, 'tsp.request-document.tracking', 'Request to Revision Legal Drafting', $requestDocument->id);

            // Alert::success('Data Saved Successfully', 'Success Message');
            $db->commit();
            return response()->json([

                'success' => true,

                'message' => 'Request to Revision berhasil disubmit.',

            ]);
        } catch (ValidationException $e) {

            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {

            $db->rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Request to Revision gagal disubmit.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /** Show the legal drafting revision view for the specified request document.
     * @param int $id
     * @return \Illuminate\View\View
     */
    public function showLegalDraftingRevision($id)
    {
        try {

            $requestDocument = TspRequestDocument::with([
                'committees' => function ($query) {
                    $query->orderBy('sequence', 'asc');
                },
                'files',
            ])->findOrFail($id);

            $draftContract = $requestDocument->files
                ->where('document_type', 'Draft Contract Legal')
                ->first();

            $deptHead = Department::query()
                ->where('company_id', 16731)
                ->select(
                    'depthead_name as name',
                    'depthead_nrp as nrp'

                )
                ->get();
            $divHead = Division::query()
                ->where('company_id', 16731)
                ->select(
                    'divhead_name as name',
                    'divhead_nrp as nrp'

                )
                ->get();

            $merge = $deptHead->concat($divHead)->values();

            $committee = User::query()
                ->whereIn('personal_number', $merge->pluck('nrp')->toArray())
                ->select(
                    'id',
                    'name',
                    'title'
                )
                ->orderBy('name', 'asc')
                ->get();


            // dd($committee);

            return view('tsp.request-document.legal-drafting-revision', compact('requestDocument', 'committee', 'draftContract'));
        } catch (\Throwable $e) {

            return response()->json([
                'success' => false,
                'message' => 'Gagal menampilkan halaman revisi legal drafting.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /** Store the legal drafting revision action for the specified request document.
     * @param \Illuminate\Http\Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function storeLegalDraftingRevision(Request $request, $id)
    {
        $db = DB::connection('legatra');
        try {
            $validated = $request->validate([
                'draft_contract' => ['required', 'file', 'mimes:pdf', 'max:10240'],

                'committee' => ['required', 'array', 'min:1'],
            ]);

            /*VALIDASI PREFIX FILE*/

            // Draft Contract
            if ($request->hasFile('draft_contract')) {

                $draftFileName = $request->file('draft_contract')->getClientOriginalName();

                $draftPrefix = 'draft contract';

                if (!str_starts_with(
                    strtolower(trim($draftFileName)),
                    strtolower($draftPrefix)
                )) {
                    return back()
                        ->withInput()
                        ->withErrors([
                            'draft_contract' =>
                            'Nama file Draft Contract harus diawali dengan prefix Draft Contract.'
                        ]);
                }
            }


            $db->beginTransaction();

            $requestDocumentExisting = TspRequestDocument::findOrFail($id);
            $requestDocument = TspRequestDocument::findOrFail($id);
            $afterCommitteReview = TspRequestDocumentHistory::where('request_document_id', $requestDocument->id)
                // ->where('action', 'Request to Revision LD by User After Committee Review')
                ->where('status_id', 11)
                ->latest()
                ->first();

            /*UPDATE REQUEST DOCUMENT*/

            if ($afterCommitteReview) {
                $requestDocument->update([
                    'status_id' => 8,
                    'stage_id' => 3,
                    'substage_id' => 2,
                ]);
            } else {
                $requestDocument->update([
                    'status_id' => 6,
                    'stage_id' => 3,
                    'substage_id' => 1,
                ]);
            }


            /*DELETE COMMITTEE KEMUDIAN CREATE ULANG*/
            TspRequestDocumentCommittees::where(
                'request_document_id',
                $requestDocument->id
            )->delete();


            foreach ($validated['committee'] as $index => $committeeId) {

                TspRequestDocumentCommittees::create([

                    'request_document_id' => $requestDocument->id,

                    'committee_id' => $committeeId,

                    'sequence' => $index + 1,

                    'verification_ld_status' => false,

                    'verification_flr_status' => false,

                    'created_by' => Auth::id(),

                ]);
            }

            $name = pathinfo(
                $validated['draft_contract']->getClientOriginalName(),
                PATHINFO_FILENAME
            );

            $file = $validated['draft_contract'];

            // Buat nama file baru
            $fileName = $name . '-' . time() . '.' . $file->getClientOriginalExtension();

            // Simpan langsung ke public/upload/request_document
            $file->move(
                public_path('upload/request_document'),
                $fileName
            );

            // Path yang disimpan ke database
            $path =  'upload/request_document/' . $fileName;

            /*UPDATE DRAFT CONTRACT*/
            TspRequestDocumentFile::updateOrCreate(
                [
                    'request_document_id' => $requestDocument->id,
                    'document_type' => 'Draft Contract Legal',
                ],
                [
                    'name' => $fileName,

                    'file_path' => $path,
                    'updated_by' => Auth::id(),

                ]
            );

            /*CARI COMMITTEE YANG BELUM VERIFIKASI*/
            $committee = TspRequestDocumentCommittees::where('request_document_id', $requestDocument->id)
                ->where('deleted_at', null)
                ->where('verification_ld_status', false)
                ->first();

            /*INSERT HISTORY*/

            TspRequestDocumentHistory::create([

                'request_document_id' => $requestDocument->id,
                'stage_id' => $requestDocumentExisting->stage_id,
                'substage_id' => $requestDocumentExisting->substage_id ?? null,
                'status_id' => $requestDocument->status_id,
                'action' => TspAction::LD_REVISION_BY_ADMIN,
                'action_by' => Auth::id(),
                'assigned_to' => $afterCommitteReview ? $committee->committee_id : $requestDocument->requester_id,
                'created_by' => Auth::id(),
                'created_at' => now(),

            ]);


            /* SEND EMAIL NOTIFICATION TO USER */
            $detail_email = array(
                'title' => $requestDocument->title,
                'subject' => 'Request Document Legal Drafting Revision Completed',
                'message' => 'Request dokumen telah selesai direvisi dan saat ini sudah siap untuk direview.',

            );

            $user = User::find($requestDocument->requester_id);
            $committee = User::find($committee->committee_id);

            // Mail::to($afterCommitteReview ? $committee->email_sf : $user->email_sf)->send(new \App\Mail\TSP\RequestDocumentNotification($detail_email));
            addNotification($afterCommitteReview ? $committee->id : $user->id, 'tsp.request-document.tracking', 'Revision Legal Drafting Completed', $requestDocument->id);

            Alert::success('Data Saved Successfully', 'Success Message');
            $db->commit();
            return redirect()
                ->route('tsp.request-document.tracking', $requestDocument->id)
                ->with(
                    'success',
                    'Revisi Legal Drafting berhasil disubmit.'
                );
        } catch (ValidationException $e) {

            return back()
                ->withErrors($e->errors())
                ->withInput();
        } catch (\Throwable $e) {

            $db->rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Revisi Legal Drafting gagal disubmit.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /** Show the verify confirmation modal for the specified request document.
     * @param int $id
     * @return \Illuminate\View\View
     */
    public function verifyConfirmation($id)
    {
        $requestDocument = TspRequestDocument::findOrFail($id);

        return view(
            'tsp.request-document.modal.ld.verify-by-user',
            compact('requestDocument')
        );
    }

    /** Verify LD by User
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function verifyLDByUser($id)
    {
        $db = DB::connection('legatra');
        try {

            $db->beginTransaction();

            $requestDocument = TspRequestDocument::findOrFail($id);
            $requestDocumentExisting = TspRequestDocument::findOrFail($id);

            /*UPDATE REQUEST DOCUMENT*/

            $requestDocument->update([

                'status_id' => 7,
                'stage_id' => 3,
                'substage_id' => 2,
            ]);

            /*CARI COMMITTEE YANG BELUM VERIFIKASI*/
            $committee = TspRequestDocumentCommittees::where('request_document_id', $requestDocument->id)
                ->where('deleted_at', null)
                ->where('verification_ld_status', false)
                ->first();

            /*INSERT HISTORY*/
            TspRequestDocumentHistory::create([

                'request_document_id' => $requestDocument->id,
                'stage_id' => $requestDocumentExisting->stage_id,
                'substage_id' => $requestDocumentExisting->substage_id ?? null,
                'status_id' => $requestDocument->status_id,
                'action' => TspAction::LD_VERIFIED_USER,
                'action_by' => Auth::id(),
                'assigned_to' => $committee->committee_id,
                'created_by' => Auth::id(),
                'created_at' => now(),

            ]);

            /* SEND EMAIL NOTIFICATION TO PIC */
            $detail_email = array(
                'title' => $requestDocument->title,
                'subject' => 'Request Document Verified by User',
                'message' => 'Email Pemberitahuan, request document telah diverifikasi oleh user dan saat ini sudah siap untuk diverifikasi oleh committee terkait.',
            );

            $detail_email_committee = array(
                'title' => $requestDocument->title,
                'subject' => 'Request Document Waiting for Verification',
                'message' => 'Email Pemberitahuan, request document telah diverifikasi oleh user dan saat ini sudah siap untuk diverifikasi oleh committee terkait.',
            );


            $committee = User::find($committee->committee_id);

            // Mail::to(getAdminLegalTSP()->first()->email_sf ?? null)->send(new \App\Mail\TSP\RequestDocumentNotification($detail_email));
            addNotification(getAdminLegalTSP()->first()->id ?? null, 'tsp.request-document.tracking', 'Request Document Verified by User', $requestDocument->id);
            // Mail::to($committee->email_sf)->send(new \App\Mail\TSP\RequestDocumentNotification($detail_email_committee));
            addNotification($committee->id, 'tsp.request-document.tracking', 'Request Document Waiting for Verification', $requestDocument->id);

            $db->commit();

            return response()->json([

                'success' => true,

                'message' =>
                'Request Document berhasil diverifikasi oleh user.',

            ]);
        } catch (ValidationException $e) {

            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {

            $db->rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Gagal memverifikasi Request Document.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /** Show the request to revision modal for the specified request document by committee.
     * @param int $id
     * @return \Illuminate\View\View
     */
    public function showRequestToRevisionByCommittee($id)
    {
        $requestDocument = TspRequestDocument::findOrFail($id);

        return view(
            'tsp.request-document.modal.ld.form-request-to-revision-by-committee',
            compact('requestDocument')
        );
    }

    /** Request to Revision LD by Committee
     * @param \Illuminate\Http\Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function requestToRevisionLDByCommittee(Request $request, $id)
    {
        $db = DB::connection('legatra');
        try {
            $validated = $request->validate([
                'remark' => ['required', 'string'],
                'attachment' => ['required', 'file', 'mimes:pdf', 'max:10240'],
            ]);

            $db->beginTransaction();

            $requestDocument = TspRequestDocument::findOrFail($id);
            $requestDocumentExisting = TspRequestDocument::findOrFail($id);

            /*UPDATE REQUEST DOCUMENT*/

            $requestDocument->update([
                'status_id' => 11,
                'substage_id' => 3,
            ]);

            /*INSERT HISTORY*/

            $history = TspRequestDocumentHistory::create([
                'request_document_id' => $requestDocument->id,
                'stage_id' => $requestDocumentExisting->stage_id,
                'substage_id' => $requestDocumentExisting->substage_id ?? null,
                'status_id' => $requestDocument->status_id,
                'action' => TspAction::LD_REQUEST_REVISION_COMMITTEE,
                'created_by' => Auth::id(),
                'action_by' => Auth::id(),
                'assigned_to' => $requestDocument->requester_id,
            ]);

            /*INSERT REMARKS REQUEST TO REVISION*/
            $feedback = TspRequestDocumentFeedback::create([
                'request_document_id' => $requestDocument->id,
                'history_id' => $history->id,
                'stage_id' => $requestDocument->stage_id,
                'substage_id' => $requestDocument->substage_id ?? null,
                'remark' => $validated['remark'],
            ]);

            /*INSERT ATTACHMENT REQUEST TO REVISION */
            if ($request->hasFile('attachment')) {
                $file = $request->file('attachment');
                $name = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
                $fileName = $name . '-' . time() . '.' . $file->getClientOriginalExtension();
                $file->move(public_path('upload/request_document'), $fileName);
                $filePath = 'upload/request_document/' . $fileName;

                TspRequestDocumentFeedbackFile::create([
                    'request_document_feedback_id' => $feedback->id,
                    'name' => $fileName,
                    'file_path' => $filePath,
                ]);
            }

            /*UPDATE COMMITTEE VERIFICATION STATUS*/
            TspRequestDocumentCommittees::where(
                'request_document_id',
                $requestDocument->id
            )->update([
                'verification_ld_status' => false,
            ]);

            /* SEND EMAIL NOTIFICATION TO USER */
            $data_email = array(
                'title' => $requestDocument->title,
                'remark' => $validated['remark'],
                'subject' => 'Request Document Need Revision',
                'message' => 'Email Pemberitahuan, ada request document yang perlu direvisi',
            );

            $user = User::find($requestDocument->requester_id);

            // Mail::to($user->email_sf ?? null)->send(new \App\Mail\TSP\RequestDocumentNotification($data_email));
            addNotification($user->id, 'tsp.request-document.tracking', 'Request to Revision Legal Drafting by Committee', $requestDocument->id);

            // Alert::success('Data Saved Successfully', 'Success Message');
            $db->commit();
            return response()->json([

                'success' => true,

                'message' => 'Request to Revision berhasil disubmit.',

            ]);
        } catch (ValidationException $e) {

            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {

            $db->rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Request to Revision gagal disubmit.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /** Show the revision view for the specified request document.
     * @param int $id
     * @return \Illuminate\View\View
     */
    public function showRevision($id)
    {
        try {

            $requestDocument = TspRequestDocument::with([
                'customer',
                'files',
            ])->findOrFail($id);

            $draftContract = $requestDocument->files
                ->where('document_type', 'Draft Contract User')
                ->all();

            $quotation = $requestDocument->files
                ->where('document_type', 'Quotation')
                ->first();

            $other = $requestDocument->files
                ->where('document_type', 'Other')
                ->all();

            return view(
                'tsp.request-document.revision',
                compact(
                    'requestDocument',
                    'draftContract',
                    'quotation',
                    'other'
                )
            );
        } catch (\Throwable $e) {

            return redirect()->route('tsp.request-document')
                ->with('error', 'Data Request Document tidak ditemukan.');
        }
    }


    /** Store the revision for the specified request document.
     * @param \Illuminate\Http\Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function storeRevision(Request $request, $id)
    {
        $action = $request->input('action_type');
        $requestDocumentExisting = TspRequestDocument::findOrFail($id);
        $requestDocument = TspRequestDocument::findOrFail($id);
        $draftContract = TspRequestDocumentFile::where('request_document_id', $requestDocument->id)
            ->where(
                'document_type',
                'Draft Contract User'
            )
            ->first();
        $quotation = TspRequestDocumentFile::where('request_document_id', $requestDocument->id)
            ->where(
                'document_type',
                'Quotation'
            )
            ->first();

        /*VALIDATION */

        if ($action === 'draft') {

            $rules = [

                'title' => ['required', 'string', 'max:255'],
                // Optional fields
                'contract_type' => [
                    'nullable',
                    Rule::in([
                        'Part',
                        'Service',
                        'Reman',
                        'Unit'
                    ])
                ],

                'potential_amount' => ['nullable', 'numeric'],

                'sign_status' => [
                    'nullable',
                    Rule::in([
                        'Not Signed',
                        'Partial Signed',
                        'Fully Signed'
                    ])
                ],

                'is_project' => ['nullable', 'boolean'],

                'sow' => ['nullable', 'string'],
                'transaction_procedure' => ['nullable', 'string'],
                'kpi' => ['nullable', 'string'],

                'pic_name' => ['nullable', 'string', 'max:255'],

                'pic_position' => ['nullable', 'string', 'max:255'],


                'pic_email' => ['nullable', 'email', 'max:255'],

                'pic_phone' => ['nullable', 'string', 'max:50'],
                'draft_contract' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],

                'quotation' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],

                'customer_id' => ['nullable'],

                'customer_name' => ['nullable', 'string', 'max:255'],
                'customer_nib' => ['nullable', 'string', 'max:255'],
                'customer_npwp' => ['nullable', 'string', 'max:255'],
                'customer_address' => ['nullable', 'string', 'max:255'],
                'customer_postal_code' => ['nullable', 'string', 'max:10'],
                'customer_email' => ['nullable', 'email', 'max:255'],
                'customer_pic_name' => ['nullable', 'string', 'max:255'],
                'customer_pic_position' => ['nullable', 'string', 'max:255'],
                'customer_pic_email' => ['nullable', 'email', 'max:255'],
                'customer_pic_phone' => ['nullable', 'string', 'max:50'],
            ];
        } else {

            $rules = [

                'title' => ['required', 'string', 'max:255'],
                'contract_type' => ['required', Rule::in(['Part', 'Service', 'Reman', 'Unit'])],
                'potential_amount' => ['required', 'numeric', 'min:0'],
                'sign_status' => [
                    'required',
                    Rule::in([
                        'Not Signed',
                        'Partial Signed',
                        'Fully Signed'
                    ])
                ],

                'is_project' => ['required', 'boolean'],

                'sow' => ['required', 'string'],

                'transaction_procedure' => ['required', 'string'],

                'kpi' => ['required', 'string'],

                'pic_name' => ['required', 'string', 'max:255'],


                'pic_position' => ['required', 'string', 'max:255'],

                'pic_email' => ['required', 'email', 'max:255'],


                'pic_phone' => ['required', 'string', 'max:50'],

                'draft_contract' => [($requestDocument->status_id == 1 && !$draftContract) ? 'required' : 'nullable', 'file', 'mimes:pdf', 'max:10240'],

                'quotation' => [($requestDocument->status_id == 1 && !$quotation) ? 'required' : 'nullable', 'file', 'mimes:pdf', 'max:10240'],

                'customer_id' => ['required'],
                'customer_name' => ['required', 'string', 'max:255'],
                'customer_nib' => ['required', 'string', 'max:255'],
                'customer_npwp' => ['required', 'string', 'max:255'],
                'customer_address' => ['required', 'string', 'max:255'],
                'customer_postal_code' => ['required', 'string', 'max:10'],

                'customer_email' => ['required', 'email', 'max:255'],
                'customer_pic_name' => ['required', 'string', 'max:255'],
                'customer_pic_position' => ['required', 'string', 'max:255'],

                'customer_pic_email' => ['required', 'email', 'max:255'],

                'customer_pic_phone' => ['required', 'string', 'max:50'],


            ];
        }

        $validated = $request->validate($rules);


        /*VALIDASI PREFIX FILE*/

        // Draft Contract
        if ($request->hasFile('draft_contract')) {

            $draftFileName = $request->file('draft_contract')->getClientOriginalName();

            $draftPrefix = 'draft contract';

            if (!str_starts_with(
                strtolower(trim($draftFileName)),
                strtolower($draftPrefix)
            )) {
                return back()
                    ->withInput()
                    ->withErrors([
                        'draft_contract' =>
                        'Nama file Draft Contract harus diawali dengan prefix Draft Contract.'
                    ]);
            }
        }

        // Quotation
        if ($request->hasFile('quotation')) {

            $quotationFileName = $request->file('quotation')->getClientOriginalName();

            $quotationPrefix = 'quotation';

            if (!str_starts_with(
                strtolower(trim($quotationFileName)),
                strtolower($quotationPrefix)
            )) {
                return back()
                    ->withInput()
                    ->withErrors([
                        'quotation' =>
                        'Nama file Quotation harus diawali dengan prefix Quotation.'
                    ]);
            }
        }


        /*UPDATE*/

        $db = DB::connection('legatra');

        $db->beginTransaction();
        try {

            $requestDocument = TspRequestDocument::findOrFail($id);

            /* UPDATE REQUEST DOCUMENT */

            $requestDocument->update([
                'stage_id' => 3,
                'status_id' => 10,
                'substage_id' => 3,

                'title' => $validated['title'],

                'contract_type' => $validated['contract_type']
                    ?? $requestDocument->contract_type,

                'potential_amount' => $validated['potential_amount']
                    ?? $requestDocument->potential_amount,

                'sign_status' => $validated['sign_status']
                    ?? $requestDocument->sign_status,

                'is_project' => (bool) $validated['is_project']
                    ?? $requestDocument->is_project,

                'sow' => $validated['sow']
                    ?? $requestDocument->sow,

                'transaction_procedure' =>
                $validated['transaction_procedure']
                    ?? $requestDocument->transaction_procedure,

                'kpi' => $validated['kpi']
                    ?? $requestDocument->kpi,


            ]);


            // UPDATE PIC
            if (
                !empty($validated['pic_name'])
            ) {
                $pic = TspRequestDocumentPic::updateOrCreate(
                    [
                        'request_document_id' => $requestDocument->id,
                    ],
                    [
                        'name' => $validated['pic_name'] ?? null,

                        'position' => $validated['pic_position'] ?? null,

                        'email' => $validated['pic_email'] ?? null,

                        'phone' => $validated['pic_phone'] ?? null,
                    ]
                );
            }



            /*  UPDATE CUSTOMER */
            if (
                !empty($validated['customer_name'])
            ) {
                $customer = TspRequestDocumentCustomer::updateOrCreate(
                    [
                        'request_document_id' => $requestDocument->id,
                    ],
                    [
                        'name' => $validated['customer_name'] ?? null,

                        'nib' => $validated['customer_nib'] ?? null,

                        'npwp' => $validated['customer_npwp'] ?? null,

                        'address' => $validated['customer_address'] ?? null,
                        'postal_code' => $validated['customer_postal_code'] ?? null,

                        'email' => $validated['customer_email'] ?? null,
                    ]
                );
            }


            /*  UPDATE CUSTOMER PIC */
            if (
                !empty($validated['customer_id']) ||
                !empty($validated['customer_pic_name'])
            ) {
                TspRequestDocumentCustomerPic::updateOrCreate(
                    [
                        'request_document_customer_id' => $customer->id,
                    ],
                    [
                        'name' => $validated['customer_pic_name'] ?? null,

                        'position' => $validated['customer_pic_position'] ?? null,

                        'email' => $validated['customer_pic_email'] ?? null,
                        'phone' => $validated['customer_pic_phone'] ?? null,
                    ]
                );
            }



            /*UPDATE DRAFT CONTRACT*/

            if ($request->hasFile('draft_contract')) {

                $file = $request->file('draft_contract');

                $name = pathinfo(
                    $file->getClientOriginalName(),
                    PATHINFO_FILENAME
                );

                $fileName = $name
                    . '-'
                    . time()
                    . '.'
                    . $file->getClientOriginalExtension();

                $file->move(
                    public_path('upload/request_document'),
                    $fileName
                );

                $filePath =
                    'upload/request_document/' . $fileName;


                // $existingFile = TspRequestDocumentFile::where(
                //     'request_document_id',
                //     $requestDocument->id
                // )
                //     ->where(
                //         'document_type',
                //         'Draft Contract User'
                //     )
                //     ->first();


                // if ($existingFile) {

                //     /*Hapus file lama jika ada*/

                //     if (
                //         $existingFile->file_path &&
                //         file_exists(
                //             public_path($existingFile->file_path)
                //         )
                //     ) {
                //         unlink(
                //             public_path(
                //                 $existingFile->file_path
                //             )
                //         );
                //     }


                //     $existingFile->update([
                //         'name' => $fileName,

                //         'file_path' =>
                //         $filePath,
                //     ]);
                // }
                // else {

                TspRequestDocumentFile::create([
                    'request_document_id' =>
                    $requestDocument->id,

                    'name' => $fileName,

                    'document_type' =>
                    'Draft Contract User',

                    'file_path' =>
                    $filePath,
                    'created_by' => Auth::id(),
                ]);
                // }
            }





            /*UPDATE QUOTATION*/

            if ($request->hasFile('quotation')) {

                $file = $request->file('quotation');

                $name = pathinfo(
                    $file->getClientOriginalName(),
                    PATHINFO_FILENAME
                );

                $fileName = $name
                    . '-'
                    . time()
                    . '.'
                    . $file->getClientOriginalExtension();

                $file->move(
                    public_path('upload/request_document'),
                    $fileName
                );

                $filePath =
                    'upload/request_document/' . $fileName;


                $existingFile = TspRequestDocumentFile::where(
                    'request_document_id',
                    $requestDocument->id
                )
                    ->where(
                        'document_type',
                        'Quotation'
                    )
                    ->first();


                if ($existingFile) {

                    if (
                        $existingFile->file_path &&
                        file_exists(
                            public_path($existingFile->file_path)
                        )
                    ) {
                        unlink(
                            public_path(
                                $existingFile->file_path
                            )
                        );
                    }


                    $existingFile->update([
                        'name' => $fileName,

                        'file_path' =>
                        $filePath,
                    ]);
                } else {

                    TspRequestDocumentFile::create([
                        'request_document_id' =>
                        $requestDocument->id,

                        'name' => $fileName,

                        'document_type' =>
                        'Quotation',

                        'file_path' =>
                        $filePath,
                        'created_by' => Auth::id(),
                    ]);
                }
            }

            /*UPDATE COMMITTEE VERIFICATION STATUS*/
            TspRequestDocumentCommittees::where(
                'request_document_id',
                $requestDocument->id
            )->update([
                'verification_ld_status' => false,
            ]);


            /*UPDATE HISTORY*/

            TspRequestDocumentHistory::create([
                'request_document_id' => $requestDocument->id,
                'stage_id' => $requestDocumentExisting->stage_id,
                'substage_id' => $requestDocumentExisting->substage_id,
                'status_id' => $requestDocument->status_id,
                'action' => TspAction::LD_REVISION_BY_USER,
                'action_by' => Auth::id(),
                'assigned_to' => getAdminLegalTSP()->first()->id ?? null,
                'created_by' => Auth::id(),
                'created_at' => now(),
            ]);

            /* SEND EMAIL NOTIFICATION TO ADMIN */
            $detail_email = array(
                'title' => $requestDocument->title,
                'subject' => 'Request Document Need Revision',
                'message' => 'Email Pemberitahuan, ada request document yang perlu direvisi',
            );

            // Mail::to(getAdminLegalTSP()->first()->email ?? null)->send(new \App\Mail\TSP\RequestDocumentNotification($detail_email));
            addNotification(getAdminLegalTSP()->first()->id ?? null, 'tsp.request-document.tracking', 'Request to Revision Legal Drafting After Committee Review', $requestDocument->id);


            Alert::success('Data Saved Successfully', 'Success Message');
            $db->commit();
            return redirect()
                ->route('tsp.request-document.tracking', $requestDocument->id)
                ->with(
                    'success',
                    'Request Document berhasil diperbarui dan disubmit.'
                );
        } catch (\Throwable $e) {
            $db->rollBack();

            return back()
                ->withInput()
                ->with(
                    'error',
                    'Terjadi kesalahan saat memperbarui data.'
                );
        }
    }

    /** Show the verify confirmation modal for the specified request document by committee.
     * @param int $id
     * @return \Illuminate\View\View
     */
    public function verifyConfirmationCommittee($id)
    {
        $requestDocument = TspRequestDocument::findOrFail($id);

        return view(
            'tsp.request-document.modal.ld.verify-by-committee',
            compact('requestDocument')
        );
    }

    /** Verify LD by Committee
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function verifyLDByCommittee($id)
    {
        $db = DB::connection('legatra');

        try {

            $db->beginTransaction();


            /*GET REQUEST DOCUMENT*/
            $requestDocument = TspRequestDocument::findOrFail($id);
            $requestDocumentExisting = TspRequestDocument::findOrFail($id);

            /*CARI COMMITTEE YANG SEDANG LOGIN */
            $currentCommittee = TspRequestDocumentCommittees::where(
                'request_document_id',
                $requestDocument->id
            )
                ->where('committee_id', Auth::id())
                ->where('verification_ld_status', false)
                ->whereNull('deleted_at')
                ->first();


            /*VALIDASI COMMITTEE*/
            if (!$currentCommittee) {

                throw new \Exception(
                    'Anda bukan committee yang sedang mendapatkan giliran untuk melakukan verifikasi.'
                );
            }


            /*UPDATE STATUS VERIFIKASI COMMITTEE SAAT INI*/
            $currentCommittee->update([
                'verification_ld_status' => true,

            ]);


            /*CEK COMMITTEE YANG MASIH BELUM VERIFIKASI*/
            $nextCommittee = TspRequestDocumentCommittees::where(
                'request_document_id',
                $requestDocument->id
            )
                ->where('verification_ld_status', false)
                ->whereNull('deleted_at')
                ->orderBy('sequence', 'asc')
                ->first();


            /*JIKA MASIH ADA COMMITTEE BERIKUTNYA*/
            if ($nextCommittee) {

                /*UPDATE REQUEST DOCUMENT*/
                $requestDocument->update([

                    'status_id' => 8,

                    'stage_id' => 3,

                    'substage_id' => 2,

                ]);


                /*INSERT HISTORY*/
                TspRequestDocumentHistory::create([

                    'request_document_id' => $requestDocument->id,

                    'stage_id' => $requestDocumentExisting->stage_id,

                    'substage_id' => $requestDocumentExisting->substage_id,

                    'status_id' => $requestDocument->status_id,

                    'action' => TspAction::LD_VERIFIED_COMMITTEE,

                    'action_by' => Auth::id(),

                    'assigned_to' => $nextCommittee->committee_id,

                    'created_by' => Auth::id(),

                    'created_at' => now(),

                ]);


                /*GET NEXT COMMITTEE USER*/

                $nextCommitteeUser = User::find(
                    $nextCommittee->committee_id
                );


                /*SEND EMAIL TO NEXT COMMITTEE*/

                if (
                    $nextCommitteeUser &&
                    $nextCommitteeUser->email_sf
                ) {

                    $detail_email = [

                        'title' => $requestDocument->title,

                        'subject' => 'Request Document Menunggu Verifikasi',

                        'message' =>
                        'Request Document telah diverifikasi oleh committee sebelumnya dan saat ini menunggu verifikasi Anda.',

                    ];


                    // Mail::to($nextCommitteeUser->email_sf)->send(new \App\Mail\TSP\RequestDocumentNotification($detail_email));
                    addNotification($nextCommitteeUser->id, 'tsp.request-document.tracking', 'Request Document Waiting for Verification', $requestDocument->id);
                }


                $db->commit();


                return response()->json([

                    'success' => true,

                    'message' =>
                    'Verifikasi berhasil. Request Document telah diteruskan ke committee berikutnya.',

                ]);
            } else {

                /* JIKA SEMUA COMMITTEE SUDAH VERIFIKASI 
                UPDATE REQUEST DOCUMENT*/

                $requestDocument->update([
                    'status_id' => 9,
                    'stage_id' => 4,
                    'substage_id' => null,

                ]);


                /*INSERT HISTORY*/

                TspRequestDocumentHistory::create([

                    'request_document_id' => $requestDocument->id,

                    'stage_id' => $requestDocumentExisting->stage_id,

                    'substage_id' => $requestDocumentExisting->substage_id ?? null,

                    'status_id' => $requestDocument->status_id,

                    'action' => TspAction::LD_VERIFIED_COMMITTEE,

                    'action_by' => Auth::id(),

                    'assigned_to' => $requestDocument->requester_id,

                    'created_by' => Auth::id(),

                    'created_at' => now(),

                ]);


                /* GET USER / REQUESTER */
                $requester = User::find($requestDocument->requester_id);

                /* GET ADMIN LEGAL */
                $adminLegal = getAdminLegalTSP()->first();


                /* EMAIL DETAIL */
                $detail_email = [

                    'title' => $requestDocument->title,
                    'subject' => 'Request Document Verified by Committee',
                    'message' => 'Seluruh Committee telah melakukan verifikasi. Request Document telah selesai diverifikasi oleh Committee dan akan dilanjutkan ke proses Negotiation.',

                ];


                /* SEND EMAIL TO USER */
                if ($requester && $requester->email_sf) {
                    // Mail::to($requester->email_sf)->send(new \App\Mail\TSP\RequestDocumentNotification($detail_email));
                }
                addNotification($requester->id, 'tsp.request-document.tracking', 'Request Document Verified by Committee', $requestDocument->id);

                /* SEND EMAIL TO ADMIN LEGAL */

                if ($adminLegal && $adminLegal->email_sf) {
                    // Mail::to($adminLegal->email_sf)->send(new \App\Mail\TSP\RequestDocumentNotification($detail_email));
                }
                addNotification($adminLegal->id, 'tsp.request-document.tracking', 'Request Document Verified by Committee', $requestDocument->id);

                $db->commit();


                return response()->json([

                    'success' => true,

                    'message' =>
                    'Semua Committee telah melakukan verifikasi. Request Document berhasil dilanjutkan ke tahap Negotiation.',

                ]);
            }
        } catch (ValidationException $e) {

            if ($db->transactionLevel() > 0) {
                $db->rollBack();
            }


            return response()->json([

                'success' => false,

                'message' => 'Validation failed.',

                'errors' => $e->errors(),

            ], 422);
        } catch (\Throwable $e) {

            if ($db->transactionLevel() > 0) {
                $db->rollBack();
            }


            return response()->json([

                'success' => false,

                'message' =>
                'Gagal memverifikasi Request Document.',

                'error' => $e->getMessage(),

            ], 500);
        }
    }

    /** Show the upload final document modal for the specified request document.
     * @param int $id
     * @return \Illuminate\View\View
     */
    public function showUploadFinalDocument($id)
    {
        $requestDocument = TspRequestDocument::findOrFail($id);

        return view(
            'tsp.request-document.modal.form-upload-final-document',
            compact('requestDocument')
        );
    }

    /** Upload the final document for the specified request document.
     * @param \Illuminate\Http\Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function uploadFinalDocument(Request $request, $id)
    {
        $db = DB::connection('legatra');
        try {
            $validated = $request->validate([
                'final_document' => ['required', 'file', 'mimes:pdf', 'max:10240'],
            ]);

            $db->beginTransaction();

            $requestDocument = TspRequestDocument::findOrFail($id);
            $requestDocumentExisting = TspRequestDocument::findOrFail($id);
            $documentNumber = null;
            $documentNumber = $requestDocument->document_number;

            /*UPDATE REQUEST DOCUMENT*/
            if (!$documentNumber) {
                $documentNumber = (function () {
                    $prefix = 'Lgl/Agreement/TRIATRA/';

                    $lastNo = TspRequestDocument::whereNotNull('document_number')
                        ->where('document_number', 'like', $prefix . '%')
                        ->whereNotIn('status_id', [3, 4])
                        ->lockForUpdate()
                        ->selectRaw("
                            MAX(
                                CAST(
                                    SUBSTRING_INDEX(
                                        SUBSTRING_INDEX(document_number, '/', 4),
                                        '/',
                                        -1
                                    ) AS UNSIGNED
                                )
                            ) as last_no
                        ")
                        ->value('last_no');

                    $nextNo = ((int) $lastNo) + 1;

                    $romanMonths = [
                        1 => 'I',
                        2 => 'II',
                        3 => 'III',
                        4 => 'IV',
                        5 => 'V',
                        6 => 'VI',
                        7 => 'VII',
                        8 => 'VIII',
                        9 => 'IX',
                        10 => 'X',
                        11 => 'XI',
                        12 => 'XII',
                    ];

                    $month = $romanMonths[(int) now()->format('n')];
                    $year = now()->format('y');

                    return $prefix . $nextNo . '/' . $month . '/' . $year;
                })();
            }

            $requestDocument->update([
                'status_id' => 13,
                'stage_id' => 5,
                'substage_id' => null,
                'document_number' => $documentNumber,
            ]);

            /*INSERT HISTORY*/

            TspRequestDocumentHistory::create([
                'request_document_id' => $requestDocument->id,
                'stage_id' => $requestDocumentExisting->stage_id,
                'substage_id' => $requestDocumentExisting->substage_id ?? null,
                'status_id' => $requestDocument->status_id,
                'action' => TspAction::UPLOAD_FINAL_DOCUMENT,
                'action_by' => Auth::id(),
                'assigned_to' => getAdminLegalTSP()->first()->id ?? null,
            ]);

            /*INSERT FILE*/
            if ($request->hasFile('final_document')) {

                $file = $validated['final_document'];

                $name = pathinfo(
                    $file->getClientOriginalName(),
                    PATHINFO_FILENAME
                );

                $fileName = $name
                    . '-'
                    . time()
                    . '.'
                    . $file->getClientOriginalExtension();

                $file->move(
                    public_path('upload/request_document'),
                    $fileName
                );

                $filePath = 'upload/request_document/' . $fileName;

                TspRequestDocumentFile::create([
                    'request_document_id' => $requestDocument->id,

                    'name' => $fileName,

                    'document_type' => 'Final Contract',

                    'file_path' => $filePath,
                    'created_by' => Auth::id(),
                ]);
            }

            $data_email = array(
                'title' => $requestDocument->title,
                'subject' => 'Final Document Uploaded',
                'message' => 'Email Pemberitahuan, Final Document telah diunggah dan siap untuk diproses lebih lanjut oleh Admin Legal.',
            );

            // Mail::to(getAdminLegalTSP()->first()->email_sf ?? null)->send(new \App\Mail\TSP\RequestDocumentNotification($data_email));
            addNotification(getAdminLegalTSP()->first()->id ?? null, 'tsp.request-document.tracking', 'Final Document Uploaded', $requestDocument->id);

            // Alert::success('Data Saved Successfully', 'Success Message');
            $db->commit();
            return response()->json([

                'success' => true,
                'message' => 'Final Document berhasil diunggah.',

            ]);
        } catch (ValidationException $e) {

            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {

            $db->rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Final Document gagal disubmit.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /** Show the create form for legal review for the specified request document.
     * @param int $id
     * @return \Illuminate\View\View
     */
    public function showCreateFormLegalReview($id)
    {
        try {

            $requestDocument = TspRequestDocument::with('customer')->findOrFail($id);
            $flr = TspFormLegalReview::where('request_document_id', $id)->first();
            $rawDepartment = Department::where('company_id', 16731)->get();
            $pic = TspRequestDocumentPic::where('request_document_id', $requestDocument->id)->first();

            $department = $rawDepartment->map(function ($item) {
                return [
                    'id' => $item->id,
                    'name' => preg_replace('/\s+/', ' ', trim($item->nama))
                ];
            });

            $viewData = compact('requestDocument', 'department', 'pic');

            if ($flr) {
                $viewData['flr'] = $flr;
            }

            return view('tsp.request-document.form-legal-review.create', $viewData);
        } catch (\Throwable $e) {

            return response()->json([
                'success' => false,
                'message' => 'Gagal menampilkan halaman form legal review.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /** Store the create form for legal review for the specified request document.
     * @param \Illuminate\Http\Request $request
     * @param int $id
     * @return \Illuminate\Http\RedirectResponse|\Illuminate\Http\JsonResponse
     */
    public function storeCreateFormLegalReview(Request $request, $id)
    {
        $db = DB::connection('legatra');
        try {
            $validated = $request->validate([
                'date' => ['required', 'date'],
                'department_id' => ['required', 'numeric'],
                'document_objective' => ['required', 'string', 'max:255'],
                'start_date' => ['required', 'string', 'max:255'],
                'end_date' => ['required', 'string', 'max:255'],
                'incoterm' => ['required', 'string', 'max:255'],
                'work_location' => ['required', 'string', 'max:255'],
                'delivery_location' => ['required', 'string', 'max:255'],
                'term_of_payment' => ['required', 'string', 'max:255'],
                'resume' => ['required', 'string'],
                'legal_note' => ['required', 'string'],
                'validation_required_by' => ['required', 'string', 'max:255'],
                'investment' => ['nullable'],
                'manpower_provision' => ['nullable'],
                'sanction' => ['nullable'],
                'penalty' => ['nullable'],
                'insurance' => ['nullable'],
                'sla' => ['nullable'],
            ]);

            $db->beginTransaction();

            $requestDocument = TspRequestDocument::findOrFail($id);
            $requestDocumentExisting = TspRequestDocument::findOrFail($id);
            $flr = TspFormLegalReview::where('request_document_id', $requestDocument->id)->first();

            /*INSERT FORM LEGAL REVIEW*/
            TspFormLegalReview::updateOrCreate(
                ['request_document_id' => $requestDocument->id],
                [
                    'request_document_id' => $requestDocument->id,
                    'date' => $validated['date'],
                    'department_id' => $validated['department_id'],
                    'document_objective' => $validated['document_objective'],
                    'start_date' => $validated['start_date'],
                    'end_date' => $validated['end_date'],
                    'incoterm' => $validated['incoterm'],
                    'work_location' => $validated['work_location'],
                    'delivery_location' => $validated['delivery_location'],
                    'term_of_payment' => $validated['term_of_payment'],
                    'resume' => $validated['resume'],
                    'legal_note' => $validated['legal_note'],
                    'validation_required_by' => $validated['validation_required_by'],
                    'investment' => $validated['investment'] ?? 'Tersedia/Tidak Tersedia',
                    'manpower_provision' => $validated['manpower_provision'] ?? 'Tersedia/Tidak Tersedia',
                    'sanction' => $validated['sanction'] ?? 'Tersedia/Tidak Tersedia',
                    'penalty' => $validated['penalty'] ?? 'Tersedia/Tidak Tersedia',
                    'insurance' => $validated['insurance'] ?? 'Tersedia/Tidak Tersedia',
                    'sla' => $validated['sla'] ?? 'Tersedia/Tidak Tersedia',
                    'version' => (!empty($flr) && !empty($flr->version) && is_numeric($flr->version))
                        ? number_format(((float) $flr->version) + 0.1, 1, '.', '')
                        : '1.0',
                ]
            );

            /*UPDATE REQUEST DOCUMENT*/

            $requestDocument->update([
                'status_id' => 6,
                'stage_id' => 6,
                'substage_id' => 4,
            ]);



            /*INSERT HISTORY*/

            TspRequestDocumentHistory::create([

                'request_document_id' => $requestDocument->id,
                'stage_id' => $requestDocumentExisting->stage_id,
                'substage_id' => $requestDocumentExisting->substage_id ?? null,
                'status_id' => $requestDocument->status_id,
                'action' => TspAction::CREATE_FLR,
                'action_by' => Auth::id(),
                'assigned_to' => $requestDocument->requester_id,
                'created_by' => Auth::id(),
                'created_at' => now(),

            ]);


            /* SEND EMAIL NOTIFICATION TO USER */
            $detail_email = array(
                'title' => $requestDocument->title,
                'subject' => 'Request Document Form Legal Review Created',
                'message' => 'Email Pemberitahuan, Form Legal Review telah dibuat dan siap untuk direview',

            );

            $user = User::find($requestDocument->requester_id);

            // Mail::to($user->email_sf)->send(new \App\Mail\TSP\RequestDocumentNotification($detail_email));
            addNotification($user->id, 'tsp.request-document.tracking', 'Form Legal Review Created', $requestDocument->id);

            Alert::success('Data Saved Successfully', 'Success Message');
            $db->commit();
            return redirect()
                ->route('tsp.request-document.tracking', $requestDocument->id)
                ->with(
                    'success',
                    'Form Legal Review berhasil dibuat.'
                );
        } catch (ValidationException $e) {
            return back()
                ->withErrors($e->errors())
                ->withInput();
        } catch (\Throwable $e) {

            $db->rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Form Legal Review gagal dibuat.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /** Show the request to revision modal for the specified request document by user.
     * @param int $id
     * @return \Illuminate\View\View
     */
    public function showRequestToRevisionFLRByUser($id)
    {
        $requestDocument = TspRequestDocument::findOrFail($id);

        return view(
            'tsp.request-document.modal.flr.form-request-to-revision-by-user',
            compact('requestDocument')
        );
    }

    /** Request to revision for the specified request document by user.
     * @param \Illuminate\Http\Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function requestToRevisionFLRByUser(Request $request, $id)
    {
        $db = DB::connection('legatra');
        try {
            $validated = $request->validate([
                'remark' => ['required', 'string'],
                'attachment' => ['required', 'file', 'mimes:pdf', 'max:10240'],
            ]);

            $db->beginTransaction();

            $requestDocument = TspRequestDocument::findOrFail($id);
            $requestDocumentExisting = TspRequestDocument::findOrFail($id);

            /*UPDATE REQUEST DOCUMENT*/

            $requestDocument->update([
                'status_id' => 12,
                'stage_id' => 6,
                'substage_id' => 6,
            ]);

            /*INSERT HISTORY*/

            $history = TspRequestDocumentHistory::create([
                'request_document_id' => $requestDocument->id,
                'stage_id' => $requestDocumentExisting->stage_id,
                'substage_id' => $requestDocumentExisting->substage_id ?? null,
                'status_id' => $requestDocument->status_id,
                'action' => TspAction::FLR_REQUEST_REVISION_USER,
                'action_by' => Auth::id(),
                'assigned_to' => getAdminLegalTSP()->first()->id ?? null,
            ]);

            /*INSERT REMARKS REQUEST TO REVISION*/
            $feedback = TspRequestDocumentFeedback::create([
                'request_document_id' => $requestDocument->id,
                'history_id' => $history->id,
                'stage_id' => $requestDocument->stage_id,
                'substage_id' => $requestDocument->substage_id ?? null,
                'remark' => $validated['remark'],
            ]);

            /*INSERT ATTACHMENT REQUEST TO REVISION */
            if ($request->hasFile('attachment')) {
                $file = $request->file('attachment');
                $name = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
                $fileName = $name . '-' . time() . '.' . $file->getClientOriginalExtension();
                $file->move(public_path('upload/request_document'), $fileName);
                $filePath = 'upload/request_document/' . $fileName;

                TspRequestDocumentFeedbackFile::create([
                    'request_document_feedback_id' => $feedback->id,
                    'name' => $fileName,
                    'file_path' => $filePath,
                ]);
            }

            $data_email = array(
                'title' => $requestDocument->title,
                'remark' => $validated['remark'],
                'subject' => 'Form Legal Review Need Revision',
                'message' => 'Email Pemberitahuan, ada Form Legal Review yang perlu direvisi',
            );

            // Mail::to(getAdminLegalTSP()->first()->email_sf ?? null)->send(new \App\Mail\TSP\RequestDocumentNotification($data_email));
            addNotification(getAdminLegalTSP()->first()->id ?? null, 'tsp.request-document.tracking', 'Form Legal Review Need Revision', $requestDocument->id);

            // Alert::success('Data Saved Successfully', 'Success Message');
            $db->commit();
            return response()->json([

                'success' => true,

                'message' => 'Request to Revision berhasil disubmit.',

            ]);
        } catch (ValidationException $e) {

            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {

            $db->rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Request to Revision gagal disubmit.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /** Show the create form for legal review for the specified request document.
     * @param int $id
     * @return \Illuminate\View\View
     */
    public function showRevisionFormLegalReview($id)
    {
        try {

            $requestDocument = TspRequestDocument::with('customer')->findOrFail($id);
            $flr = TspFormLegalReview::where('request_document_id', $id)->firstOrFail();
            $rawDepartment = Department::where('company_id', 16731)->get();
            $pic = TspRequestDocumentPic::where('request_document_id', $requestDocument->id)->first();

            $department = $rawDepartment->map(function ($item) {
                return [
                    'id' => $item->id,
                    'name' => preg_replace('/\s+/', ' ', trim($item->nama))
                ];
            });

            return view('tsp.request-document.form-legal-review.revision', compact('requestDocument', 'flr', 'department', 'pic'));
        } catch (\Throwable $e) {

            return response()->json([
                'success' => false,
                'message' => 'Gagal menampilkan halaman form legal review.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /** Store the revision form for legal review for the specified request document.
     * @param \Illuminate\Http\Request $request
     * @param int $id
     * @return \Illuminate\Http\RedirectResponse|\Illuminate\Http\JsonResponse
     */
    public function storeRevisionFormLegalReview(Request $request, $id)
    {
        $db = DB::connection('legatra');
        try {
            $validated = $request->validate([
                'date' => ['required', 'date'],
                'department_id' => ['required', 'string', 'max:255'],
                'document_objective' => ['required', 'string', 'max:255'],
                'start_date' => ['required', 'date'],
                'end_date' => ['required', 'date'],
                'incoterm' => ['required', 'string', 'max:255'],
                'work_location' => ['required', 'string', 'max:255'],
                'delivery_location' => ['required', 'string', 'max:255'],
                'term_of_payment' => ['required', 'string', 'max:255'],
                'resume' => ['required', 'string'],
                'legal_note' => ['required', 'string'],
                'validation_required_by' => ['required', 'string', 'max:255'],
                'investment' => ['nullable'],
                'manpower_provision' => ['nullable'],
                'sanction' => ['nullable'],
                'penalty' => ['nullable'],
                'insurance' => ['nullable'],
                'sla' => ['nullable'],
                'version' => ['nullable'],
            ]);

            $db->beginTransaction();

            $requestDocument = TspRequestDocument::findOrFail($id);
            $requestDocumentExisting = TspRequestDocument::findOrFail($id);
            $flr = TspFormLegalReview::where('request_document_id', $requestDocument->id)->first();

            /*INSERT FORM LEGAL REVIEW*/
            TspFormLegalReview::where('request_document_id', $requestDocument->id)->update([
                'date' => $validated['date'],
                'department_id' => $validated['department_id'],
                'document_objective' => $validated['document_objective'],
                'start_date' => $validated['start_date'],
                'end_date' => $validated['end_date'],
                'incoterm' => $validated['incoterm'],
                'work_location' => $validated['work_location'],
                'delivery_location' => $validated['delivery_location'],
                'term_of_payment' => $validated['term_of_payment'],
                'resume' => $validated['resume'],
                'legal_note' => $validated['legal_note'],
                'validation_required_by' => $validated['validation_required_by'],
                'investment' => $validated['investment'] ?? 'Tersedia/Tidak Tersedia',
                'manpower_provision' => $validated['manpower_provision'] ?? 'Tersedia/Tidak Tersedia',
                'sanction' => $validated['sanction'] ?? 'Tersedia/Tidak Tersedia',
                'penalty' => $validated['penalty'] ?? 'Tersedia/Tidak Tersedia',
                'insurance' => $validated['insurance'] ?? 'Tersedia/Tidak Tersedia',
                'sla' => $validated['sla'] ?? 'Tersedia/Tidak Tersedia',
                'version' => (!empty($flr) && !empty($flr->version) && is_numeric($flr->version))
                    ? number_format(((float) $flr->version) + 0.1, 1, '.', '')
                    : '1.0',
            ]);

            /*UPDATE REQUEST DOCUMENT*/

            $requestDocument->update([
                'status_id' => 6,
                'stage_id' => 6,
                'substage_id' => 4,
            ]);

            /*INSERT HISTORY*/

            TspRequestDocumentHistory::create([

                'request_document_id' => $requestDocument->id,
                'stage_id' => $requestDocumentExisting->stage_id,
                'substage_id' => $requestDocumentExisting->substage_id ?? null,
                'status_id' => $requestDocument->status_id,
                'action' => TspAction::FLR_REVISION,
                'action_by' => Auth::id(),
                'assigned_to' => $requestDocument->requester_id,
                'created_by' => Auth::id(),
                'created_at' => now(),

            ]);

            /*UPDATE COMMITTEE VERIFICATION STATUS*/
            TspRequestDocumentCommittees::where(
                'request_document_id',
                $requestDocument->id
            )->update([
                'verification_flr_status' => false,
            ]);


            /* SEND EMAIL NOTIFICATION TO USER */
            $detail_email = array(
                'title' => $requestDocument->title,
                'subject' => 'Request Document Form Legal Review Revised',
                'message' => 'Email Pemberitahuan, Form Legal Review telah direvisi dan siap untuk direview',

            );

            $user = User::find($requestDocument->requester_id);

            // Mail::to($user->email_sf)->send(new \App\Mail\TSP\RequestDocumentNotification($detail_email));
            addNotification($user->id, 'tsp.request-document.tracking', 'Form Legal Review Revised', $requestDocument->id);

            Alert::success('Data Saved Successfully', 'Success Message');
            $db->commit();
            return redirect()
                ->route('tsp.request-document.tracking', $requestDocument->id)
                ->with(
                    'success',
                    'Form Legal Review berhasil direvisi.'
                );
        } catch (ValidationException $e) {
            $db->rollBack();
            return back()
                ->withErrors($e->errors())
                ->withInput();
        } catch (\Throwable $e) {
            $db->rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Form Legal Review gagal direvisi.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /** Show the verify confirmation modal for the specified request document by user.
     * @param int $id
     * @return \Illuminate\View\View
     */
    public function verifyFLRConfirmation($id)
    {
        $requestDocument = TspRequestDocument::findOrFail($id);

        return view(
            'tsp.request-document.modal.flr.verify-by-user',
            compact('requestDocument')
        );
    }

    /** Verify FLR by User
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function verifyFLRByUser($id)
    {
        $db = DB::connection('legatra');
        try {

            $db->beginTransaction();

            $requestDocument = TspRequestDocument::findOrFail($id);
            $requestDocumentExisting = TspRequestDocument::findOrFail($id);

            /*UPDATE REQUEST DOCUMENT*/

            $requestDocument->update([

                'status_id' => 8,
                'stage_id' => 6,
                'substage_id' => 5,
            ]);

            /*CARI COMMITTEE YANG BELUM VERIFIKASI*/
            $committee = TspRequestDocumentCommittees::where('request_document_id', $requestDocument->id)
                ->where('deleted_at', null)
                ->where('verification_flr_status', false)
                ->first();

            /*INSERT HISTORY*/
            TspRequestDocumentHistory::create([

                'request_document_id' => $requestDocument->id,
                'stage_id' => $requestDocumentExisting->stage_id,
                'substage_id' => $requestDocumentExisting->substage_id ?? null,
                'status_id' => $requestDocument->status_id,
                'action' => TspAction::FLR_VERIFIED_USER,
                'action_by' => Auth::id(),
                'assigned_to' => $committee->committee_id,
                'created_by' => Auth::id(),
                'created_at' => now(),

            ]);

            /* SEND EMAIL NOTIFICATION TO PIC */
            $detail_email = array(
                'title' => $requestDocument->title,
                'subject' => 'Form Legal Review Verified by User',
                'message' => 'Email Pemberitahuan, form legal review telah diverifikasi oleh user dan saat ini sudah siap untuk diverifikasi oleh committee terkait.',
            );

            $committee = User::find($committee->committee_id);

            // Mail::to($committee->email_sf)->send(new \App\Mail\TSP\RequestDocumentNotification($detail_email));
            addNotification($committee->id, 'tsp.request-document.tracking', 'Form Legal Review Waiting for Verification', $requestDocument->id);

            $db->commit();

            return response()->json([

                'success' => true,

                'message' =>
                'Form Legal Review berhasil diverifikasi oleh user.',

            ]);
        } catch (ValidationException $e) {

            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {

            $db->rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Gagal memverifikasi Form Legal Review.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /** Show the request to revision modal for the specified request document by committee.
     * @param int $id
     * @return \Illuminate\View\View
     */
    public function showRequestToRevisionFLRByCommittee($id)
    {
        $requestDocument = TspRequestDocument::findOrFail($id);

        return view(
            'tsp.request-document.modal.flr.form-request-to-revision-by-committee',
            compact('requestDocument')
        );
    }

    /** Request to Revision FLR by Committee
     * @param \Illuminate\Http\Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function requestToRevisionFLRByCommittee(Request $request, $id)
    {
        $db = DB::connection('legatra');
        try {
            $validated = $request->validate([
                'remark' => ['required', 'string'],
                'attachment' => ['required', 'file', 'mimes:pdf', 'max:10240'],
            ]);

            $db->beginTransaction();

            $requestDocument = TspRequestDocument::findOrFail($id);
            $requestDocumentExisting = TspRequestDocument::findOrFail($id);

            /*UPDATE REQUEST DOCUMENT*/

            $requestDocument->update([
                'status_id' => 12,
                'stage_id' => 6,
                'substage_id' => 6,
            ]);

            /*INSERT HISTORY*/

            $history = TspRequestDocumentHistory::create([
                'request_document_id' => $requestDocument->id,
                'stage_id' => $requestDocumentExisting->stage_id,
                'substage_id' => $requestDocumentExisting->substage_id ?? null,
                'status_id' => $requestDocument->status_id,
                'action' => TspAction::FLR_REQUEST_REVISION_COMMITTEE,
                'action_by' => Auth::id(),
                'assigned_to' => getAdminLegalTSP()->first()->id ?? null,
            ]);

            /*INSERT REMARKS REQUEST TO REVISION*/
            $feedback = TspRequestDocumentFeedback::create([
                'request_document_id' => $requestDocument->id,
                'history_id' => $history->id,
                'stage_id' => $requestDocument->stage_id,
                'substage_id' => $requestDocument->substage_id ?? null,
                'remark' => $validated['remark'],
            ]);

            /*INSERT ATTACHMENT REQUEST TO REVISION */
            if ($request->hasFile('attachment')) {
                $file = $request->file('attachment');
                $name = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
                $fileName = $name . '-' . time() . '.' . $file->getClientOriginalExtension();
                $file->move(public_path('upload/request_document'), $fileName);
                $filePath = 'upload/request_document/' . $fileName;

                TspRequestDocumentFeedbackFile::create([
                    'request_document_feedback_id' => $feedback->id,
                    'name' => $fileName,
                    'file_path' => $filePath,
                ]);
            }

            /*UPDATE COMMITTEE VERIFICATION STATUS*/
            TspRequestDocumentCommittees::where(
                'request_document_id',
                $requestDocument->id
            )->update([
                'verification_flr_status' => false,
            ]);

            /* SEND EMAIL NOTIFICATION TO ADMIN */
            $data_email = array(
                'title' => $requestDocument->title,
                'remark' => $validated['remark'],
                'subject' => 'Form Legal Review Need Revision',
                'message' => 'Email Pemberitahuan, ada form legal review yang perlu direvisi',
            );

            // Mail::to(getAdminLegalTSP()->first()->email_sf ?? null)->send(new \App\Mail\TSP\RequestDocumentNotification($data_email));
            addNotification(getAdminLegalTSP()->first()->id ?? null, 'tsp.request-document.tracking', 'Form Legal Review Need Revision', $requestDocument->id);

            // Alert::success('Data Saved Successfully', 'Success Message');
            $db->commit();
            return response()->json([

                'success' => true,

                'message' => 'Request to Revision berhasil disubmit.',

            ]);
        } catch (ValidationException $e) {

            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {

            $db->rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Request to Revision gagal disubmit.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /** Show the verify confirmation modal for the specified request document by committee.
     * @param int $id
     * @return \Illuminate\View\View
     */
    public function verifyFLRConfirmationCommittee($id)
    {
        $requestDocument = TspRequestDocument::findOrFail($id);

        return view(
            'tsp.request-document.modal.flr.verify-by-committee',
            compact('requestDocument')
        );
    }

    /** Verify FLR by Committee
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function verifyFLRByCommittee($id)
    {
        $db = DB::connection('legatra');

        try {

            $db->beginTransaction();


            /*GET REQUEST DOCUMENT*/
            $requestDocument = TspRequestDocument::findOrFail($id);
            $requestDocumentExisting = TspRequestDocument::findOrFail($id);

            /*CARI COMMITTEE YANG SEDANG LOGIN */
            $currentCommittee = TspRequestDocumentCommittees::where(
                'request_document_id',
                $requestDocument->id
            )
                ->where('committee_id', Auth::id())
                ->where('verification_flr_status', false)
                ->whereNull('deleted_at')
                ->first();


            /*VALIDASI COMMITTEE*/
            if (!$currentCommittee) {

                throw new \Exception(
                    'Anda bukan committee yang sedang mendapatkan giliran untuk melakukan verifikasi.'
                );
            }


            /*UPDATE STATUS VERIFIKASI COMMITTEE SAAT INI*/
            $currentCommittee->update([
                'verification_flr_status' => true,

            ]);


            /*CEK COMMITTEE YANG MASIH BELUM VERIFIKASI*/
            $nextCommittee = TspRequestDocumentCommittees::where(
                'request_document_id',
                $requestDocument->id
            )
                ->where('verification_flr_status', false)
                ->whereNull('deleted_at')
                ->orderBy('sequence', 'asc')
                ->first();


            /*JIKA MASIH ADA COMMITTEE BERIKUTNYA*/
            if ($nextCommittee) {

                /*UPDATE REQUEST DOCUMENT*/
                $requestDocument->update([

                    'status_id' => 8,

                    'stage_id' => 6,

                    'substage_id' => 5,

                ]);


                /*INSERT HISTORY*/
                TspRequestDocumentHistory::create([

                    'request_document_id' => $requestDocument->id,

                    'stage_id' => $requestDocumentExisting->stage_id,

                    'substage_id' => $requestDocumentExisting->substage_id,

                    'status_id' => $requestDocument->status_id,

                    'action' => TspAction::FLR_VERIFIED_COMMITTEE,

                    'action_by' => Auth::id(),

                    'assigned_to' => $nextCommittee->committee_id,

                    'created_by' => Auth::id(),

                    'created_at' => now(),

                ]);


                /*GET NEXT COMMITTEE USER*/

                $nextCommitteeUser = User::find(
                    $nextCommittee->committee_id
                );


                /*SEND EMAIL TO NEXT COMMITTEE*/

                if (
                    $nextCommitteeUser &&
                    $nextCommitteeUser->email_sf
                ) {

                    $detail_email = [

                        'title' => $requestDocument->title,

                        'subject' => 'Form Legal Review Menunggu Verifikasi',

                        'message' =>
                        'Form Legal Review telah diverifikasi oleh committee sebelumnya dan saat ini menunggu verifikasi Anda.',

                    ];


                    // Mail::to($nextCommitteeUser->email_sf)->send(new \App\Mail\TSP\RequestDocumentNotification($detail_email));
                    addNotification($nextCommitteeUser->id, 'tsp.request-document.tracking', 'Form Legal Review Waiting for Verification', $requestDocument->id);
                }


                $db->commit();


                return response()->json([

                    'success' => true,

                    'message' =>
                    'Verifikasi berhasil. Request Document telah diteruskan ke committee berikutnya.',

                ]);
            } else {

                /* JIKA SEMUA COMMITTEE SUDAH VERIFIKASI 
                UPDATE REQUEST DOCUMENT*/

                $requestDocument->update([
                    'status_id' => 14,
                    'stage_id' => 7,
                    'substage_id' => null,

                ]);


                /*INSERT HISTORY*/

                TspRequestDocumentHistory::create([

                    'request_document_id' => $requestDocument->id,

                    'stage_id' => $requestDocumentExisting->stage_id,

                    'substage_id' => $requestDocumentExisting->substage_id ?? null,

                    'status_id' => $requestDocument->status_id,

                    'action' => TspAction::FLR_VERIFIED_COMMITTEE,

                    'action_by' => Auth::id(),

                    'assigned_to' => getAdminLegalTSP()->first()->id ?? null,

                    'created_by' => Auth::id(),

                    'created_at' => now(),

                ]);

                /* GET ADMIN LEGAL */
                $adminLegal = getAdminLegalTSP()->first();


                /* EMAIL DETAIL */
                $detail_email = [

                    'title' => $requestDocument->title,
                    'subject' => 'Form Legal Review Verified by Committee',
                    'message' => 'Seluruh Committee telah melakukan verifikasi. Form Legal Review telah selesai diverifikasi oleh Committee dan akan dilanjutkan ke proses Under Review BOD.',

                ];

                /* SEND EMAIL TO ADMIN LEGAL */

                if ($adminLegal && $adminLegal->email_sf) {
                    // Mail::to($adminLegal->email_sf)->send(new \App\Mail\TSP\RequestDocumentNotification($detail_email));
                    addNotification($adminLegal->id, 'tsp.request-document.tracking', 'Form Legal Review Verified by Committee', $requestDocument->id);
                }

                $db->commit();

                return response()->json([

                    'success' => true,
                    'message' =>
                    'Semua Committee telah melakukan verifikasi. Form Legal Review akan dilanjutkan ke tahap Under Review BOD.',

                ]);
            }
        } catch (ValidationException $e) {

            if ($db->transactionLevel() > 0) {
                $db->rollBack();
            }

            return response()->json([

                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),

            ], 422);
        } catch (\Throwable $e) {

            if ($db->transactionLevel() > 0) {
                $db->rollBack();
            }

            return response()->json([

                'success' => false,
                'message' =>
                'Gagal memverifikasi Request Document.',

                'error' => $e->getMessage(),

            ], 500);
        }
    }

    /** Show the upload final document modal for the specified request document.
     * @param int $id
     * @return \Illuminate\View\View
     */
    public function showUploadFileBodSigned($id)
    {
        $requestDocument = TspRequestDocument::findOrFail($id);

        return view(
            'tsp.request-document.modal.form-upload-file-bod-signed',
            compact('requestDocument')
        );
    }

    /** Upload final document for the specified request document.
     * @param \Illuminate\Http\Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function uploadFileBodSigned(Request $request, $id)
    {
        $db = DB::connection('legatra');
        try {
            $validated = $request->validate([
                'attachment' => ['required', 'file', 'mimes:pdf', 'max:10240'],
            ]);

            $db->beginTransaction();

            $requestDocument = TspRequestDocument::findOrFail($id);
            $requestDocumentExisting = TspRequestDocument::findOrFail($id);

            /*UPDATE REQUEST DOCUMENT*/

            $requestDocument->update([
                'status_id' => 15,
                'stage_id' => 8,
                'substage_id' => null,
                'sign_status' => $requestDocument->sign_status === 'Fully Signed'
                    ? 'Fully Signed'
                    : 'Partial Signed',
            ]);

            /*INSERT HISTORY*/

            TspRequestDocumentHistory::create([
                'request_document_id' => $requestDocument->id,
                'stage_id' => $requestDocumentExisting->stage_id,
                'substage_id' => $requestDocumentExisting->substage_id ?? null,
                'status_id' => $requestDocument->status_id,
                'action' => TspAction::UPLOAD_BOD_SIGNED_DOCUMENT,
                'action_by' => Auth::id(),
                'assigned_to' => $requestDocument->requester_id,
                'created_by' => Auth::id(),
            ]);

            /*INSERT FILE*/
            if ($request->hasFile('attachment')) {

                $file = $validated['attachment'];

                $name = pathinfo(
                    $file->getClientOriginalName(),
                    PATHINFO_FILENAME
                );

                $fileName = $name
                    . '-'
                    . time()
                    . '.'
                    . $file->getClientOriginalExtension();

                $file->move(
                    public_path('upload/request_document'),
                    $fileName
                );

                $filePath = 'upload/request_document/' . $fileName;

                TspRequestDocumentFile::create([
                    'request_document_id' => $requestDocument->id,

                    'name' => $fileName,

                    'document_type' => 'Signed BOD',

                    'file_path' => $filePath,
                    'created_by' => Auth::id(),
                ]);
            }

            $data_email = array(
                'title' => $requestDocument->title,
                'subject' => 'Signed BOD Document Uploaded',
                'message' => 'Email Pemberitahuan, Signed BOD Document telah diunggah dan siap untuk diproses lebih lanjut.',
            );

            $user = User::find($requestDocument->requester_id);

            // Mail::to($user->email_sf ?? null)->send(new \App\Mail\TSP\RequestDocumentNotification($data_email));
            addNotification($user->id ?? null, 'tsp.request-document.tracking', 'Signed BOD Document Uploaded', $requestDocument->id);

            // Alert::success('Data Saved Successfully', 'Success Message');
            $db->commit();
            return response()->json([

                'success' => true,
                'message' => 'Signed BOD Document berhasil diunggah.',

            ]);
        } catch (ValidationException $e) {

            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {

            $db->rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Signed BOD Document gagal disubmit.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /** Show the upload final document modal for the specified request document.
     * @param int $id
     * @return \Illuminate\View\View
     */
    public function showUploadFileCustomerSigned($id)
    {
        $requestDocument = TspRequestDocument::findOrFail($id);

        return view(
            'tsp.request-document.modal.form-upload-file-customer-signed',
            compact('requestDocument')
        );
    }

    /** Upload final document for the specified request document.
     * @param \Illuminate\Http\Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function uploadFileCustomerSigned(Request $request, $id)
    {
        $db = DB::connection('legatra');
        try {
            $validated = $request->validate([
                'attachment' => ['required', 'file', 'mimes:pdf', 'max:10240'],
            ]);

            $db->beginTransaction();

            $requestDocument = TspRequestDocument::findOrFail($id);
            $requestDocumentExisting = TspRequestDocument::findOrFail($id);

            /*UPDATE REQUEST DOCUMENT*/

            $requestDocument->update([
                'status_id' => 16,
                'stage_id' => 9,
                'substage_id' => null,
                'sign_status' => "Fully Signed",
            ]);

            /*INSERT HISTORY*/

            TspRequestDocumentHistory::create([
                'request_document_id' => $requestDocument->id,
                'stage_id' => $requestDocumentExisting->stage_id,
                'substage_id' => $requestDocumentExisting->substage_id ?? null,
                'status_id' => $requestDocument->status_id,
                'action' => TspAction::UPLOAD_CUSTOMER_SIGNED_DOCUMENT,
                'action_by' => Auth::id(),
                'created_by' => Auth::id(),
            ]);

            /*INSERT FILE*/
            if ($request->hasFile('attachment')) {

                $file = $validated['attachment'];

                $name = pathinfo(
                    $file->getClientOriginalName(),
                    PATHINFO_FILENAME
                );

                $fileName = $name
                    . '-'
                    . time()
                    . '.'
                    . $file->getClientOriginalExtension();

                $file->move(
                    public_path('upload/request_document'),
                    $fileName
                );

                $filePath = 'upload/request_document/' . $fileName;

                TspRequestDocumentFile::create([
                    'request_document_id' => $requestDocument->id,

                    'name' => $fileName,

                    'document_type' => 'Signed Customer',

                    'file_path' => $filePath,
                    'created_by' => Auth::id(),
                ]);
            }

            $db->commit();
            return response()->json([

                'success' => true,
                'message' => 'Signed Customer Document berhasil diunggah.',

            ]);
        } catch (ValidationException $e) {

            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {

            $db->rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Signed Customer Document gagal disubmit.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }


    /** Show the verify confirmation modal for the specified request document by committee.
     * @param int $id
     * @return \Illuminate\View\View
     */
    public function showConfirmDocumentForFiling($id)
    {
        $requestDocument = TspRequestDocument::findOrFail($id);

        return view(
            'tsp.request-document.modal.confirmation-for-filing',
            compact('requestDocument')
        );
    }


    /** Confirm document for filing for the specified request document.
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function confirmDocumentForFiling($id)
    {
        $db = DB::connection('legatra');

        try {

            $db->beginTransaction();


            /*GET REQUEST DOCUMENT*/
            $requestDocument = TspRequestDocument::findOrFail($id);
            $requestDocumentExisting = TspRequestDocument::findOrFail($id);

            /*UPDATE REQUEST DOCUMENT*/

            $requestDocument->update([
                'status_id' => 17,
                'stage_id' => 10,
                'substage_id' => null,
            ]);


            /*INSERT HISTORY*/
            TspRequestDocumentHistory::create([

                'request_document_id' => $requestDocument->id,
                'stage_id' => $requestDocumentExisting->stage_id,
                'substage_id' => $requestDocumentExisting->substage_id ?? null,
                'status_id' => $requestDocument->status_id,
                'action' => TspAction::CONFIRM_DOCUMENT_FILING,
                'action_by' => Auth::id(),
                'assigned_to' => getAdminLegalTSP()->first()->id ?? null,
                'created_by' => Auth::id(),

            ]);


            $detail_email = [

                'title' => $requestDocument->title,
                'subject' => 'Request Document Confirmed for Filing',
                'message' => 'Email Pemberitahuan, Request Document telah dikonfirmasi untuk filing dan siap untuk diproses lebih lanjut.',

            ];


            // Mail::to(getAdminLegalTSP()->first()->email_sf ?? null)->send(new \App\Mail\TSP\RequestDocumentNotification($detail_email));
            addNotification(getAdminLegalTSP()->first()->id ?? null, 'tsp.request-document.tracking', 'Request Document Confirmed for Filing', $requestDocument->id);

            $db->commit();


            return response()->json([

                'success' => true,

                'message' => 'Request Document berhasil dikonfirmasi untuk filing.',

            ]);
        } catch (ValidationException $e) {

            if ($db->transactionLevel() > 0) {
                $db->rollBack();
            }

            return response()->json([

                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),

            ], 422);
        } catch (\Throwable $e) {

            if ($db->transactionLevel() > 0) {
                $db->rollBack();
            }

            return response()->json([

                'success' => false,
                'message' =>
                'Gagal mengonfirmasi Request Document untuk filing.',

                'error' => $e->getMessage(),

            ], 500);
        }
    }

    /** Show the upload final document modal for the specified request document.
     * @param int $id
     * @return \Illuminate\View\View
     */
    public function showDocumentFiling($id)
    {
        $requestDocument = TspRequestDocument::findOrFail($id);

        return view(
            'tsp.request-document.modal.form-document-filing',
            compact('requestDocument')
        );
    }


    /** Document Filing for the specified request document.
     * @param \Illuminate\Http\Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function documentFiling(Request $request, $id)
    {
        $db = DB::connection('legatra');
        try {
            $validated = $request->validate([
                'attachment' => ['required', 'file', 'mimes:pdf', 'max:10240'],
            ]);

            $db->beginTransaction();

            $requestDocument = TspRequestDocument::findOrFail($id);
            $requestDocumentExisting = TspRequestDocument::findOrFail($id);

            /*UPDATE REQUEST DOCUMENT*/

            $requestDocument->update([
                'status_id' => 18,
                'stage_id' => 11,
                'substage_id' => null,
            ]);

            /*INSERT HISTORY*/

            TspRequestDocumentHistory::create([
                'request_document_id' => $requestDocument->id,
                'stage_id' => $requestDocumentExisting->stage_id,
                'substage_id' => $requestDocumentExisting->substage_id ?? null,
                'status_id' => $requestDocument->status_id,
                'action' => TspAction::DOCUMENT_FILING,
                'action_by' => Auth::id(),
                'created_by' => Auth::id(),
            ]);

            /*INSERT FILE*/
            if ($request->hasFile('attachment')) {

                $file = $validated['attachment'];

                $name = pathinfo(
                    $file->getClientOriginalName(),
                    PATHINFO_FILENAME
                );

                $fileName = $name
                    . '-'
                    . time()
                    . '.'
                    . $file->getClientOriginalExtension();

                $file->move(
                    public_path('upload/request_document'),
                    $fileName
                );

                $filePath = 'upload/request_document/' . $fileName;

                TspRequestDocumentFile::create([
                    'request_document_id' => $requestDocument->id,

                    'name' => $fileName,

                    'document_type' => 'Contract Clauses',

                    'file_path' => $filePath,
                    'created_by' => Auth::id(),
                ]);
            }

            // Document
            $flr = TspFormLegalReview::where('request_document_id', $requestDocument->id)->first();
            $document = TspDocument::create([
                'document_number' => $requestDocument->document_number,
                'title' => $requestDocument->title,
                'contract_type' => $requestDocument->contract_type,
                'requester_id' => $requestDocument->requester_id,
                'potential_amount' => $requestDocument->potential_amount,
                'sign_status' => $requestDocument->sign_status,
                'is_project' => $requestDocument->is_project,
                'sow' => $requestDocument->sow,
                'transaction_procedure' => $requestDocument->transaction_procedure,
                'kpi' => $requestDocument->kpi,
                'site' => $requestDocument->site,

                'date' => $flr->date,
                'department_id' => $flr->department_id,
                'document_objective' => $flr->document_objective,
                'start_date' => $flr->start_date,
                'end_date' => $flr->end_date,
                'incoterm' => $flr->incoterm,
                'work_location' => $flr->work_location,
                'delivery_location' => $flr->delivery_location,
                'term_of_payment' => $flr->term_of_payment,
                'resume' => $flr->resume,
                'legal_note' => $flr->legal_note,
                'validation_required_by' => $flr->validation_required_by,
                'investment' => $flr->investment,
                'manpower_provision' => $flr->manpower_provision,
                'sanction' => $flr->sanction,
                'penalty' => $flr->penalty,
                'insurance' => $flr->insurance,
                'sla' => $flr->sla,
                'version' => $flr->version,
                'created_at' => now(),
                'created_by' => Auth::id(),
            ]);
            TspDocumentRequestDocument::create([
                'document_id' => $document->id,
                'request_document_id' => $requestDocument->id,
                'created_at' => now(),
                'created_by' => Auth::id(),
            ]);

            // Document PIC
            $requestDocumentPics = TspRequestDocumentPic::where('request_document_id', $requestDocument->id)->get();
            $pics = array_map(function ($pic) use ($document) {
                return [
                    'document_id' => $document->id,
                    'name' => $pic->name,
                    'position' => $pic->position,
                    'email' => $pic->email,
                    'phone' => $pic->phone,
                    'created_at' => now(),
                    'created_by' => Auth::id(),
                ];
            }, $requestDocumentPics->all());
            TspDocumentPic::insert($pics);

            // Document Customer and Customer PIC
            $requestDocumentCustomers = TspRequestDocumentCustomer::where('request_document_id', $requestDocument->id)->get();
            foreach ($requestDocumentCustomers as $requestDocumentCustomer) {
                $documentCustomer = TspDocumentCustomer::create([
                    'document_id' => $document->id,
                    'name' => $requestDocumentCustomer->name,
                    'nib' => $requestDocumentCustomer->nib,
                    'npwp' => $requestDocumentCustomer->npwp,
                    'address' => $requestDocumentCustomer->address,
                    'postal_code' => $requestDocumentCustomer->postal_code,
                    'customer_group' => $requestDocumentCustomer->customer_group,
                    'email' => $requestDocumentCustomer->email,
                    'created_at' => now(),
                    'created_by' => Auth::id(),
                ]);
                $customerPic = $requestDocumentCustomer->customerPics->toArray();
                foreach ($customerPic as $pic) {
                    TspDocumentCustomerPic::create([
                        'document_customer_id' => $documentCustomer->id,
                        'name' => $pic['name'],
                        'position' => $pic['position'],
                        'email' => $pic['email'],
                        'phone' => $pic['phone'],
                        'created_at' => now(),
                        'created_by' => Auth::id(),
                    ]);
                }
            }

            // Document File
            $requestDocumentFiles = TspRequestDocumentFile::where('request_document_id', $requestDocument->id)->get();
            $files = [];
            foreach ($requestDocumentFiles as $requestDocumentFile) {
                $files[] = [
                    'document_id' => $document->id,
                    'name' => $requestDocumentFile->name,
                    'document_type' => $requestDocumentFile->document_type,
                    'file_path' => $requestDocumentFile->file_path,
                    'created_at' => now(),
                    'created_by' => Auth::id(),
                ];
            }
            TspDocumentFile::insert($files);

            // Document Committee
            $requestDocumentCommittees = TspRequestDocumentCommittees::where('request_document_id', $requestDocument->id)->get();
            $committees = [];
            foreach ($requestDocumentCommittees as $requestDocumentCommittee) {
                $committees[] = [
                    'document_id' => $document->id,
                    'sequence' => $requestDocumentCommittee->sequence,
                    'committee_id' => $requestDocumentCommittee->committee_id,
                    'verification_ld_status' => $requestDocumentCommittee->verification_ld_status,
                    'verification_flr_status' => $requestDocumentCommittee->verification_flr_status,
                    'created_at' => now(),
                    'created_by' => Auth::id(),
                ];
            }
            TspDocumentCommittee::insert($committees);

            $db->commit();
            return response()->json([

                'success' => true,
                'message' => 'Signed Customer Document berhasil diunggah.',

            ]);
        } catch (ValidationException $e) {

            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {

            $db->rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Signed Customer Document gagal disubmit.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /** Generate PDF for the form legal review of the specified request document.
     * @param int $id
     * @return \Illuminate\Http\Response
     */
    public function generatePdfFormLegalReview($id)
    {
        $flr = TspFormLegalReview::leftJoin('satria_legatra.tsp_request_documents', 'satria_legatra.tsp_form_legal_reviews.request_document_id', '=', 'satria_legatra.tsp_request_documents.id')
            ->leftJoin('satria_legatra.tsp_request_document_pics', 'satria_legatra.tsp_form_legal_reviews.request_document_id', '=', 'satria_legatra.tsp_request_document_pics.request_document_id')
            ->leftJoin('satria_legatra.tsp_request_document_customers', 'satria_legatra.tsp_form_legal_reviews.request_document_id', '=', 'satria_legatra.tsp_request_document_customers.request_document_id')
            ->leftJoin('satria.mst_dept', 'satria.mst_dept.id', '=', 'satria_legatra.tsp_form_legal_reviews.department_id')
            ->select(
                'satria_legatra.tsp_form_legal_reviews.*',
                'satria_legatra.tsp_request_documents.title as title',
                'satria_legatra.tsp_request_documents.document_number as document_number',
                'satria_legatra.tsp_request_document_pics.name as pic_name',
                'satria_legatra.tsp_request_document_customers.name as customer_name',
                'satria.mst_dept.nama as department',
            )
            ->where('satria_legatra.tsp_form_legal_reviews.request_document_id', $id)->firstOrFail();

        $committees = TspRequestDocumentCommittees::leftJoin(
            'satria.users as user',
            'tsp_request_document_committees.committee_id',
            '=',
            'user.id'
        )
            ->leftJoin('satria.ms_emp_list as emp', 'user.personal_number', '=', 'emp.personal_number')
            ->leftJoin('departments as dept', 'user.dept', '=', 'dept.dept_id')
            ->select(
                'tsp_request_document_committees.id',
                'tsp_request_document_committees.committee_id',
                'tsp_request_document_committees.sequence',
                'user.name as committee_name',
                'emp.department as committee_department',
                'emp.Division as committee_division',
                'emp.tittle as committee_title',
                'emp.job_title as committee_job_title',
                'dept.short_name as committee_dept_short_name',
            )
            ->where(
                'tsp_request_document_committees.request_document_id',
                $id
            )
            ->whereNull(
                'tsp_request_document_committees.deleted_at'
            )
            ->orderBy(
                'tsp_request_document_committees.sequence'
            )
            ->get();

        // dd($committees);



        $data = ['flr' => $flr, 'committees' => $committees];
        $config = [
            'margin_top' => 15,
            'margin_bottom' => 50,
            'margin_left' => 15,
            'margin_right' => 15,

            'instanceConfigurator' => function ($mpdf) {

                $mpdf->SetWatermarkImage(
                    public_path('assets/images/tsp-logo.png'),
                    0.20,              // opacity
                    [90, 40],          // width, height (mm)
                    'P'                 // posisi
                );

                $mpdf->showWatermarkImage = true;
                $mpdf->watermarkImgBehind = true;
            }
        ];



        $pdf = PDF::loadView(
            'tsp.pdf.form-legal-review',
            $data,
            [],
            $config
        );

        return $pdf->stream('Form_Legal_Review.pdf');
    }

    public function slaNotification()
    {
        try {

            Log::info('=== SLA NOTIFICATION START ===', [
                'time' => Carbon::now()->format('Y-m-d H:i:s')
            ]);

            $now = Carbon::now();

            $requestDocuments = TspRequestDocument::with([
                'stage',
                'histories'
            ])
                ->whereNotNull('stage_id')
                ->whereNotIn('status_id', [1, 3, 4])
                ->where('stage_id', '!=', 11)
                ->get();

            // dd($requestDocuments);

            $totalSent = 0;

            foreach ($requestDocuments as $requestDocument) {

                /*Ambil assignment terakhir berdasarkan stage yang sedang berjalan*/
                $assignment = $requestDocument->histories
                    ->where('stage_id', $requestDocument->stage_id)
                    ->sortByDesc('created_at')
                    ->first();

                if (!$assignment) {
                    continue;
                }

                /*Waktu assignment*/
                $assignmentTime = Carbon::parse($assignment->created_at);

                /*Selisih waktu sekarang dengan waktu assignment*/
                $diffHours = $assignmentTime->diffInHours($now);
                // dd($diffHours);

                /*SLA stage*/
                $slaHours = (int) ($requestDocument->stage->sla_hours ?? 0);

                if ($slaHours <= 0) {
                    continue;
                }

                /*Belum melewati SLA*/
                if ($diffHours < $slaHours) {
                    continue;
                }

                /*Berapa jam sudah melewati SLA*/
                $overdueHours = $diffHours - $slaHours;

                /*Notification setiap 24 jam*/
                if ($overdueHours % 24 !== 0) {
                    continue;
                }

                /*User yang sedang di-assign*/
                $assignedUserId = $assignment->assigned_to;

                if (!$assignedUserId) {
                    continue;
                }

                $user = User::find($assignedUserId);

                if (!$user) {
                    continue;
                }

                // dd($requestDocument);

                /*Cek apakah hari ini sudah pernah dikirim notification untuk request document tersebut.*/
                // $notificationExists = Notification::where('user_id', $user->id)
                //     ->where('id_feature', $requestDocument->id)
                //     ->where('feature', 'SLA Request Document')
                //     ->whereDate('created_at', $now->toDateString())
                //     ->exists();

                // if ($notificationExists) {
                //     continue;
                // }

                /*IN APP NOTIFICATION*/

                addNotification($user->id, 'tsp.request-document.tracking', 'SLA Request Document', $requestDocument->id);


                /*EMAIL*/

                if ($user->email_sf) {

                    $detail_email = [
                        'title' => $requestDocument->title,
                        'subject' => 'SLA Request Document Notification',
                        'message' =>
                        'Email Pemberitahuan, Request Document telah melewati SLA dan perlu segera ditindaklanjuti.',
                    ];

                    // Mail::to($user->email_sf)->send(new \App\Mail\TSP\RequestDocumentNotification($detail_email));
                }

                $totalSent++;
            }

            Log::info('=== SLA NOTIFICATION END ===', [
                'time' => Carbon::now()->format('Y-m-d H:i:s'),
                'total_sent' => $totalSent
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Notification SLA berhasil diproses.',
                'total_sent' => $totalSent,
            ]);
        } catch (\Exception $e) {

            Log::error('SLA Notification Error', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            // dd($e->getMessage());


            $this->ErrorLog($e);
            $this->ErrorLogLegatra($e);

            return response()->json([
                'success' => false,
                'message' => 'Gagal memproses notification SLA.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function expirationNotification()
    {
        try {

            Log::info('=== EXPIRATION NOTIFICATION START ===', [
                'time' => Carbon::now()->format('Y-m-d H:i:s')
            ]);

            $today = Carbon::today();

            /*Request document yang sudah aktif*/
            $requestDocuments = TspRequestDocument::with([
                'customer',
                'formLegalReview'
            ])
                ->where('stage_id', 11)
                ->get();
            // dd($requestDocuments);

            $totalSent = 0;

            foreach ($requestDocuments as $requestDocument) {

                /*Tanggal kontrak berakhir*/
                $endDate = Carbon::parse(
                    $requestDocument->formLegalReview->date
                )->startOfDay();

                /*Sisa hari kontrak*/
                $remainingDays = $today->diffInDays($endDate, false);

                /*Hanya mulai H-60*/
                if (
                    $remainingDays > 60 ||
                    $remainingDays < 0
                ) {
                    continue;
                }

                /*Notification:
                    * H-60
                    * H-53
                    * H-46
                    * H-39
                */
                if (
                    $remainingDays !== 60 &&
                    (60 - $remainingDays) % 7 !== 0
                ) {
                    continue;
                }


                $customer = $requestDocument->customer;

                if (!$customer) {
                    continue;
                }

                /*Email customer*/
                $customerEmail = $customer->email ?? null;

                /*User customer untuk in-app notification*/
                //customer tidak mempunyai user_id, jadi tidak bisa dikirim in-app notification

                // $customerUserId = $customer->user_id ?? null;

                /*IN APP NOTIFICATION*/

                // if ($customerUserId) {

                //     $notificationExists = Notification::where(
                //         'user_id',
                //         $customerUserId
                //     )
                //     ->where(
                //         'id_feature',
                //         $requestDocument->id
                //     )
                //     ->where(
                //         'feature',
                //         'Contract Expiration'
                //     )
                //     ->whereDate(
                //         'created_at',
                //         $today->toDateString()
                //     )
                //     ->exists();

                //     if (!$notificationExists) {

                //         addNotification(
                //             $customerUserId,
                //             route(
                //                 'tsp.request-document.tracking',
                //                 $requestDocument->id
                //             ),
                //             'Contract Expiration',
                //             $requestDocument->id
                //         );
                //     }
                // }

                /*EMAIL*/

                if ($customerEmail) {

                    $detail_email = [
                        'title' => $requestDocument->title,
                        'subject' => 'Contract Expiration Notification',
                        'message' => 'Email Pemberitahuan, Kontrak akan berakhir dalam ' . $remainingDays . ' hari dan perlu segera ditindaklanjuti.',
                    ];

                    // Mail::to($customerEmail)->send(new \App\Mail\TSP\RequestDocumentNotification($detail_email));
                }

                $totalSent++;
            }

            Log::info('=== EXPIRATION NOTIFICATION END ===', [
                'time' => Carbon::now()->format('Y-m-d H:i:s'),
                'total_sent' => $totalSent
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Notification kadaluarsa berhasil diproses.',
                'total_sent' => $totalSent,
            ]);
        } catch (\Exception $e) {
            Log::error('Expiration Notification Error', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            $this->ErrorLog($e);
            $this->ErrorLogLegatra($e);

            return response()->json([
                'success' => false,
                'message' => 'Gagal memproses notification kadaluarsa.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
