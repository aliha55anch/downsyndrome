<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppointmentRefundCase;
use App\Services\AppointmentRefundCaseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RefundManagementController extends Controller
{
    public function index(Request $request): View
    {
        $cases = AppointmentRefundCase::with(['appointment.patient', 'appointment.doctorProfile.user', 'payment.refunds', 'approver', 'verifiedRefunds'])
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->query('status')))
            ->latest('requested_at')->latest('id')->paginate(25)->withQueryString();
        return view('admin.refunds.index', compact('cases'));
    }

    /** Approve a refund and send it to Safepay. Also used to retry a refund that failed. */
    public function approve(Request $request, AppointmentRefundCase $refundCase, AppointmentRefundCaseService $refunds): RedirectResponse
    {
        $data = $request->validate(['admin_note' => ['nullable', 'string', 'max:1000']]);
        $case = $refunds->approve($refundCase, $request->user(), $data['admin_note'] ?? null);

        $message = match (true) {
            $case->status === AppointmentRefundCase::SUCCEEDED => 'This payment was already fully refunded, so the case is marked succeeded.',
            $case->status === AppointmentRefundCase::FAILED => 'Safepay did not accept the refund: '.($case->failure_reason ?? 'unknown reason').' You can retry it.',
            $case->provider_state !== null => 'Safepay accepted the refund ('.$case->provider_state.'). It is marked succeeded when Safepay\'s signed webhook confirms it.',
            default => 'The refund was sent, but Safepay did not confirm the result yet. Wait for the webhook before doing anything else.',
        };

        return back()->with('status', $message);
    }

    /** Reject a refund, or mark a refund with an unconfirmed outcome as failed after checking Safepay. */
    public function update(Request $request, AppointmentRefundCase $refundCase, AppointmentRefundCaseService $refunds): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:failed,rejected'],
            'admin_note' => ['required', 'string', 'min:5', 'max:1000'],
        ]);
        if ($data['status'] === AppointmentRefundCase::REJECTED) {
            $refunds->reject($refundCase, $request->user(), $data['admin_note']);
            return back()->with('status', 'Refund rejected. The parent was notified.');
        }
        $refunds->markFailed($refundCase, $request->user(), $data['admin_note']);

        return back()->with('status', 'Refund marked failed. You can retry it once you are sure Safepay did not refund it.');
    }
}
