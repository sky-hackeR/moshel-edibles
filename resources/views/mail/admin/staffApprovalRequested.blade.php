@extends('mail.layout.mail')

@section('preheader', 'A staff operational request needs your decision.')

@section('content')
    <div style="text-align: center; margin-bottom: 24px;">
        <span class="badge-danger" style="display: inline-block; margin-bottom: 10px;">Approval Required</span>
        <h2 style="margin: 0 0 6px; font-size: 22px; color: #2a172e; font-weight: 700;">Staff Action Awaiting Review</h2>
        <p style="margin: 0; color: #6c5a70; font-size: 14px;">No change is applied unless an authenticated administrator approves it.</p>
    </div>

    <table class="data-table" style="margin-bottom: 24px;">
        <tbody>
            <tr><td style="width: 40%; color: #6c5a70;">Requested by</td><td style="font-weight: 700;">{{ $approvalRequest->requester->name }}</td></tr>
            <tr><td style="color: #6c5a70;">Action</td><td style="font-weight: 700;">{{ $approvalRequest->actionLabel() }}</td></tr>
            @if($approvalRequest->targetLabel())
                <tr><td style="color: #6c5a70;">Target</td><td>{{ $approvalRequest->targetLabel() }}</td></tr>
            @endif
            @if(isset($approvalRequest->payload['previous_quantity']))
                <tr><td style="color: #6c5a70;">Quantity requested</td><td>{{ number_format((float) $approvalRequest->payload['previous_quantity'], 3) }} {{ $approvalRequest->payload['unit'] ?? 'units' }}</td></tr>
            @endif
            <tr><td style="color: #6c5a70;">Expires</td><td>{{ $approvalRequest->expires_at->format('d M, Y h:i A') }}</td></tr>
        </tbody>
    </table>

    <div style="background: #fff8e7; border: 1px solid #fde68a; border-radius: 8px; padding: 16px; margin-bottom: 24px;">
        <p style="margin: 0 0 6px; font-size: 11px; color: #92400e; font-weight: 700; text-transform: uppercase;">Staff reason</p>
        <p style="margin: 0; font-size: 13px; color: #2a172e; line-height: 1.5;">{{ $approvalRequest->reason }}</p>
    </div>

    <div style="text-align: center;">
        <a href="{{ route('admin.approval-requests.index') }}" class="button">Review Request</a>
    </div>
@endsection
