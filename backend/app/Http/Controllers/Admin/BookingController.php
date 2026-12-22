<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Dispute;
use App\Services\BookingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BookingController extends Controller
{
    public function __construct(private readonly BookingService $bookingService) {}

    public function index(Request $request): View
    {
        $bookings = Booking::with(['product', 'buyer', 'owner'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('owner_id'), fn ($q, $id) => $q->where('owner_id', $id))
            ->when($request->query('buyer_id'), fn ($q, $id) => $q->where('buyer_id', $id))
            ->when($request->query('date'), fn ($q, $d) => $q->whereDate('start_at', '<=', $d)->whereDate('end_at', '>=', $d))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.bookings', compact('bookings'));
    }

    public function cancel(Request $request, Booking $booking): RedirectResponse
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);
        $this->bookingService->cancel($booking, $request->user(), $validated['reason']);

        return back()->with('success', 'Booking cancelled by Admin.');
    }

    public function disputes(): View
    {
        $disputes = Dispute::with(['booking.product', 'raisedByUser', 'againstUser'])->latest()->paginate(15);

        return view('admin.disputes', compact('disputes'));
    }

    public function resolveDispute(Request $request, Dispute $dispute): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:under_review,resolved_buyer,resolved_owner,closed'],
            'resolution_notes' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $dispute->update([
            'status' => $validated['status'],
            'resolution_notes' => $validated['resolution_notes'],
            'resolved_by' => $request->user()->id,
            'resolved_at' => now(),
        ]);

        if (in_array($validated['status'], ['resolved_buyer', 'resolved_owner', 'closed'], true)
            && $dispute->booking->status === BookingStatus::DISPUTED) {
            $this->bookingService->transition(
                $dispute->booking,
                BookingStatus::COMPLETED,
                $request->user(),
                "Dispute resolved ({$validated['status']}): {$validated['resolution_notes']}"
            );
        }

        return back()->with('success', 'Dispute updated.');
    }
}
