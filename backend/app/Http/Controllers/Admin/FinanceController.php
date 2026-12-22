<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Commission;
use App\Models\LateReturnCharge;
use App\Models\OwnerOnboardingPayment;
use App\Models\OwnerPayout;
use App\Models\OwnerWallet;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\SecurityDeposit;
use App\Services\LateFeeService;
use App\Services\PaymentOrchestrationService;
use App\Services\PayoutService;
use App\Services\RazorpayService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinanceController extends Controller
{
    public function __construct(
        private readonly PaymentOrchestrationService $orchestration,
        private readonly LateFeeService $lateFeeService,
        private readonly PayoutService $payoutService,
    ) {}

    public function payments(): View
    {
        $payments = Payment::with(['user', 'booking'])->latest()->paginate(15);
        $onboardingPayments = OwnerOnboardingPayment::with('user')->latest()->limit(15)->get();

        return view('admin.payments', compact('payments', 'onboardingPayments'));
    }

    public function deposits(): View
    {
        $deposits = SecurityDeposit::with(['booking.buyer', 'payment'])->latest()->paginate(15);

        return view('admin.deposits', compact('deposits'));
    }

    public function releaseDeposit(Request $request, SecurityDeposit $deposit): RedirectResponse
    {
        $validated = $request->validate([
            'refund_amount' => ['required', 'numeric', 'min:0.01', 'max:'.$deposit->held_amount],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $this->orchestration->processRefund(
            $deposit->payment,
            (float) $validated['refund_amount'],
            'deposit_release',
            $validated['reason'],
            $request->user()
        );

        return back()->with('success', 'Security deposit refund processed.');
    }

    public function refunds(): View
    {
        $refunds = Refund::with(['payment', 'booking'])->latest()->paginate(15);

        return view('admin.refunds', compact('refunds'));
    }

    public function processRefund(Request $request, Payment $payment): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:'.$payment->amount],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $this->orchestration->processRefund(
            $payment,
            (float) $validated['amount'],
            'booking_cancellation',
            $validated['reason'],
            $request->user()
        );

        return back()->with('success', 'Refund processed via Razorpay.');
    }

    public function commissions(Request $request): View
    {
        $query = Commission::with(['booking.product', 'booking.owner'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('source_type'), fn ($q, $t) => $q->where('source_type', $t))
            ->latest();

        $commissions = $query->paginate(20)->withQueryString();
        $totalPlatformRevenue = (float) Commission::whereIn('status', ['pending', 'earned'])->sum('commission_amount');
        $totalOwnerNet = (float) Commission::whereIn('status', ['pending', 'earned'])->sum('owner_net_amount');

        return view('admin.commissions', compact('commissions', 'totalPlatformRevenue', 'totalOwnerNet'));
    }

    public function exportCommissions(): StreamedResponse
    {
        $rows = Commission::with(['booking.owner'])->latest()->get();

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Booking Ref', 'Owner', 'Source', 'Gross Amount', 'Rate %', 'Platform Commission', 'Owner Net', 'Status', 'Created At']);
            foreach ($rows as $c) {
                fputcsv($out, [
                    $c->booking?->booking_reference,
                    $c->booking?->owner?->name,
                    $c->source_type,
                    $c->gross_amount,
                    $c->commission_rate,
                    $c->commission_amount,
                    $c->owner_net_amount,
                    $c->status,
                    $c->created_at?->toDateTimeString(),
                ]);
            }
            fclose($out);
        }, 'commissions-report-'.now()->format('Ymd').'.csv');
    }

    public function lateCharges(): View
    {
        $charges = LateReturnCharge::with(['booking.buyer', 'booking.owner', 'booking.product'])->latest()->paginate(20);

        return view('admin.late-charges', compact('charges'));
    }

    public function waiveLateCharge(LateReturnCharge $charge): RedirectResponse
    {
        $this->lateFeeService->waive($charge);

        return back()->with('success', 'Late-return charge waived.');
    }

    public function payouts(RazorpayService $razorpay): View
    {
        $payouts = OwnerPayout::with(['owner', 'wallet'])->latest()->paginate(20);
        $wallets = OwnerWallet::with('owner')->orderByDesc('available_balance')->limit(20)->get();
        $razorpayxEnabled = $razorpay->hasRazorpayXConfigured();

        return view('admin.payouts', compact('payouts', 'wallets', 'razorpayxEnabled'));
    }

    public function reviewPayout(Request $request, OwnerPayout $payout): RedirectResponse
    {
        $validated = $request->validate([
            'decision' => ['required', 'in:process,reject'],
            'gateway_payout_id' => ['nullable', 'string', 'max:100'],
            'rejection_reason' => ['required_if:decision,reject', 'nullable', 'string', 'max:500'],
        ]);

        if ($validated['decision'] === 'process') {
            $this->payoutService->approveAndProcess($payout, $request->user(), $validated['gateway_payout_id'] ?? null);

            return back()->with('success', "Payout {$payout->payout_reference} processed.");
        }

        $this->payoutService->reject($payout, $request->user(), (string) $validated['rejection_reason']);

        return back()->with('success', "Payout {$payout->payout_reference} rejected and balance restored.");
    }

    public function exportPayouts(): StreamedResponse
    {
        $rows = OwnerPayout::with('owner')->latest()->get();

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Reference', 'Owner', 'Amount', 'Status', 'Gateway Payout ID', 'Processed At']);
            foreach ($rows as $p) {
                fputcsv($out, [
                    $p->payout_reference,
                    $p->owner?->name,
                    $p->amount,
                    $p->status,
                    $p->razorpay_payout_id,
                    $p->processed_at?->toDateTimeString(),
                ]);
            }
            fclose($out);
        }, 'payouts-report-'.now()->format('Ymd').'.csv');
    }
}
