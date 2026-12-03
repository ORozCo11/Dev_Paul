<?php

namespace App\Http\Controllers;

use App\Mail\ConcernReplyMail;
use App\Models\ConcernReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

class ConcernReportController extends Controller
{
    private const TYPES = ['Barangay Inactive', 'Suspected Fake Staff', 'Other'];

    /**
     * Public — no account required. The reporter may be a resident with no
     * login at all, flagging a barangay whose Admin has gone unresponsive,
     * or a fraud concern about someone claiming to be barangay staff.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'concern_type' => ['required', Rule::in(self::TYPES)],
            'province_name' => ['nullable', 'string', 'max:255'],
            'city_name' => ['nullable', 'string', 'max:255'],
            'barangay_name' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'required_if:concern_type,Other', 'string', 'max:2000'],
            'reporter_name' => ['nullable', 'string', 'max:255'],
            'reporter_contact' => ['nullable', 'string', 'max:255', function ($attribute, $value, $fail) {
                $value = trim((string) $value);
                if ($value === '') return;
                $isEmail = filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
                $isPhone = (bool) preg_match('/^(09\d{9}|\+639\d{9})$/', preg_replace('/[\s-]/', '', $value));
                if (! $isEmail && ! $isPhone) $fail('Enter a valid email address or a Philippine mobile number (09XXXXXXXXX).');
            }],
        ], [
            'description.required_if' => 'Please describe the concern.',
        ]);

        // Only "Other" concerns carry a description; the named types explain themselves.
        if ($data['concern_type'] !== 'Other') {
            $data['description'] = null;
        }

        $report = ConcernReport::create($data);

        $this->acknowledge($report);

        return response()->json([
            'message' => 'Thank you — your concern has been submitted and will be reviewed.',
        ], 201);
    }

    /**
     * A reporter who left an e-mail address gets an automatic "we received it" reply right away.
     * A mail failure must never lose the concern, so it is only logged; the Super Admin can still reply by hand.
     */
    private function acknowledge(ConcernReport $report): void
    {
        $email = trim((string) $report->reporter_contact);
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        try {
            $body = "Good day! Thank you for reaching out to the VMS Support Center.

We have received your concern and our team will review the details you shared. We will let you know once it has been addressed.

If you have more information that could help, just reply to this email.

Thank you for helping keep VMS safe and reliable for every barangay.";
            $sent = Mail::to($email)->send(new ConcernReplyMail($report, "We received your concern (Concern #{$report->id})", $body, false));
            $report->update(['acknowledged_email_at' => now()]);
            Log::info("Concern #{$report->id} acknowledged by e-mail to {$email}", ['message_id' => $sent?->getMessageId()]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
