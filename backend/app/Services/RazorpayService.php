<?php

namespace App\Services;

use App\Models\OwnerProfile;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class RazorpayService
{
    private const BASE_URL = 'https://api.razorpay.com/v1';

    public function keyId(): string
    {
        return (string) (Setting::getValue('razorpay_key_id') ?: config('services.razorpay.key_id', ''));
    }

    public function keySecret(): string
    {
        return (string) (Setting::getValue('razorpay_key_secret') ?: config('services.razorpay.key_secret', ''));
    }

    public function webhookSecret(): string
    {
        return (string) (Setting::getValue('razorpay_webhook_secret') ?: config('services.razorpay.webhook_secret', ''));
    }

    public function razorpayxAccountNumber(): string
    {
        return (string) (Setting::getValue('razorpayx_account_number') ?: config('services.razorpay.x_account_number', ''));
    }

    public function hasRazorpayXConfigured(): bool
    {
        return $this->keyId() !== ''
            && $this->keySecret() !== ''
            && $this->razorpayxAccountNumber() !== '';
    }

    /**
     * @param  array<string, mixed>  $notes
     * @return array<string, mixed>
     */
    public function createOrder(float $amountInr, string $receipt, array $notes = [], string $currency = 'INR'): array
    {
        $keyId = $this->keyId();
        $keySecret = $this->keySecret();
        if ($keyId === '' || $keySecret === '') {
            throw new RuntimeException('Razorpay credentials are not configured.');
        }

        $response = Http::withBasicAuth($keyId, $keySecret)
            ->acceptJson()
            ->post(self::BASE_URL.'/orders', [
                'amount' => (int) round($amountInr * 100),
                'currency' => $currency,
                'receipt' => $receipt,
                'notes' => $notes,
            ]);

        return $this->unwrap($response, 'Failed to create Razorpay order.');
    }

    public function verifyPaymentSignature(string $orderId, string $paymentId, string $signature): bool
    {
        $secret = $this->keySecret();
        if ($secret === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $orderId.'|'.$paymentId, $secret);

        return hash_equals($expected, $signature);
    }

    public function verifyWebhookSignature(string $rawPayload, string $signature): bool
    {
        $secret = $this->webhookSecret();
        if ($secret === '' || $signature === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $rawPayload, $secret);

        return hash_equals($expected, $signature);
    }

    /**
     * @param  array<string, mixed>  $notes
     * @return array<string, mixed>
     */
    public function refundPayment(string $razorpayPaymentId, float $amountInr, array $notes = []): array
    {
        $response = Http::withBasicAuth($this->keyId(), $this->keySecret())
            ->acceptJson()
            ->post(self::BASE_URL."/payments/{$razorpayPaymentId}/refund", [
                'amount' => (int) round($amountInr * 100),
                'notes' => $notes,
            ]);

        return $this->unwrap($response, 'Failed to process Razorpay refund.');
    }

    /**
     * @return array<string, mixed>
     */
    public function fetchOrderPayments(string $orderId): array
    {
        $response = Http::withBasicAuth($this->keyId(), $this->keySecret())
            ->acceptJson()
            ->get(self::BASE_URL."/orders/{$orderId}/payments");

        return $this->unwrap($response, 'Failed to reconcile Razorpay order payments.');
    }

    public function createContact(User $owner): string
    {
        $response = Http::withBasicAuth($this->keyId(), $this->keySecret())
            ->acceptJson()
            ->post(self::BASE_URL.'/contacts', [
                'name' => $owner->name,
                'email' => $owner->email,
                'contact' => $owner->mobile,
                'type' => 'vendor',
                'reference_id' => 'owner_'.$owner->id,
            ]);

        $data = $this->unwrap($response, 'Failed to register RazorpayX payout contact.');

        return (string) ($data['id'] ?? '');
    }

    public function createFundAccount(string $contactId, OwnerProfile $profile): string
    {
        $hasBank = $profile->bank_account_name && $profile->bank_ifsc && $profile->bank_account_number_enc;

        $payload = [
            'contact_id' => $contactId,
            'account_type' => $hasBank ? 'bank_account' : 'vpa',
        ];

        if ($hasBank) {
            $payload['bank_account'] = [
                'name' => $profile->bank_account_name,
                'ifsc' => strtoupper((string) $profile->bank_ifsc),
                'account_number' => (string) $profile->bank_account_number_enc,
            ];
        } else {
            $payload['vpa'] = [
                'address' => (string) $profile->upi_id,
            ];
        }

        $response = Http::withBasicAuth($this->keyId(), $this->keySecret())
            ->acceptJson()
            ->post(self::BASE_URL.'/fund_accounts', $payload);

        $data = $this->unwrap($response, 'Failed to link RazorpayX fund account.');

        return (string) ($data['id'] ?? '');
    }

    /**
     * @return array<string, mixed>
     */
    public function createPayout(
        string $fundAccountId,
        float $amountInr,
        string $referenceId,
        ?string $mode = null,
        string $currency = 'INR',
        ?string $narration = null
    ): array {
        $accountNumber = $this->razorpayxAccountNumber();
        if ($accountNumber === '') {
            throw new RuntimeException('RazorpayX source account number is not configured.');
        }

        $resolvedMode = strtoupper($mode ?: (string) Setting::getValue('razorpayx_payout_mode', 'IMPS'));

        $response = Http::withBasicAuth($this->keyId(), $this->keySecret())
            ->withHeaders(['X-Payout-Idempotency' => $referenceId])
            ->acceptJson()
            ->post(self::BASE_URL.'/payouts', [
                'account_number' => $accountNumber,
                'fund_account_id' => $fundAccountId,
                'amount' => (int) round($amountInr * 100),
                'currency' => $currency,
                'mode' => $resolvedMode,
                'purpose' => 'payout',
                'queue_if_low_balance' => true,
                'reference_id' => $referenceId,
                'narration' => substr($narration ?: 'RentAnything Owner Earnings', 0, 30),
            ]);

        return $this->unwrap($response, 'Failed to initiate RazorpayX bank payout.');
    }

    /**
     * @return array<string, mixed>
     */
    private function unwrap(Response $response, string $fallbackMessage): array
    {
        if (! $response->successful()) {
            $err = $response->json('error.description') ?? $fallbackMessage;
            throw new RuntimeException((string) $err);
        }

        return $response->json() ?? [];
    }
}
