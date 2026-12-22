<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
    <title>Secure Razorpay Checkout - Rent Anything</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="d-flex align-items-center justify-content-center min-vh-100" style="background:linear-gradient(135deg,#0F1726 0%,#1D2B44 55%,#5A1427 100%);">
<div class="card shadow-lg border-0 p-4 text-center rounded-4" style="max-width:420px;width:92%;background:#FFFFFF;">
    <img src="{{ asset('images/brand-icon.png') }}" alt="Rent Anything" width="56" height="56" class="rounded-3 mx-auto mb-3 shadow-sm">
    <h1 class="h5 fw-bold mb-2" style="color:#131C2E;">Complete Secure Payment</h1>
    <p class="small mb-3" style="color:#687890;">Order: <code style="color:#A32244;">{{ $orderId }}</code> • Amount: <strong style="color:#131C2E;">₹{{ number_format($amountPaise / 100, 2) }}</strong></p>
    <button id="launchBtn" class="btn w-100 mb-2 fw-bold text-white rounded-pill py-2" style="background:linear-gradient(135deg,#C43C5D,#781830);border:0;">Open Razorpay Checkout</button>
    <div id="statusMsg" class="small text-muted"></div>
</div>
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
const launch = () => {
    const rzp = new Razorpay({
        key: @json($keyId),
        amount: {{ $amountPaise }},
        currency: @json($currency),
        order_id: @json($orderId),
        prefill: {
            name: @json($user?->name),
            email: @json($user?->email),
            contact: @json($user?->mobile),
        },
        handler: async (resp) => {
            document.getElementById('statusMsg').textContent = 'Verifying payment signature...';
            const r = await fetch('{{ route('payments.verify') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                },
                body: JSON.stringify(resp)
            });
            const data = await r.json();
            window.location.href = @json($deepLinkScheme) + '://payment/result?order_id=' + encodeURIComponent(@json($orderId)) + '&status=' + encodeURIComponent(data.status || 'captured');
        }
    });
    rzp.open();
};
document.getElementById('launchBtn').addEventListener('click', launch);
</script>
</body>
</html>
