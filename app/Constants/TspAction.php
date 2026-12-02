<?php

namespace App\Constants;

class TspAction
{
    // GENERAL
    public const CREATE_DRAFT = 'Create Draft';
    public const UPDATE_DRAFT = 'Update Draft';
    public const SUBMIT = 'Submit';
    public const CANCEL = 'Cancel';
    public const DECLINE = 'Decline';

    // LEGAL DRAFTING
    public const LEGAL_DRAFTING = 'Legal Drafting';
    public const LD_SUBMIT = 'Submit Legal Drafting';
    public const LD_REQUEST_REVISION_USER = 'Request to Revision LD by User';
    public const LD_REVISION_BY_USER = 'Revisi LD by User';
    public const LD_REVISION_BY_ADMIN = 'Revisi Legal Drafting';

    public const LD_VERIFIED_USER = 'Verified LD by User';
    public const LD_REQUEST_REVISION_COMMITTEE = 'Request to Revision LD by Committee';
    public const LD_VERIFIED_COMMITTEE = 'Verified LD by Committee';

    // FORM LEGAL REVIEW
    public const UPLOAD_FINAL_DOCUMENT = 'Upload Final Document';
    public const CREATE_FLR = 'Create Form Legal Review';
    public const FLR_REQUEST_REVISION_USER = 'Request to Revision FLR by User';
    public const FLR_REVISION = 'Revisi Form Legal Review';
    public const FLR_VERIFIED_USER = 'Verified FLR by User';
    public const FLR_REQUEST_REVISION_COMMITTEE = 'Request to Revision FLR by Committee';
    public const FLR_VERIFIED_COMMITTEE = 'Verified FLR by Committee';

    // DOCUMENT SIGNING & FILING
    public const UPLOAD_BOD_SIGNED_DOCUMENT = 'Upload BOD Signed Document';
    public const UPLOAD_CUSTOMER_SIGNED_DOCUMENT = 'Upload Customer Signed Document';
    public const CONFIRM_DOCUMENT_FILING = 'Confirm Document for Filing';
    public const DOCUMENT_FILING = 'Document Filing';
}
