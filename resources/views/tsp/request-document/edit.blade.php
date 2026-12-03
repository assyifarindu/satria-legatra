@extends('layouts.tsp_master')

@section('title')
    Request Document |
@endsection

@section('css')
    <style>
        .step-line {
            position: absolute;
            top: 25%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 100%;
            height: 2px;
            background-color: #6c757d;
            z-index: 0 !important;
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
                        </div>
                        <h4 class="page-title">Request Document</h4>
                    </div>
                </div>
            </div>

            <div class="row">
                <div class="col-12">
                    <div class="card">
                        <div class="card-body">
                            <form id="form-request-document" class="d-flex flex-column gap-2"
                                action="{{ route('tsp.request-document.edit', $requestDocument->id) }}" method="POST"
                                enctype="multipart/form-data" novalidate>
                                @csrf
                                @method('PUT')

                                <h4 class="header-title mb-3">Form Update Request Document</h4>

                                <div class="d-flex justify-content-center align-items-center mb-2">
                                    <div class="position-relative pe-2 d-flex flex-column align-items-center">
                                        <button type="button"
                                            class="btn rounded-circle d-flex align-items-center justify-content-center btn-primary step-button active"
                                            style="z-index: 1;" data-step="1">1</button>
                                        <p>Step 1</p>
                                        <div class="step-line"></div>
                                    </div>
                                    <div class="position-relative px-2 d-flex flex-column align-items-center">
                                        <button type="button"
                                            class="btn rounded-circle d-flex align-items-center justify-content-center btn-secondary step-button"
                                            style="z-index: 1;" data-step="2">2</button>
                                        <p>Step 2</p>
                                        <div class="step-line"></div>
                                    </div>
                                    <div class="position-relative px-2 d-flex flex-column align-items-center">
                                        <button type="button"
                                            class="btn rounded-circle d-flex align-items-center justify-content-center btn-secondary step-button"
                                            style="z-index: 1;" data-step="3">3</button>
                                        <p>Step 3</p>
                                        <div class="step-line"></div>
                                    </div>
                                    <div class="position-relative ps-2 d-flex flex-column align-items-center">
                                        <button type="button"
                                            class="btn rounded-circle d-flex align-items-center justify-content-center btn-secondary step-button"
                                            style="z-index: 1;" data-step="4">4</button>
                                        <p>Step 4</p>
                                        <div class="step-line"></div>
                                    </div>
                                </div>

                                <fieldset class="border p-2 rounded-3">
                                    <legend class="fs-5">Request Document Information</legend>

                                    <div class="d-flex flex-column gap-2">
                                        <div>
                                            <label for="title" class="fw-bold d-block">
                                                Title
                                            </label>

                                            <input type="text" name="title" id="title"
                                                value="{{ old('title', $requestDocument->title) }}"
                                                class="form-control @error('title') is-invalid @enderror"
                                                placeholder="Title" data-label="Title" required>

                                            @error('title')
                                                <div class="invalid-feedback">
                                                    {{ $message }}
                                                </div>
                                            @enderror
                                        </div>

                                        <div class="col-12">
                                            <label for="contract_type" class="fw-bold d-block">
                                                Contract Type
                                            </label>

                                            <select name="contract_type"
                                                class="form-select @error('contract_type') is-invalid @enderror"
                                                data-label="Contract Type" required>
                                                <option value="">Select Contract Type</option>
                                                <option value="Part"
                                                    {{ old('contract_type', $requestDocument->contract_type) == 'Part' ? 'selected' : '' }}>
                                                    Part
                                                </option>
                                                <option value="Service"
                                                    {{ old('contract_type', $requestDocument->contract_type) == 'Service' ? 'selected' : '' }}>
                                                    Service</option>
                                                <option value="Reman"
                                                    {{ old('contract_type', $requestDocument->contract_type) == 'Reman' ? 'selected' : '' }}>
                                                    Reman</option>
                                                <option value="Unit"
                                                    {{ old('contract_type', $requestDocument->contract_type) == 'Unit' ? 'selected' : '' }}>
                                                    Unit
                                                </option>
                                            </select>

                                            @error('contract_type')
                                                <div class="invalid-feedback">
                                                    {{ $message }}
                                                </div>
                                            @enderror
                                        </div>

                                        <div>
                                            <label for="potential_amount_display" class="fw-bold d-block">
                                                Potential Amount
                                            </label>

                                            <div class="input-group">
                                                <span class="input-group-text">Rp</span>

                                                <input type="text" id="potential_amount_display"
                                                    value="{{ old('potential_amount', $requestDocument->potential_amount) ? number_format((int) old('potential_amount', $requestDocument->potential_amount), 0, ',', '.') : '' }}"
                                                    class="form-control @error('potential_amount') is-invalid @enderror"
                                                    placeholder="Potential Amount" inputmode="numeric"
                                                    data-label="Potential Amount" required
                                                    oninput="
                                                        this.value = this.value.replace(/\D/g,'').replace(/\B(?=(\d{3})+(?!\d))/g,'.');
                                                        document.getElementById('potential_amount').value = this.value.replace(/\./g,'');
                                                    ">

                                                <input type="hidden" name="potential_amount" id="potential_amount"
                                                    value="{{ old('potential_amount', $requestDocument->potential_amount) }}">
                                            </div>

                                            @error('potential_amount')
                                                <div class="invalid-feedback d-block">
                                                    {{ $message }}
                                                </div>
                                            @enderror
                                        </div>

                                        <div class="col-12">
                                            <label for="sign_status" class="fw-bold d-block">
                                                Sign Status
                                            </label>

                                            <select name="sign_status"
                                                class="form-select @error('sign_status') is-invalid @enderror"
                                                data-label="Sign Status" required>
                                                <option value="">Select Sign Status</option>
                                                <option value="Not Signed"
                                                    {{ old('sign_status', $requestDocument->sign_status) == 'Not Signed' ? 'selected' : '' }}>
                                                    Not Signed
                                                </option>
                                                <option value="Partial Signed"
                                                    {{ old('sign_status', $requestDocument->sign_status) == 'Partial Signed' ? 'selected' : '' }}>
                                                    Partial Signed
                                                </option>
                                                <option value="Fully Signed"
                                                    {{ old('sign_status', $requestDocument->sign_status) == 'Fully Signed' ? 'selected' : '' }}>
                                                    Fully Signed
                                                </option>
                                            </select>

                                            @error('sign_status')
                                                <div class="invalid-feedback">
                                                    {{ $message }}
                                                </div>
                                            @enderror
                                        </div>

                                        <div class="col-12">
                                            <label for="is_project" class="fw-bold d-block">
                                                Project Category
                                            </label>

                                            <select name="is_project"
                                                class="form-select @error('is_project') is-invalid @enderror"
                                                data-label="Project Category" required>
                                                <option value="">Select Project Category</option>
                                                <option value="1"
                                                    {{ old('is_project', $requestDocument->is_project) == '1' ? 'selected' : '' }}>
                                                    Project</option>
                                                <option value="0"
                                                    {{ old('is_project', $requestDocument->is_project) == '0' ? 'selected' : '' }}>
                                                    Non-Project
                                                </option>
                                            </select>

                                            @error('is_project')
                                                <div class="invalid-feedback">
                                                    {{ $message }}
                                                </div>
                                            @enderror
                                        </div>

                                        <div>
                                            <label for="sow" class="fw-bold d-block">
                                                SOW
                                            </label>

                                            <textarea name="sow" id="sow" value="{{ old('sow', $requestDocument->sow) }}"
                                                class="form-control @error('sow') is-invalid @enderror" placeholder="SOW" data-label="SOW" required>{{ old('sow', $requestDocument->sow) }}</textarea>

                                            @error('sow')
                                                <div class="invalid-feedback">
                                                    {{ $message }}
                                                </div>
                                            @enderror
                                        </div>

                                        <div>
                                            <label for="transaction_procedure" class="fw-bold d-block">
                                                Transaction Procedure
                                            </label>

                                            <textarea name="transaction_procedure" id="transaction_procedure"
                                                value="{{ old('transaction_procedure', $requestDocument->transaction_procedure) }}"
                                                class="form-control @error('transaction_procedure') is-invalid @enderror" placeholder="Transaction Procedure"
                                                data-label="Transaction Procedure" required>{{ old('transaction_procedure', $requestDocument->transaction_procedure) }}</textarea>

                                            @error('transaction_procedure')
                                                <div class="invalid-feedback">
                                                    {{ $message }}
                                                </div>
                                            @enderror
                                        </div>

                                        <div>
                                            <label for="kpi" class="fw-bold d-block">
                                                KPI
                                            </label>

                                            <textarea name="kpi" id="kpi" value="{{ old('kpi', $requestDocument->kpi) }}"
                                                class="form-control @error('kpi') is-invalid @enderror" placeholder="KPI" data-label="KPI" required>{{ old('kpi', $requestDocument->kpi) }}</textarea>

                                            @error('kpi')
                                                <div class="invalid-feedback">
                                                    {{ $message }}
                                                </div>
                                            @enderror
                                        </div>

                                        <div>
                                            <label for="site" class="fw-bold d-block">
                                                Site TRIATRA
                                            </label>

                                            <select name="site" id="site"
                                                class="form-select @error('site') is-invalid @enderror" data-label="Site"
                                                required>
                                                <option value="">Select Site</option>
                                                @if ($requestDocument->site)
                                                    <option value="{{ $requestDocument->site }}" selected>
                                                        {{ $requestDocument->site }}
                                                    </option>
                                                @endif
                                            </select>

                                            @error('site')
                                                <div class="invalid-feedback">
                                                    {{ $message }}
                                                </div>
                                            @enderror
                                        </div>

                                        <div class="d-flex gap-2 justify-content-end mt-2">
                                            <button type="button" class="btn btn-primary next-button">Next</button>
                                        </div>
                                    </div>
                                </fieldset>

                                <fieldset class="border p-2 rounded-3">
                                    <legend class="fs-5">PIC Information</legend>

                                    <div class="d-flex flex-column gap-2">
                                        <div>
                                            <label for="pic_name" class="fw-bold d-block">
                                                PIC Name
                                            </label>

                                            <input type="text" name="pic_name" id="pic_name"
                                                value="{{ old('pic_name', $requestDocument->pics->name ?? '') }}"
                                                class="form-control @error('pic_name') is-invalid @enderror"
                                                placeholder="PIC Name" data-label="PIC Name" required>

                                            @error('pic_name')
                                                <div class="invalid-feedback">
                                                    {{ $message }}
                                                </div>
                                            @enderror
                                        </div>

                                        <div>
                                            <label for="pic_position" class="fw-bold d-block">
                                                PIC Position
                                            </label>

                                            <input type="text" name="pic_position" id="pic_position"
                                                value="{{ old('pic_position', $requestDocument->pics->position ?? '') }}"
                                                class="form-control @error('pic_position') is-invalid @enderror"
                                                placeholder="PIC Position" data-label="PIC Position" required>
                                            @error('pic_position')
                                                <div class="invalid-feedback">
                                                    {{ $message }}
                                                </div>
                                            @enderror
                                        </div>

                                        <div class="row">
                                            <div class="col-md-6">
                                                <label for="pic_email" class="fw-bold d-block">
                                                    PIC Email
                                                </label>

                                                <input type="text" name="pic_email" id="pic_email"
                                                    value="{{ old('pic_email', $requestDocument->pics->email ?? '') }}"
                                                    class="form-control @error('pic_email') is-invalid @enderror"
                                                    placeholder="PIC Email" data-label="PIC Email" required>
                                                @error('pic_email')
                                                    <div class="invalid-feedback">
                                                        {{ $message }}
                                                    </div>
                                                @enderror
                                            </div>

                                            <div class="col-md-6">
                                                <label for="pic_phone" class="fw-bold d-block">
                                                    PIC Phone
                                                </label>

                                                <input type="text" name="pic_phone" id="pic_phone"
                                                    value="{{ old('pic_phone', $requestDocument->pics->phone ?? '') }}"
                                                    class="form-control @error('pic_phone') is-invalid @enderror"
                                                    placeholder="PIC Phone" data-label="PIC Phone" required>

                                                @error('pic_phone')
                                                    <div class="invalid-feedback">
                                                        {{ $message }}
                                                    </div>
                                                @enderror
                                            </div>
                                        </div>
                                    </div>

                                    <div class="d-flex gap-2 justify-content-end mt-2">
                                        <button type="button" class="btn btn-secondary prev-button">Prev</button>
                                        <button type="button" class="btn btn-primary next-button">Next</button>
                                    </div>
                                </fieldset>

                                <fieldset class="border p-2 rounded-3">
                                    <legend class="fs-5">Customer Information</legend>

                                    <div class="d-flex flex-column gap-2">
                                        <div class="col-12">
                                            <label for="customer_name" class="fw-bold d-block">
                                                Customer Name
                                            </label>

                                            <select name="customer_id"
                                                class="form-select @error('customer_id') is-invalid @enderror"
                                                data-label="Customer Name" required>
                                                <option value="">Select Customer</option>
                                                @if ($requestDocument->customer)
                                                    <option value="{{ $requestDocument->customer->id }}" selected>
                                                        {{ $requestDocument->customer->name }}
                                                    </option>
                                                @endif
                                            </select>
                                            <input type="text" name="customer_name" id="customer_name"
                                                value="{{ old('customer_name', $requestDocument->customer->name ?? '') }}"
                                                class="form-control d-none @error('customer_name') is-invalid @enderror"
                                                placeholder="Customer Name" readonly>

                                            @error('customer_id')
                                                <div class="invalid-feedback">
                                                    {{ $message }}
                                                </div>
                                            @enderror
                                        </div>

                                        <div class="row">
                                            <div class="col-md-6">
                                                <label for="customer_nib" class="fw-bold d-block">
                                                    Customer NIB
                                                </label>

                                                <input type="text" name="customer_nib" id="customer_nib"
                                                    value="{{ old('customer_nib', $requestDocument->customer->nib ?? '') }}"
                                                    class="form-control @error('customer_nib') is-invalid @enderror"
                                                    placeholder="Customer NIB" data-label="Customer NIB" required>

                                                @error('customer_nib')
                                                    <div class="invalid-feedback">
                                                        {{ $message }}
                                                    </div>
                                                @enderror
                                            </div>

                                            <div class="col-md-6">
                                                <label for="customer_npwp" class="fw-bold d-block">
                                                    Customer NPWP
                                                </label>

                                                <input type="text" name="customer_npwp" id="customer_npwp"
                                                    value="{{ old('customer_npwp', $requestDocument->customer->npwp ?? '') }}"
                                                    class="form-control @error('customer_npwp') is-invalid @enderror"
                                                    placeholder="Customer NPWP" data-label="Customer NPWP" required>

                                                @error('customer_npwp')
                                                    <div class="invalid-feedback">
                                                        {{ $message }}
                                                    </div>
                                                @enderror
                                            </div>
                                        </div>

                                        <div>
                                            <label for="customer_address" class="fw-bold d-block">
                                                Customer Address
                                            </label>

                                            <input type="text" name="customer_address" id="customer_address"
                                                value="{{ old('customer_address', $requestDocument->customer->address ?? '') }}"
                                                class="form-control @error('customer_address') is-invalid @enderror"
                                                placeholder="Customer Address" data-label="Customer Address" required>

                                            @error('customer_address')
                                                <div class="invalid-feedback">
                                                    {{ $message }}
                                                </div>
                                            @enderror
                                        </div>

                                        <div class="row">
                                            <div class="col-md-6">
                                                <label for="customer_postal_code" class="fw-bold d-block">
                                                    Customer Postal Code
                                                </label>

                                                <input type="text" name="customer_postal_code"
                                                    id="customer_postal_code"
                                                    value="{{ old('customer_postal_code', $requestDocument->customer->postal_code ?? '') }}"
                                                    class="form-control @error('customer_postal_code') is-invalid @enderror"
                                                    placeholder="Customer Postal Code" data-label="Customer Postal Code"
                                                    required>

                                                @error('customer_postal_code')
                                                    <div class="invalid-feedback">
                                                        {{ $message }}
                                                    </div>
                                                @enderror
                                            </div>

                                            <div class="col-md-6">
                                                <label for="customer_email" class="fw-bold d-block">
                                                    Customer Email
                                                </label>

                                                <input type="text" name="customer_email" id="customer_email"
                                                    value="{{ old('customer_email', $requestDocument->customer->email ?? '') }}"
                                                    class="form-control @error('customer_email') is-invalid @enderror"
                                                    placeholder="Customer Email" data-label="Customer Email" required>

                                                @error('customer_email')
                                                    <div class="invalid-feedback">
                                                        {{ $message }}
                                                    </div>
                                                @enderror
                                            </div>
                                        </div>

                                        <div>
                                            @php
                                                $customer = $requestDocument->customer ?? null;

                                                $customerPic = null;

                                                if ($customer && $customer->customerPics->isNotEmpty()) {
                                                    $customerPic = $customer->customerPics->first();
                                                }
                                            @endphp
                                            <label for="customer_pic_name" class="fw-bold d-block">
                                                Customer PIC Name
                                            </label>

                                            <input type="text" name="customer_pic_name" id="customer_pic_name"
                                                value="{{ old('customer_pic_name', $customerPic->name ?? '') }}"
                                                class="form-control @error('customer_pic_name') is-invalid @enderror"
                                                placeholder="Customer PIC Name" data-label="Customer PIC Name" required>

                                            @error('customer_pic_name')
                                                <div class="invalid-feedback">
                                                    {{ $message }}
                                                </div>
                                            @enderror
                                        </div>

                                        <div>
                                            <label for="customer_pic_position" class="fw-bold d-block">
                                                Customer PIC Position
                                            </label>

                                            <input type="text" name="customer_pic_position" id="customer_pic_position"
                                                value="{{ old('customer_pic_position', $customerPic->position ?? '') }}"
                                                class="form-control @error('customer_pic_position') is-invalid @enderror"
                                                placeholder="Customer PIC Position" data-label="Customer PIC Position"
                                                required>
                                            @error('customer_pic_position')
                                                <div class="invalid-feedback">
                                                    {{ $message }}
                                                </div>
                                            @enderror
                                        </div>

                                        <div class="row">
                                            <div class="col-md-6">
                                                <label for="customer_pic_email" class="fw-bold d-block">
                                                    Customer PIC Email
                                                </label>

                                                <input type="text" name="customer_pic_email" id="customer_pic_email"
                                                    value="{{ old('customer_pic_email', $customerPic->email ?? '') }}"
                                                    class="form-control @error('customer_pic_email') is-invalid @enderror"
                                                    placeholder="Customer PIC Email" data-label="Customer PIC Email"
                                                    required>
                                                @error('customer_pic_email')
                                                    <div class="invalid-feedback">
                                                        {{ $message }}
                                                    </div>
                                                @enderror
                                            </div>

                                            <div class="col-md-6">
                                                <label for="customer_pic_phone" class="fw-bold d-block">
                                                    Customer PIC Phone
                                                </label>

                                                <input type="text" name="customer_pic_phone" id="customer_pic_phone"
                                                    value="{{ old('customer_pic_phone', $customerPic->phone ?? '') }}"
                                                    class="form-control @error('customer_pic_phone') is-invalid @enderror"
                                                    placeholder="Customer PIC Phone" data-label="Customer PIC Phone"
                                                    required>

                                                @error('customer_pic_phone')
                                                    <div class="invalid-feedback">
                                                        {{ $message }}
                                                    </div>
                                                @enderror
                                            </div>
                                        </div>
                                    </div>

                                    <div class="d-flex gap-2 justify-content-end mt-2">
                                        <button type="button" class="btn btn-secondary prev-button">Prev</button>
                                        <button type="button" class="btn btn-primary next-button">Next</button>
                                    </div>
                                </fieldset>

                                <fieldset class="border p-2 rounded-3">
                                    <legend class="fs-5">Attachment</legend>

                                    <div class="d-flex flex-column gap-2">
                                        <div class="alert alert-warning alert-dismissible fade show mb-0 py-2"
                                            role="alert">
                                            Untuk attachment Draft Contract, file harus diawali dengan prefix
                                            (draf contract).
                                        </div>

                                        <div>
                                            <label for="draft_contract" class="form-label">Draf Contract</label>
                                            <input type="file"
                                                class="form-control @error('draft_contract') is-invalid @enderror"
                                                name="draft_contract" id="draft_contract" accept=".pdf"
                                                placeholder="Draft Contract" data-label="Draf Contract">

                                            <div class="form-text">

                                                Format PDF, maksimal 10 MB.

                                            </div>

                                            @if ($draftContract)
                                                <div class="mt-2">
                                                    <small class="text-muted d-block">Existing Document:</small>
                                                    <a href="{{ url('/tsp/download-request-document-file') }}/{{ $draftContract->id }}"
                                                        target="_blank" rel="noopener">
                                                        {{ $draftContract->name ?? basename($draftContract->file_path) }}
                                                    </a>
                                                    <small class="text-muted d-block mt-1">
                                                        Kosongkan upload jika tidak ingin mengganti file.
                                                    </small>
                                                </div>
                                                <input type="hidden" id="has_existing_draft_contract" value="1">
                                            @else
                                                <input type="hidden" id="has_existing_draft_contract" value="0">
                                            @endif

                                            @error('draft_contract')
                                                <div class="invalid-feedback">
                                                    {{ $message }}
                                                </div>
                                            @enderror
                                        </div>

                                        <div class="alert alert-warning alert-dismissible fade show mb-0 py-2"
                                            role="alert">
                                            Untuk attachment Quotation, file harus diawali dengan prefix (quotation).
                                        </div>

                                        <div>
                                            <label for="quotation" class="form-label">Quotation</label>
                                            <input type="file"
                                                class="form-control @error('quotation') is-invalid @enderror "
                                                name="quotation" id="quotation" accept=".pdf"
                                                value="{{ old('quotation', $requestDocument->quotation) }}"
                                                placeholder="Quotation" data-label="Quotation">

                                            <div class="form-text">

                                                Format PDF, maksimal 10 MB.

                                            </div>

                                            @if ($quotation)
                                                <div class="mt-2">
                                                    <small class="text-muted d-block">Existing Document:</small>
                                                    <a href="{{ url('/tsp/download-request-document-file') }}/{{ $quotation->id }}"
                                                        target="_blank" rel="noopener">
                                                        {{ $quotation->name ?? basename($quotation->file_path) }}
                                                    </a>
                                                    <small class="text-muted d-block mt-1">
                                                        Kosongkan upload jika tidak ingin mengganti file.
                                                    </small>
                                                </div>
                                                <input type="hidden" id="has_existing_quotation" value="1">
                                            @else
                                                <input type="hidden" id="has_existing_quotation" value="0">
                                            @endif
                                            @error('quotation')
                                                <div class="invalid-feedback">
                                                    {{ $message }}
                                                </div>
                                            @enderror
                                        </div>

                                        <div class="uploadWrapper">
                                            <div class="row upload-row">
                                                <div class="col-lg-11">
                                                    <label for="other" class="form-label">
                                                        Other
                                                    </label>
                                                    <input type="file"
                                                        class="form-control @error('other') is-invalid @enderror"
                                                        name="other[]" id="other" accept=".pdf">
                                                </div>
                                                <div class="col-lg-1">
                                                    <label for="simpleinput" class="form-label">Action <span
                                                            class="text-danger"></span></label>
                                                    <button class="btn btn-primary form-control" id="add_upload"><i
                                                            class="fas fa-plus"></i></button>
                                                </div>
                                                @if ($other && count($other) > 0)
                                                    <div class="mt-2">
                                                        <small class="text-muted d-block">Existing Document:</small>
                                                        @foreach ($other as $file)
                                                            <a href="{{ url('/tsp/download-request-document-file') }}/{{ $file->id }}"
                                                                target="_blank" rel="noopener">
                                                                {{ $file->name ?? basename($file->file_path) }}
                                                            </a><br>
                                                        @endforeach
                                                        <small class="text-muted d-block mt-1">
                                                            Kosongkan upload jika tidak ingin mengganti file.
                                                        </small>
                                                    </div>
                                                @endif
                                                @error('other')
                                                    <div class="invalid-feedback">
                                                        {{ $message }}
                                                    </div>
                                                @enderror
                                                @error('other.*')
                                                    <div class="text-danger mt-1">
                                                        {{ $message }}
                                                    </div>
                                                @enderror
                                            </div>
                                        </div>
                                    </div>

                                    <div class="d-flex gap-2 justify-content-end mt-2">
                                        <button type="button" class="btn btn-secondary prev-button">Prev</button>
                                    </div>
                                </fieldset>

                                <input type="hidden" name="action_type" id="action_type" value="submit">

                                <div class="d-flex gap-2 justify-content-end">
                                    @if ($requestDocument->status_id == 1)
                                        <button type="submit" value="draft" class="btn btn-warning">
                                            Save as Draft
                                        </button>
                                    @endif

                                    <button type="submit" value="submit" class="btn btn-primary">
                                        Submit
                                    </button>
                                </div>
                            </form>
                        </div> <!-- end card body-->
                    </div> <!-- end card -->
                </div><!-- end col-->
            </div>
        </div> <!-- container -->
    </div>

    {{-- Modal --}}
    @include('tsp.request-document.modal.delete-file-confirmation')
@endsection

@section('js')
    <script>
        $(document).ready(function() {
            // Prevent accidental form submission when pressing Enter
            $("#form-request-document").on("keydown", function(e) {
                if (e.key === "Enter" && e.target.tagName !== "TEXTAREA") {
                    e.preventDefault();
                }
            });

            // Set action type
            $("button[type='submit']").on('click', function() {
                $("#action_type").val($(this).val());
            });

            // Disable submit button after form submission to prevent double submission
            // $('#form-request-document').on('submit', function(event) {
            //     const form = $(this);

            //     // Disable semua tombol submit
            //     form.find('button[type="submit"]').prop('disabled', true);

            //     // Button yang diklik
            //     const submitter = event.originalEvent.submitter;

            //     if (submitter) {
            //         $(submitter).html(`
        //             <span class="spinner-border spinner-border-sm me-1"></span>
        //             Processing...
        //         `);
            //     }
            // });

            $("select[name='customer_id']").select2({
                placeholder: "Select a customer",
                width: '100%',
                ajax: {
                    url: "{{ url('tsp/customers') }}",
                    dataType: 'json',
                    delay: 500,
                    data: function(params) {
                        return {
                            search: params.term
                        };
                    },
                    processResults: function(response) {
                        return {
                            results: response.data.map(function(customer) {
                                return {
                                    id: customer.id,
                                    text: customer.name
                                };
                            })
                        };
                    }
                }
            });

            // Restore customer setelah validation error
            @if (old('customer_id'))

                $.ajax({
                    url: "{{ url('tsp/customers') }}/{{ old('customer_id') }}",
                    type: 'GET',

                    success: function(response) {

                        if (response.success) {

                            const customer = response.data;

                            // Tambahkan option ke Select2
                            const option = new Option(
                                customer.name,
                                customer.id,
                                true,
                                true
                            );

                            $("select[name='customer_id']")
                                .append(option)
                                .trigger('change');

                            // Restore customer data
                            $("#customer_name").val(customer.name ?? "");
                            $("#customer_nib").val(customer.nib ?? "");
                            $("#customer_npwp").val(customer.npwp ?? "");
                            $("#customer_address").val(customer.address ?? "");
                            $("#customer_postal_code").val(customer.postal_code ?? "");
                            $("#customer_email").val(customer.email ?? "");
                        }
                    }
                });
            @endif

            $("select[name='customer_id']").on('select2:select', function(e) {
                var selectedCustomerId = e.params.data.id;
                $.ajax({
                    url: `{{ url('tsp/customers/${selectedCustomerId}') }}`,
                    type: 'GET',
                    success: function(response) {
                        console.log("Selected Customer Details:", response);
                        if (response.success) {
                            const customer = response.data;
                            $("#customer_name").val(customer.name ?? "");
                            $("#customer_nib").val(customer.nib ?? "");
                            $("#customer_npwp").val(customer.npwp ?? "");
                            $("#customer_address").val(customer.address ?? "");
                            $("#customer_postal_code").val(customer.postal_code ?? "");
                            $("#customer_email").val(customer.email ?? "");
                        }
                    },
                    error: function(xhr) {
                        alert('Terjadi kesalahan saat mengambil data customer.');
                        // Kosongkan form jika terjadi error
                        $("#customer_name").val("");
                        $("#customer_nib").val("");
                        $("#customer_npwp").val("");
                        $("#customer_address").val("");
                        $("#customer_postal_code").val("");
                        $("#customer_email").val("");
                    }
                })
            });

            $("select[name='site']").select2({
                placeholder: "Select a Site",
                width: '100%',
                ajax: {
                    url: "{{ url('tsp/work-locations') }}",
                    dataType: 'json',
                    delay: 500,
                    data: function(params) {
                        return {
                            search: params.term // search term
                        };
                    },
                    processResults: function(response) {
                        return {
                            results: response.data.map(function(site) {
                                return {
                                    id: site.name,
                                    text: site.name
                                };
                            })
                        };
                    }
                }
            });

            // Restore customer setelah validation error
            // @if (old('site'))

            //     $.ajax({
            //         url: "{{ url('tsp/work-locations') }}/{{ old('site') }}",
            //         type: 'GET',

            //         success: function(response) {

            //             if (response.success) {

            //                 const site = response.data;

            //                 // Tambahkan option ke Select2
            //                 const option = new Option(
            //                     site.name,
            //                     site.name,
            //                     true,
            //                     true
            //                 );

            //                 $("select[name='site']")
            //                     .append(option)
            //                     .trigger('change');

            //                 // Restore site data
            //                 $("#site").val(site.name ?? "");
            //             }
            //         }
            //     });
            // @endif

            $("select[name='contract_type']").select2({
                placeholder: "Select Contract Type",
                width: '100%',
                allowClear: true
            });

            $("select[name='sign_status']").select2({
                placeholder: "Select Sign Status",
                width: '100%',
                allowClear: true
            });

            $("select[name='is_project']").select2({
                placeholder: "Select Project Category",
                width: '100%',
                allowClear: true
            });

            // Handle delete file button click
            $('.delete-file-btn').on('click', function() {
                const fileId = $(this).data('file-id');
                const fileName = $(this).data('file-name');
                $('#file-name-to-delete').text(fileName);
                const button = $(this);

                // Show the delete confirmation modal
                $('#delete-file-modal').modal('show');
                $('#confirm-delete-file').off('click').on('click', function() {
                    $.ajax({
                        url: "{{ url('tsp/request-document/delete-file') }}/" + fileId,
                        type: 'DELETE',
                        data: {
                            _token: '{{ csrf_token() }}'
                        },
                        success: function(response) {
                            // Remove the file link from the UI
                            button.closest('div').remove();
                            $('#delete-file-modal').modal('hide');
                        },
                        error: function(xhr) {
                            console.log(xhr.responseText);
                        }
                    });
                });
            });

            const fieldsets = document.querySelectorAll('fieldset');
            let currentStep = 0;
            fieldsets.forEach((fieldset, index) => {
                if (index !== currentStep) {
                    fieldset.style.display = 'none';
                }
            });
            $('.next-button').on('click', function() {
                if (currentStep < fieldsets.length - 1) {
                    fieldsets[currentStep].style.display = 'none';
                    currentStep++;
                    fieldsets[currentStep].style.display = 'block';
                    $('.step-button').removeClass('active').addClass('btn-secondary').removeClass(
                        'btn-primary');
                    $(`.step-button[data-step="${currentStep + 1}"]`).addClass('active').removeClass(
                        'btn-secondary').addClass('btn-primary');
                }
            });
            $('.prev-button').on('click', function() {
                if (currentStep > 0) {
                    fieldsets[currentStep].style.display = 'none';
                    currentStep--;
                    fieldsets[currentStep].style.display = 'block';
                    $('.step-button').removeClass('active').addClass('btn-secondary').removeClass(
                        'btn-primary');
                    $(`.step-button[data-step="${currentStep + 1}"]`).addClass('active').removeClass(
                        'btn-secondary').addClass('btn-primary');
                }
            });
            $('.step-button').on('click', function() {
                const step = parseInt($(this).data('step')) - 1;
                if (step >= 0 && step < fieldsets.length) {
                    fieldsets[currentStep].style.display = 'none';
                    currentStep = step;
                    fieldsets[currentStep].style.display = 'block';
                    $('.step-button').removeClass('active').addClass('btn-secondary').removeClass(
                        'btn-primary');
                    $(this).addClass('active').removeClass('btn-secondary').addClass('btn-primary');
                }
            });

            function showError(input, message) {
                const $input = $(input);
                $input.addClass('is-invalid');

                let $error;

                if ($input.hasClass('select2-hidden-accessible')) {
                    const $select2 = $input.next('.select2-container');

                    $select2.find('.select2-selection').addClass('is-invalid');

                    $error = $select2.next('.client-error');

                    if (!$error.length) {
                        $error = $('<div class="invalid-feedback d-block client-error"></div>');
                        $select2.after($error);
                    }
                } else {
                    $error = $input.next('.client-error');

                    if (!$error.length) {
                        $error = $('<div class="invalid-feedback d-block client-error"></div>');
                        $input.after($error);
                    }
                }

                $error.text(message).show();
            }

            function clearError(input) {
                const $input = $(input);

                $input.removeClass('is-invalid');

                if ($input.hasClass('select2-hidden-accessible')) {
                    const $select2 = $input.next('.select2-container');

                    $select2.find('.select2-selection').removeClass('is-invalid');
                    $select2.next('.client-error').remove();
                } else {
                    $input.next('.client-error').remove();
                }
            }

            // ATTACHMENT CONFIGURATION

            const attachmentConfigs = [{
                    id: '#draft_contract',
                    label: 'Draft Contract',
                    prefix: 'draft contract'
                },
                {
                    id: '#quotation',
                    label: 'Quotation',
                    prefix: 'quotation'
                }
            ];

            // ATTACHMENT VALIDATION

            function validateAttachment(input, config) {
                const file = input.files?.[0];

                // 1. Required validation
                if (!file) {
                    showError(input, `${config.label} is required.`);
                    return false;
                }

                const fileName = file.name.trim().toLowerCase();
                const prefix = config.prefix.toLowerCase();

                // 2. Prefix validation
                if (!fileName.startsWith(prefix)) {
                    showError(
                        input,
                        `File name ${config.label} must start with "${config.prefix}".`
                    );
                    return false;
                }

                // 3. PDF validation
                if (!fileName.endsWith('.pdf')) {
                    showError(input, `${config.label} must be a PDF file.`);
                    return false;
                }

                // 4. Maximum file size: 10 MB
                if (file.size > 10 * 1024 * 1024) {
                    showError(input, `${config.label} must be at most 10 MB.`);
                    return false;
                }

                clearError(input);
                return true;
            }

            // VALIDATE ATTACHMENT WHEN FILE IS SELECTED

            attachmentConfigs.forEach(config => {
                $(config.id).on('change', function() {
                    validateAttachment(this, config);
                });
            });

            // NAVIGATE TO FIELD ERROR

            function navigateToError(input) {
                const $input = $(input);
                const fieldset = $input.closest('fieldset');

                if (fieldset.length) {
                    $('fieldset').hide();

                    fieldset.show();

                    currentStep = $('fieldset').index(fieldset);

                    $('.step-button')
                        .removeClass('active btn-primary')
                        .addClass('btn-secondary');

                    $(`.step-button[data-step="${currentStep + 1}"]`)
                        .addClass('active btn-primary')
                        .removeClass('btn-secondary');
                }

                input.scrollIntoView({
                    behavior: 'smooth',
                    block: 'center'
                });

                if (!$input.hasClass('select2-hidden-accessible')) {
                    input.focus({
                        preventScroll: true
                    });
                } else {
                    $input.select2('open');
                }
            }

            // FORM SUBMIT VALIDATION

            $('#form-request-document').on('submit', function(event) {

                const form = this;
                const $form = $(this);

                const submitter = event.originalEvent?.submitter;

                const actionType = submitter?.value || $('#action_type').val();

                // SAVE AS DRAFT - SKIP VALIDATION

                if (actionType === 'draft') {
                    $('#action_type').val('draft');

                    $form.find('button[type="submit"]').prop('disabled', true);

                    if (submitter) {
                        $(submitter).html(`
                            <span class="spinner-border spinner-border-sm me-1"></span>
                            Processing...
                        `);
                    }

                    return true;
                }

                // ONLY VALIDATE SUBMIT

                if (actionType !== 'submit') {
                    return true;
                }

                $('#action_type').val('submit');

                let valid = true;

                // 1. REQUIRED FIELD VALIDATION

                $form.find('[required]').not('[type="file"]').each(function() {

                    const $field = $(this);
                    const value = $field.val();

                    if (!value || value.toString().trim() === '') {

                        showError(
                            this,
                            `${$field.data('label') || $field.attr('name')} is required.`
                        );

                        valid = false;

                    } else {

                        clearError(this);
                    }
                });

                // 2. ATTACHMENT VALIDATION

                attachmentConfigs.forEach(config => {

                    const input = $(config.id)[0];

                    if (!validateAttachment(input, config)) {
                        valid = false;
                    }

                });

                // 3. STOP SUBMISSION IF INVALID

                if (!valid) {

                    event.preventDefault();
                    event.stopPropagation();

                    const firstError = $form.find('.is-invalid').first();

                    if (firstError.length) {
                        navigateToError(firstError[0]);
                    }

                    return false;
                }

                // 4. ALL VALID - SUBMIT FORM

                $form.find('button[type="submit"]').prop('disabled', true);

                if (submitter) {
                    $(submitter).html(`
                        <span class="spinner-border spinner-border-sm me-1"></span>
                        Processing...
                    `);
                }

                return true;

            });

            // Other Document
            let upload_wrapper = $('.uploadWrapper');
            $(document).on("click", "#add_upload", function(e) {
                e.preventDefault();

                $('.uploadWrapper').append(`
                    <div class="row upload-row mt-1">
                        <div class="col-lg-11">
                            <input type="file"
                                class="form-control"
                                name="other[]"
                                accept=".doc,.docx,.pdf,.xlsx">
                        </div>

                        <div class="col-lg-1">
                            <button type="button"
                                class="btn btn-danger form-control remove_upload">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    </div>
                `);
            });

            $(document).on("click", ".remove_upload", function() {
                $(this).closest(".upload-row").remove();
            });
        })
    </script>
@endsection
