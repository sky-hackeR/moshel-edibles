<?php

namespace App\Mail\Admin;

use App\Mail\QueuedMailable;
use App\Models\ApprovalRequest;

class StaffApprovalRequested extends QueuedMailable
{
    public $approvalRequest;

    public function __construct(ApprovalRequest $approvalRequest)
    {
        $this->approvalRequest = $approvalRequest;
    }

    public function build()
    {
        return $this->subject('Approval required: staff operational request')
            ->view('mail.admin.staffApprovalRequested');
    }
}
