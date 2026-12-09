@extends('layouts.tsp_master')

@section('title')
    Request Contract / Letter |
@endsection

@section('css')
    <style>
        .stage-navigation.active {
            background-color: #6658dd !important;
            color: #ffffff !important;
            /* #6658dd */
        }

        .substage-navigation {
            background-color: #e9e8f7;
            color: #6c6f7a !important;
            border-radius: 5px;
            transition: all 0.2s ease;
        }

        .substage-navigation.active {
            background-color: #a49ce7 !important;
            color: #ffffff !important;
        }

        .substage-navigation.text-success {
            background-color: #e8f5ed;
        }

        .substage-navigation.disabled {
            background-color: #eef0f2;
            color: #9aa0a6 !important;
            opacity: 1;
        }
    </style>
@endsection

@section('content')
    <div class="content">
        <!-- Start Content-->
        <div class="container-fluid">

            <!-- start page title -->
            <div class="row">
                <div class="col-12">
                    <div class="page-title-box">
                        <div class="page-title-right">
                            <ol class="breadcrumb m-0">
                                <li class="breadcrumb-item"><a href="{{ route('tsp.dashboard') }}">Dashboard</a></li>
                                <li class="breadcrumb-item"><a href="{{ route('tsp.request-document') }}">Request
                                        Document</a></li>
                                <li class="breadcrumb-item active">Show Request Contract / Letter</li>
                            </ol>
                        </div>
                        <h4 class="page-title">Request Contract / Letter</h4>
                    </div>
                </div>
            </div>
            <!-- end page title -->

            <div class="row">
                <div class="col-lg-12">
                    <div class="card">
                        <div class="card-body">
                            <div class="row">
                                <div class="col-lg-2">
                                    <div class="nav nav-pills flex-column navtab-bg nav-pills-tab text-center"
                                        id="v-pills-tab" role="tablist" aria-orientation="vertical">
                                        <div class="text-center p-3">
                                            Loading...
                                        </div>
                                    </div>
                                </div>
                                <div class="col-lg-10">
                                    <div class="tab-content p-3">
                                        <div class="tab-pane fade active show" id="request-document" role="tabpanel"
                                            aria-labelledby="custom-v-pills-billing-tab">
                                            <div>
                                                <h4 class="header-title" id="request-document-title">Loading...</h4>

                                                <p class="sub-header" id="request-document-description">Loading...</p>
                                                <div id="request-document-detail">

                                                    <div class="text-center">
                                                        Loading...
                                                    </div>

                                                </div>
                                                <br>
                                            </div>


                                        </div>


                                    </div>
                                </div> <!-- end col-->
                            </div> <!-- end row-->

                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('js')
    <script>
        let requestDocumentData = null;

        $(document).ready(function() {
            const stages = [{
                    id: 1,
                    name: 'Request Document',
                    target: 'request-document'
                },
                {
                    id: 2,
                    name: 'Legal Drafting (LD)',
                    target: 'legal-drafting'
                },
                {
                    id: 3,
                    name: 'Feedback LD',
                    target: 'send-draft',
                    substages: [{
                            id: 1,
                            sequence: 1,
                            name: 'Under Review User'
                        },
                        {
                            id: 2,
                            sequence: 2,
                            name: 'Under Review Committee'
                        },
                        {
                            id: 3,
                            sequence: 3,
                            name: 'Revision'
                        }
                    ]
                },
                {
                    id: 4,
                    name: 'Negotiation',
                    target: 'feedback'
                },
                {
                    id: 5,
                    name: 'Form Legal Review (FLR)',
                    target: 'revisi'
                },
                {
                    id: 6,
                    name: 'Feedback FLR',
                    target: 'send-rekanan',
                    substages: [{
                            id: 4,
                            sequence: 1,
                            name: 'Under Review User'
                        },
                        {
                            id: 5,
                            sequence: 2,
                            name: 'Under Review Committee'
                        },
                        {
                            id: 6,
                            sequence: 3,
                            name: 'Revision'
                        }
                    ]
                },
                {
                    id: 7,
                    name: 'Under Review BOD',
                    target: 'negosiasi'
                },
                {
                    id: 8,
                    name: 'Cleared for Delivery',
                    target: 'cleared-for-delivery'
                },
                {
                    id: 9,
                    name: 'Final Contract',
                    target: 'final-contract'
                },
                {
                    id: 10,
                    name: 'Document Filing',
                    target: 'document-filing'
                },
                {
                    id: 11,
                    name: 'Contract Active',
                    target: 'contract-active'
                }
            ];

            function renderStages(currentStage, currentSubstage = null) {

                let html = '';

                currentStage = Number(currentStage);
                currentSubstage = currentSubstage ?
                    Number(currentSubstage) :
                    null;

                stages.forEach(function(stage, index) {

                    const isCurrentStage =
                        currentStage === stage.id;

                    const isDisabled =
                        currentStage < stage.id;

                    html += `
                        <a
                            href="javascript:void(0)"
                            class="nav-link mt-2 py-2 stage-navigation
                                ${isCurrentStage ? 'active show' : ''}
                                ${isDisabled ? 'disabled' : ''}
                            "
                            id="${stage.target}-tab"
                            data-stage-id="${stage.id}"
                            data-stage-name="${stage.name}"
                            role="tab"
                            aria-selected="${isCurrentStage ? 'true' : 'false'}"
                        >
                            ${stage.name}
                        </a>
                    `;


                    /* RENDER SUBSTAGE */

                    if (stage.substages) {

                        html += `
                            <div 
                                class="substage-container d-flex flex-column align-items-center"
                                style="
                                    padding: 6px 0;
                                    margin: 0;
                                    gap: 5px;
                                "
                            >
                        `;

                        stage.substages.forEach(function(substage) {

                            const isCompletedSubstage =
                                currentStage > stage.id ||
                                (
                                    currentStage === stage.id &&
                                    currentSubstage > substage.id
                                );

                            const isActiveSubstage =
                                currentStage === stage.id &&
                                currentSubstage === substage.id;

                            const isDisabledSubstage =
                                currentStage < stage.id ||
                                (
                                    currentStage === stage.id &&
                                    currentSubstage < substage.id
                                );

                            html += `
                                <a
                                    href="javascript:void(0)"
                                    class="nav-link substage-navigation
                                        ${isActiveSubstage ? 'active show' : ''}
                                        ${isDisabledSubstage ? 'disabled' : ''}
                                        ${isCompletedSubstage ? 'text-success' : ''}
                                    "
                                    id="${stage.target}-substage-${substage.id}-tab"

                                    data-stage-id="${stage.id}"
                                    data-stage-name="${stage.name}"
                                    data-substage-id="${substage.id}"
                                    data-substage-name="${substage.name}"

                                    role="tab"

                                    style="
                                        width: 95%;
                                        margin: 0;
                                        padding: 8px 10px;
                                    "
                                >
                                    ${substage.sequence}. ${substage.name}
                                </a>
                            `;
                        });

                        html += `
                            </div>
                        `;
                    }


                    /*ARROW ANTAR STAGE*/
                    if (index < stages.length - 1) {

                        const isCompleted =
                            currentStage > stage.id;

                        html += `
                            <div
                                class="d-flex justify-content-center align-items-center"
                                style="
                                    height: 28px;
                                    margin: 0;
                                    padding: 0;
                                "
                            >
                                <i
                                    class="fas fa-arrow-circle-down
                                    ${isCompleted ? 'text-primary' : ''}"
                                ></i>
                            </div>
                        `;
                    }

                });

                $('#v-pills-tab').html(html);
            }

            function renderRequestDocument(data, selectedStageId = null, selectedSubstageId = null) {

                let filesHtml = '';
                const stageInformation = {
                    1: {
                        title: 'Request Document',
                        description: 'Berikut adalah data permintaan dokumen yang telah dibuat.'
                    },

                    2: {
                        title: 'Legal Drafting (LD)',
                        description: 'Pada tahap ini, tim Legal melakukan proses penyusunan dan pembuatan draft kontrak berdasarkan Request Document yang telah diajukan.'
                    },

                    3: {
                        title: 'Feedback LD',
                        description: 'Draft kontrak telah dikirimkan dan sedang menunggu proses review serta feedback dari pihak terkait.'
                    },

                    4: {
                        title: 'Negotiation',
                        description: 'Pada tahap ini dilakukan proses negosiasi dan pembahasan terhadap draft kontrak beserta masukan yang diberikan.'
                    },

                    5: {
                        title: 'Form Legal Review (FLR)',
                        description: 'Draft kontrak sedang melalui proses Form Legal Review untuk memastikan kesesuaian aspek legal dan ketentuan yang berlaku.'
                    },

                    6: {
                        title: 'Feedback FLR',
                        description: 'Hasil review telah disampaikan dan sedang menunggu feedback atau tindak lanjut dari pihak terkait.'
                    },

                    7: {
                        title: 'Under Review BOD',
                        description: 'Dokumen sedang dalam proses review dan persetujuan oleh Board of Directors.'
                    },

                    8: {
                        title: 'Cleared for Delivery',
                        description: 'Dokumen telah selesai melalui proses review dan dinyatakan siap untuk proses delivery.'
                    },

                    9: {
                        title: 'Final Contract',
                        description: 'Kontrak telah memasuki tahap finalisasi dokumen sebelum proses administrasi dan filing.'
                    },

                    10: {
                        title: 'Document Filing',
                        description: 'Dokumen kontrak sedang dalam proses pengarsipan dan penyimpanan dokumen.'
                    },

                    11: {
                        title: 'Contract Active',
                        description: 'Kontrak telah aktif dan proses Request Document telah selesai.'
                    }
                };

                const stageId = Number(
                    selectedStageId ?? data.stage_id
                );


                const stageInfo =
                    stageInformation[stageId] ?? {
                        title: 'Request Document',
                        description: 'Berikut adalah informasi dan proses Request Document.'
                    };

                let title = stageInfo.title;

                /*
                JIKA ADA SUBSTAGE YANG DIPILIH
                */

                if (selectedSubstageId) {

                    const selectedStage = stages.find(
                        stage => Number(stage.id) === Number(stageId)
                    );

                    const selectedSubstage = selectedStage
                        ?.substages
                        ?.find(
                            substage =>
                            Number(substage.id) === Number(selectedSubstageId)
                        );

                    if (selectedSubstage) {

                        title += ` - ${selectedSubstage.name}`;

                    }
                }


                $('#request-document-title').text(title);

                $('#request-document-description').text(
                    stageInfo.description
                );

                // RENDER FILES

                if (data.files && data.files.length > 0) {
                    const sortedFiles = [...data.files].sort(function(a, b) {
                        const isDraftA = a.document_type === 'Draft Contract User';
                        const isDraftB = b.document_type === 'Draft Contract User';

                        if (isDraftA && !isDraftB) return -1;
                        if (!isDraftA && isDraftB) return 1;

                        if (isDraftA && isDraftB) {
                            return new Date(a.created_at) - new Date(b.created_at);
                        }

                        return 0;
                    });

                    let draftContractIndex = 0;

                    sortedFiles.forEach(function(file) {

                        // Hapus timestamp sebelum ekstensi file
                        const fileName = (file.name ?? '-').replace(
                            /-\d+(?=\.[^.]+$)/,
                            ''
                        );

                        const date = file.created_at ? new Date(file.created_at).toLocaleString(
                            'en-GB', {
                                day: '2-digit',
                                month: 'long',
                                year: 'numeric',
                                hour: '2-digit',
                                minute: '2-digit',
                                second: '2-digit',
                                hour12: false
                            }) : 'N/A';

                        let documentType = file.document_type ?? '-';

                        if (file.document_type === 'Draft Contract User') {
                            if (draftContractIndex > 0) {
                                documentType += ` Revision ${draftContractIndex}`;
                            }

                            draftContractIndex++;
                        }

                        filesHtml += `
                            <div class="border p-3 mb-3 rounded">

                                <div class="float-end">
                                    <a href="{{ url('/tsp/download-request-document-file') }}/${file.id}"
                                        target="_blank">

                                        <i class="mdi mdi-file-download-outline text-muted font-20"
                                            title="Download">
                                        </i>

                                    </a>
                                </div>

                                <div class="form-check">
                                    <div class="text-muted small mb-1">
                                        ${date}
                                    </div>

                                    <label class="form-check-label font-16 fw-bold">

                                        <a href="{{ url('/tsp/download-request-document-file') }}/${file.id}"
                                            target="_blank">

                                            <i class="mdi mdi-file-document"></i>

                                            ${fileName ?? '-'}

                                        </a>

                                    </label>

                                    <div class="text-muted small mt-1">
                                        ${documentType ?? '-'}
                                    </div>

                                </div>

                            </div>
                        `;
                    });

                } else {

                    filesHtml = `
                        <div class="text-center text-muted border p-3 rounded">
                            Tidak ada attachment.
                        </div>
                    `;
                }

                // RENDER DETAIL REQUEST DOCUMENT

                const detailItem = (label, value) => `
                    <div class="row mb-2 align-items-start">
                        <div class="col-5 pe-0">
                            <span class="fw-semibold">${label}</span>
                        </div>
                        <div class="col-auto px-1">:</div>
                        <div class="col ps-1">
                            <span>${value ?? '-'}</span>
                        </div>
                    </div>
                `;

                const formatCurrency = (amount) => {
                    return amount ?
                        new Intl.NumberFormat('id-ID', {
                            style: 'currency',
                            currency: 'IDR',
                            maximumFractionDigits: 0
                        }).format(amount) :
                        '-';
                };

                const customer = data.customer ?? {};
                const pic = data.pics ?? {};
                const customerPic = customer.customer_pics?.[0] ?? {};

                const html = `
                <div class="row">
                    <div class="col-md-12">
                        <div class="border p-3 rounded mb-3">

                            <h5 class="mt-2 mb-4">
                                ${data.document_number ? data.document_number + ' - ' : ''}${data.title ?? '-'}
                            </h5>

                            <!-- INFORMATION & PIC -->
                            <div class="row">

                                <div class="col-md-6">

                                    ${detailItem('Contract Type', data.contract_type)}
                                    ${detailItem('Potential Amount', formatCurrency(data.potential_amount))}
                                    ${detailItem('Requester', data.requester)}
                                    ${detailItem('Sign Status', data.sign_status)}
                                    ${detailItem('Project Category', data.is_project ? 'Project' : 'Non-Project')}
                                    ${detailItem('SOW', data.sow)}
                                    ${detailItem('Transaction Procedure', data.transaction_procedure)}
                                    ${detailItem('KPI', data.kpi)}
                                    ${detailItem('Site', data.site)}

                                </div>

                                <div class="col-md-6">

                                    ${detailItem('PIC Name', pic.name)}
                                    ${detailItem('PIC Position', pic.position)}
                                    ${detailItem('PIC Email', pic.email)}
                                    ${detailItem('PIC Phone', pic.phone)}

                                </div>

                            </div>

                            <hr class="my-3">

                            <!-- CUSTOMER INFORMATION -->
                            <div class="row">

                                <div class="col-md-6">

                                    ${detailItem('Customer', customer.name)}
                                    ${detailItem('Customer NIB', customer.nib)}
                                    ${detailItem('Customer NPWP', customer.npwp)}
                                    ${detailItem('Customer Address', customer.address)}
                                    ${detailItem('Customer Postal Code', customer.postal_code)}
                                    ${detailItem('Customer Email', customer.email)}

                                </div>

                                <div class="col-md-6">

                                    ${detailItem('Customer PIC Name', customerPic.name)}
                                    ${detailItem('Customer PIC Position', customerPic.position)}
                                    ${detailItem('Customer PIC Email', customerPic.email)}
                                    ${detailItem('Customer PIC Phone', customerPic.phone)}

                                </div>

                            </div>
                        </div>

                           
                    </div>
                </div>

                <div class="mt-3">
                    ${filesHtml}
                </div>
            `;

                $('#request-document-detail').html(html);
            }

            const requestDocumentId = "{{ $requestDocument->id }}";

            let url = "{{ url('tsp/request-document/data') }}/" + requestDocumentId;

            url = url.replace(':id', requestDocumentId);

            $.ajax({
                url: url,
                type: 'GET',
                success: function(response) {

                    if (!response.success) {
                        return;
                    }

                    requestDocumentData = response.data;

                    renderStages(requestDocumentData.stage_id, requestDocumentData.substage_id);
                    renderRequestDocument(requestDocumentData, requestDocumentData.stage_id,
                        requestDocumentData.substage_id);

                },

                error: function(xhr) {

                    console.error(xhr);

                    $('#request-document-detail').html(`
                        <div class="alert alert-danger">
                            Gagal mengambil data Request Document.
                        </div>
                    `);
                }
            });

            //DELAGATED EVENT LISTENER UNTUK STAGE NAVIGATION
            $(document).on(
                'click',
                '.stage-navigation',
                function() {

                    const stageId = $(this).data('stage-id');


                    /*JANGAN BISA KLIK STAGE YANG BELUM TERSEDIA*/

                    if ($(this).hasClass('disabled')) {
                        return;
                    }


                    /*UPDATE ACTIVE MENU*/

                    $('.stage-navigation').removeClass(
                        'active show'
                    );

                    $('.substage-navigation').removeClass(
                        'active show'
                    );

                    $(this).addClass(
                        'active show'
                    );


                    /*RENDER HEADER DAN CONTENT*/

                    renderRequestDocument(
                        requestDocumentData,
                        stageId,
                        null
                    );

                }
            );

            //DELAGATED EVENT LISTENER UNTUK SUBSTAGE NAVIGATION
            $(document).on(
                'click',
                '.substage-navigation',
                function() {

                    const stageId =
                        $(this).data('stage-id');

                    const substageId =
                        $(this).data('substage-id');


                    if ($(this).hasClass('disabled')) {
                        return;
                    }


                    /*UPDATE ACTIVE*/

                    $('.stage-navigation').removeClass(
                        'active show'
                    );

                    $('.substage-navigation').removeClass(
                        'active show'
                    );

                    $(this).addClass(
                        'active show'
                    );


                    /*RENDER DATA*/

                    renderRequestDocument(
                        requestDocumentData,
                        stageId,
                        substageId
                    );

                }
            );
        });
    </script>
@endsection
