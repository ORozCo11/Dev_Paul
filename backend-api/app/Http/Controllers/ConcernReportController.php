<?php

namespace App\Http\Controllers;

use App\Mail\ConcernReplyMail;
use App\Models\ConcernReport;
use App\Models\Notification;
use App\Models\User;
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
        $this->notifySuperAdmins($report);

        return response()->json([
            'message' => 'Thank you — your concern has been submitted and will be reviewed.',
        ], 201);
    }

    /**
     * Every active Super Admin is told a new concern arrived: an in-app notification (bell) and a plain e-mail.
     * Like the reporter's reply, a failure here is only logged, because it must never lose the concern.
     */
    private function notifySuperAdmins(ConcernReport $report): void
    {
        try {
            $admins = User::havingRole('Super Admin')->where('is_active', true)->get();
            $where = collect([$report->barangay_name, $report->city_name, $report->province_name])->filter()->implode(', ') ?: 'location not given';
            $summary = "{$report->concern_type} ({$where})".($report->reporter_name ? ", from {$report->reporter_name}" : '');

            foreach ($admins as $admin) {
                try {
                    Notification::create([
                        'user_id' => $admin->id,
                        'title' => "New concern #{$report->id}",
                        'message' => $summary,
                        'type' => 'concern_reported',
                    ]);
                } catch (\Throwable $e) {
                    report($e);
                }
                if (filter_var($admin->email, FILTER_VALIDATE_EMAIL)) {
                    try {
                        $lines = [
                            "A new concern was submitted through the public Support Center.",
                            "",
                            "Concern: #{$report->id} · {$report->concern_type}",
                            "Location: {$where}",
                            "Reporter: ".($report->reporter_name ?: 'Anonymous').($report->reporter_contact ? " ({$report->reporter_contact})" : ''),
                        ];
                        if ($report->description) {
                            $lines[] = "Details: {$report->description}";
                        }
                        $lines[] = "";
                        $lines[] = "Review it under Support Center in your Super Admin workspace.";
                        Mail::raw(implode("\n", $lines), fn ($message) => $message->to($admin->email)->subject("New concern #{$report->id}: {$report->concern_type}"));
                    } catch (\Throwable $e) {
                        report($e);
                    }
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }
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
